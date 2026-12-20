<?php

declare(strict_types=1);

namespace Drupal\vedismm\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\vedismm\Service\SubmissionService;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class SubmissionForm extends FormBase
{
    /** @var array<int,string> */
    private const SUPPORTED_ENTITY_TYPES = ['node'];

    public function __construct(
        private readonly ?SubmissionService $submissionService,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly string $modulePath,
        private readonly bool $admin,
    ) {
    }

    public static function create(ContainerInterface $container)
    {
        return new static(
            trim((string) $container->get('state')->get('vedismm.api_token', '')) !== ''
                ? $container->get('vedismm.submission') : null,
            $container->get('entity_type.manager'),
            $container->get('extension.list.module')->getPath('vedismm'),
            $container->get('current_user')->hasPermission('administer vedismm'),
        );
    }

    public function getFormId(): string
    {
        return 'vedismm_submission_form';
    }

    /** @return array<string,mixed> */
    public function buildForm(array $form, FormStateInterface $form_state, ?string $entity_type = null, string|int|null $entity_id = null): array
    {
        $form_state->set('vedismm_entity_type', $entity_type ?? 'node');
        $form_state->set('vedismm_entity_id', $entity_id === null ? '' : (string) $entity_id);

        $form['icon'] = Brand::icon($this->modulePath);
        $entity = $entity_type === 'node' && $entity_id !== null
            ? $this->entityTypeManager->getStorage('node')->load($entity_id) : null;
        if (!$entity || !$entity->access('update')) {
            $form['notice'] = ['#markup' => $this->t('You are not allowed to send the selected content.')];
            return $form;
        }
        if ($this->submissionService === null) {
            $form['notice'] = ['#markup' => $this->t('Ask a site administrator to connect VediSMM.')];
            if ($this->admin) {
                $form['notice'] = [
                    '#type' => 'link',
                    '#title' => $this->t('Add an API token in VediSMM settings'),
                    '#url' => \Drupal\Core\Url::fromRoute('vedismm.settings'),
                ];
            }
            return $form;
        }
        $form['summary'] = [
            '#markup' => $this->t('<p>The draft includes the saved title, text and link for <strong>@title</strong>. Choose networks and publishing time in VediSMM.</p>', [
                '@title' => $entity->label(),
            ]),
        ];
        $form['audience'] = [
            '#type' => 'link',
            '#title' => self::translate('View audience report'),
            '#url' => \Drupal\Core\Url::fromUri('https://vedismm.ru/app/audience'),
            '#attributes' => ['target' => '_blank', 'rel' => 'noopener noreferrer'],
        ];
        $form['vk_message_button'] = [
            '#type' => 'checkbox',
            '#title' => self::translate('VK “Message community” button'),
            '#description' => self::translate('Choose a VK ID community with messages enabled and add 1–10 photos to the draft in VediSMM.'),
            '#default_value' => false,
        ];
        $form['tracking'] = self::trackingElements();
        $form['links'] = [
            '#weight' => 110,
            '#markup' => $this->t('<a href=":accounts">Accounts</a> · <a href=":calendar">Calendar</a> · <a href=":csv">Import CSV</a>', [
                ':accounts' => 'https://vedismm.ru/app/accounts',
                ':calendar' => 'https://vedismm.ru/app/calendar',
                ':csv' => 'https://vedismm.ru/app/calendar/import',
            ]),
        ];
        $form['actions'] = ['#type' => 'actions'];
        $form['actions']['submit'] = [
            '#type' => 'submit',
            '#value' => $this->t('Create draft in VediSMM'),
            '#button_type' => 'primary',
        ];

        return $form;
    }

    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        $entityType = (string) ($form_state->get('vedismm_entity_type') ?? 'node');
        $entityId = (string) ($form_state->get('vedismm_entity_id') ?? '');
        if (!in_array($entityType, self::SUPPORTED_ENTITY_TYPES, true)) {
            $this->messenger()->addError($this->t('The selected content type is not supported.'));
            return;
        }
        $entity = $this->entityTypeManager->getStorage($entityType)->load($entityId);
        if (!is_object($entity)) {
            $this->messenger()->addError($this->t('The selected content could not be loaded.'));
            return;
        }
        if (!method_exists($entity, 'access') || $entity->access('update') !== true) {
            $this->messenger()->addError($this->t('You are not allowed to send the selected content.'));
            return;
        }

