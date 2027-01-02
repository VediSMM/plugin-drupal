<?php

declare(strict_types=1);

namespace Drupal\vedismm\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class SettingsForm extends FormBase
{
    private const DEFAULT_API_BASE_URL = 'https://vedismm.ru/api/v1';

    public function __construct(
        private readonly ?StateInterface $state = null,
        private readonly ?ConfigFactoryInterface $settingsConfigFactory = null,
        private readonly string $modulePath = 'modules/custom/vedismm',
    ) {
    }

    public static function create(ContainerInterface $container): static
    {
        return new static(
            $container->get('state'),
            $container->get('config.factory'),
            $container->get('extension.list.module')->getPath('vedismm'),
        );
    }

    public function getFormId(): string
    {
        return 'vedismm_settings';
    }

    private function rssLink(): string
    {
        $url = 'https://vedismm.ru/app/rss?edit=1';
        $view = $this->settingsConfigFactory?->get('views.view.frontpage');
        if (!$view?->get('status') || $view->get('display.feed_1.display_plugin') !== 'feed'
            || $view->get('display.feed_1.display_options.path') !== 'rss.xml') {
            return $url;
        }

        try {
            $route = \Drupal\Core\Url::fromRoute('view.frontpage.feed_1')->setAbsolute();
            if ($route->access(new \Drupal\Core\Session\AnonymousUserSession())) {
                $feed = $route->toString();
                if (preg_match('~^https://(?:[a-z0-9-]+\.)+[a-z]{2,63}/rss\.xml$~iD', $feed)
                    && filter_var($feed, FILTER_VALIDATE_URL)) {
                    $url .= '&feed=' . rawurlencode($feed);
                }
            }
        } catch (\Symfony\Component\Routing\Exception\RouteNotFoundException) {
            // A disabled display may still have configuration but no public route.
        }

        return $url;
    }

    /** @param array<string,mixed> $form @return array<string,mixed> */
    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        $settings = $this->settingsConfigFactory?->get('vedismm.settings');
        $configuredBaseUrl = is_object($settings) && method_exists($settings, 'get')
            ? $settings->get('api_base_url')
            : null;
        $hasToken = trim((string) $this->state?->get('vedismm.api_token', '')) !== '';

        $form['icon'] = Brand::icon($this->modulePath);
        $form['help'] = [
            '#markup' => $this->t('<p><a href=":url" target="_blank" rel="noopener noreferrer">Get an API token</a> with posts:write permission. Saving these settings does not contact VediSMM.</p>', [
                ':url' => 'https://vedismm.ru/app/api',
            ]),
        ];
        $form['rss'] = [
            '#markup' => $this->t('<p><a href=":url" target="_blank" rel="noopener noreferrer">Connect an RSS feed</a> In Drupal Views, check the public feed path, often /rss.xml. To avoid duplicates, do not send the same posts through the plugin.</p>', [
                ':url' => $this->rssLink(),
            ]),
        ];
        $form['api_token'] = [
            '#type' => 'password',
            '#title' => $this->t('VediSMM API token'),
            '#description' => $hasToken
                ? $this->t('A token is saved. Leave this field blank to keep it unchanged.')
                : $this->t('No token saved. Paste the token here to enable drafts.'),
            '#attributes' => ['autocomplete' => 'new-password'],
        ];
        $form['clear_api_token'] = [
            '#type' => 'checkbox',
            '#title' => $this->t('Remove the saved API token'),
            '#access' => $hasToken,
            '#default_value' => false,
            '#return_value' => '1',
            '#description' => $this->t('Draft creation will be unavailable until you save a new token.'),
        ];
        $form['advanced'] = [
            '#type' => 'details',
            '#title' => $this->t('Advanced settings'),
            '#open' => $configuredBaseUrl !== self::DEFAULT_API_BASE_URL,
        ];
        $form['advanced']['api_base_url'] = [
            '#type' => 'url',
            '#title' => $this->t('VediSMM API base URL'),
            '#default_value' => is_string($configuredBaseUrl) && $configuredBaseUrl !== ''
                ? $configuredBaseUrl
                : self::DEFAULT_API_BASE_URL,
            '#required' => true,
            '#description' => $this->t('Keep the default unless you use a trusted HTTPS endpoint. This address receives your token.'),
        ];
        $form['instructions'] = [
            '#markup' => $this->t('<p>In Content, choose Create draft in VediSMM from the operations menu for a saved item.</p>'),
        ];
        $form['actions'] = ['#type' => 'actions'];
        $form['actions']['submit'] = [
            '#type' => 'submit',
            '#value' => $this->t('Save configuration'),
            '#button_type' => 'primary',
        ];

