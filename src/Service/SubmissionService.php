<?php

declare(strict_types=1);

namespace Drupal\vedismm\Service;

use RuntimeException;

final class SubmissionService
{
    public function __construct(private readonly VediSMMGateway $gateway, private readonly string $installationId = 'drupal')
    {
    }

    /** @param array<string,mixed> $entity @param array<string,array<int,mixed>> $targets @param array<string,mixed> $context @return array<string,mixed> */
    public function submit(array $entity, array $targets, array $context): array
    {
        if (($context['has_permission'] ?? false) !== true) {
            throw new RuntimeException('vedismm_permission_denied');
        }
        if (($context['csrf_valid'] ?? false) !== true) {
            throw new RuntimeException('vedismm_invalid_csrf');
        }

        $entityType = (string) ($entity['type'] ?? 'node');
        $entityId = (int) ($entity['id'] ?? 0);
        $revision = (int) ($entity['revision'] ?? 1);
        $action = (string) ($context['action'] ?? 'draft');
        $tracking = is_array($context['tracking'] ?? null) ? $context['tracking'] : [];
        // Only a draft may acquire a destination without an explicit selection.
        $account = getenv('VEDISMM_VK_ACCOUNT_ID');
        $accountKey = '';
        if ($account !== false && $account !== '') {
            $ids = $targets['account_ids'] ?? [];
            if (!preg_match('/^[1-9][0-9]{0,9}$/D', $account) || (string) (int) $account !== $account || (int) $account > 4294967295
                || !empty($targets['group_ids'])
                || ($ids !== [(int) $account] && $ids !== [$account]
                    && ($ids !== [] || ($context['action'] ?? 'draft') !== 'draft'))) {
                throw new RuntimeException('community_token_restricted', 403);
            }
            $targets['account_ids'] = [(int) $account];
            $accountKey = ':vk-' . $account;
        }
        $input = ContentMapper::fromEntity($entity, $targets, $tracking);
        $draftKey = Idempotency::forAction($this->installationId, $entityType, $entityId, $revision, 'draft') . $accountKey
            . (!empty($input['vk_message_button']) ? ':vk-message' : '');
        $draft = $this->gateway->post('/posts', ['Idempotency-Key' => $draftKey], $input);
        $draftData = is_array($draft['body']['data'] ?? null) ? $draft['body']['data'] : [];
        $postId = filter_var($draftData['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($postId === false || ($draftData['status'] ?? null) !== 'draft') {
            throw new RuntimeException('vedismm_invalid_draft');
        }
        $version = (int) ($draftData['version'] ?? 1);

        if ($action === 'publish') {
            $publishKey = Idempotency::forAction($this->installationId, $entityType, $entityId, $revision, 'publish') . $accountKey;
            $response = $this->gateway->post("/posts/{$postId}/publish", ['Idempotency-Key' => $publishKey], ['version' => $version]);
            $data = is_array($response['body']['data'] ?? null) ? $response['body']['data'] : [];
            return $this->result($entityType, $entityId, $revision, $action, $response, $postId, (int) ($data['id'] ?? 0));
        }

        return $this->result($entityType, $entityId, $revision, 'draft', $draft, $postId, null);
    }

    /** @param array{headers:array<string,string>,body:array<string,mixed>} $response @return array<string,mixed> */
    private function result(string $entityType, int $entityId, int $revision, string $action, array $response, int $postId, ?int $jobId): array
    {
        return [
            'post_id' => $postId,
            'job_id' => $jobId,
            'audit' => [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'revision' => $revision,
                'action' => $action,
                'request_id' => $response['headers']['Request-Id'] ?? null,
            ],
        ];
    }
}