        if ($this->submissionService === null) {
            $this->messenger()->addError($this->t('Ask a site administrator to connect VediSMM.'));
            return;
        }

        $tracking = $form_state->getValue('tracking', []);
        try {
            $result = $this->submissionService->submit(
                $this->entityValues($entity, $entityType),
                ['account_ids' => [], 'group_ids' => [], 'media_ids' => []],
                [
                    'has_permission' => true,
                    'csrf_valid' => true,
                    'action' => 'draft',
                    'tracking' => ['vk_message_button' => $form_state->getValue('vk_message_button', 0)] + (is_array($tracking) ? $tracking : []),
                ],
            );
        } catch (\Throwable $error) {
            $this->messenger()->addError(match ($error->getCode()) {
                401 => $this->t('VediSMM rejected the API token. Ask an administrator to replace it.'),
                403 => $this->t('Check that the API token has posts:write permission.'),
                409 => $this->t('This version was already sent with different settings. Save a new revision first.'),
                422 => $this->t('Check the text and link before creating a draft.'),
                429 => $this->t('Too many requests. Please try again later.'),
                default => $this->t('No confirmation from VediSMM. Check your drafts before trying again.'),
            });
            return;
        }
        $form_state->set('vedismm_result', $result);
        $this->messenger()->addStatus($this->t('Draft created in VediSMM. <a href=":url" target="_blank" rel="noopener noreferrer">Open draft</a>', [
            ':url' => 'https://vedismm.ru/app/posts/' . $result['post_id'] . '/edit',
        ]));
    }

    public static function permission(): string
    {
        return 'send content to vedismm';
    }

    /** @return array<string,mixed> */
    public static function trackingElements(): array
    {
        $selector = ':input[name="tracking[shorten_links]"]';

        return [
            '#type' => 'details',
            '#title' => self::translate('Links and UTM tags'),
            '#tree' => true,
            'shorten_links' => [
                '#type' => 'checkbox',
                '#title' => self::translate('Shorten links'),
                '#description' => self::translate('Create a separate short link for each network.'),
                '#default_value' => false,
                '#return_value' => 1,
            ],
            'add_source' => [
                '#type' => 'checkbox',
                '#title' => self::translate('Add network source'),
                '#description' => self::translate('Requires shortening. Add the network to utm_source or, if already set, to utm_term.'),
                '#default_value' => false,
                '#return_value' => 1,
                '#states' => [
                    'disabled' => [
                        $selector => ['checked' => false],
                    ],
                ],
            ],
        ];
    }

    private static function translate(string $source): mixed
    {
        $class = '\\Drupal\\Core\\StringTranslation\\TranslatableMarkup';

        return class_exists($class) ? new $class($source) : $source;
    }

    /** @return array<string,mixed> */
    private function entityValues(object $entity, string $entityType): array
    {
        $body = '';
        if (method_exists($entity, 'hasField') && $entity->hasField('body') && method_exists($entity, 'get')) {
            $field = $entity->get('body');
            if (is_object($field) && isset($field->value) && is_string($field->value)) {
                $body = $field->value;
            } elseif (is_object($field) && method_exists($field, 'getValue')) {
                $values = $field->getValue();
                $body = is_array($values) && is_string($values[0]['value'] ?? null) ? $values[0]['value'] : '';
            }
        }

        $url = null;
        if (method_exists($entity, 'toUrl')) {
            $generatedUrl = $entity->toUrl('canonical', ['absolute' => true]);
            if (is_object($generatedUrl) && method_exists($generatedUrl, 'toString')) {
                $url = $generatedUrl->toString();
            }
        }

        return [
            'id' => method_exists($entity, 'id') ? (int) $entity->id() : 0,
            'type' => $entityType,
            'bundle' => method_exists($entity, 'bundle') ? (string) $entity->bundle() : $entityType,
            'revision' => method_exists($entity, 'getRevisionId') ? (int) ($entity->getRevisionId() ?? 1) : 1,
            'title' => method_exists($entity, 'label') ? (string) $entity->label() : '',
            'body' => $body,
            'url' => is_string($url) ? $url : null,
        ];
    }
}