        return $form;
    }

    /** @param array<string,mixed> $form */
    public function validateForm(array &$form, FormStateInterface $form_state): void
    {
        parent::validateForm($form, $form_state);
        $token = trim((string) $form_state->getValue('api_token', ''));
        $existing = trim((string) $this->state?->get('vedismm.api_token', ''));
        $clear = self::enabled($form_state->getValue('clear_api_token'));
        $base = self::normalizeBaseUrl((string) $form_state->getValue('api_base_url', ''));
        $oldBase = rtrim((string) $this->settingsConfigFactory?->get('vedismm.settings')->get('api_base_url'), '/');
        if ($clear && $token !== '') {
            $form_state->setErrorByName('api_token', $this->t('Choose either replacement or removal.'));
        } elseif (!$clear && $token === '' && ($existing === '' || $base !== $oldBase)) {
            $form_state->setErrorByName('api_token', $this->t('Enter a token for this API address.'));
        } elseif ($token !== '' && !preg_match('/^[!-~]{1,1024}$/D', $token)) {
            $form_state->setErrorByName('api_token', $this->t('Check the token for spaces or missing characters.'));
        }
        if ($base === null) {
            $form_state->setErrorByName(
                'api_base_url',
                $this->t('Enter a valid HTTPS API address.'),
            );
        }
    }

    /** @param array<string,mixed> $form */
    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        if ($this->state === null || $this->settingsConfigFactory === null) {
            return;
        }

        $submittedToken = (string) $form_state->getValue('api_token', '');
        $existingToken = $this->state->get('vedismm.api_token');
        $removeToken = self::enabled($form_state->getValue('clear_api_token', false));
        $token = self::saveToken(
            $submittedToken,
            is_string($existingToken) ? $existingToken : null,
            $removeToken,
        );

        if ($token === null) {
            $this->state->delete('vedismm.api_token');
        } elseif (trim($submittedToken) !== '') {
            $this->state->set('vedismm.api_token', $token);
        }

        $baseUrl = self::normalizeBaseUrl((string) $form_state->getValue('api_base_url', ''));
        if ($baseUrl !== null) {
            $this->settingsConfigFactory
                ->getEditable('vedismm.settings')
                ->set('api_base_url', $baseUrl)
                ->save();
        }

        $this->messenger()->addStatus($removeToken
            ? $this->t('Token removed from Drupal.')
            : $this->t('VediSMM settings saved. The token will be checked when you create a draft.'));
    }

    public static function saveToken(string $submitted, ?string $existing, bool $remove = false): ?string
    {
        if ($remove) {
            return null;
        }

        $trimmed = trim($submitted);
        return $trimmed === '' ? $existing : $trimmed;
    }

    /** @param array<string,mixed> $stateValues @return array<string,string> */
    public static function exportConfig(array $stateValues): array
    {
        return ['api_base_url' => self::DEFAULT_API_BASE_URL];
    }

    private static function enabled(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }

    private static function normalizeBaseUrl(string $value): ?string
    {
        $value = trim($value);
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        $host = (string) parse_url($value, PHP_URL_HOST);
        if (
            $scheme !== 'https'
            || $host === ''
            || parse_url($value, PHP_URL_USER) !== null
            || parse_url($value, PHP_URL_PASS) !== null
            || parse_url($value, PHP_URL_QUERY) !== null
            || parse_url($value, PHP_URL_FRAGMENT) !== null
        ) {
            return null;
        }

        return rtrim($value, '/');
    }
}
