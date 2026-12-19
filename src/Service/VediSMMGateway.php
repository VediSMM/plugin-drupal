<?php

declare(strict_types=1);

namespace Drupal\vedismm\Service;

use Closure;
use RuntimeException;
use Throwable;

final class VediSMMGateway
{
    private Closure $transport;

    /** @param callable(array<string,mixed>): array<string,mixed> $transport */
    public function __construct(private readonly string $token = '', ?callable $transport = null)
    {
        $this->transport = Closure::fromCallable($transport ?? static fn (array $request): array => ['headers' => [], 'body' => []]);
    }

    /** @param array<string,mixed> $body @return array{headers:array<string,string>,body:array<string,mixed>} */
    public function post(string $path, array $headers, array $body): array
    {
        try {
            $response = ($this->transport)([
                'method' => 'POST',
                'path' => $path,
                'headers' => ['Authorization' => 'Bearer ' . $this->token, 'Content-Type' => 'application/json', 'X-VediSMM-Client' => 'plugin-drupal'] + $headers,
                'body' => $body,
            ]);
        } catch (Throwable) {
            // Transport exceptions may include credentials and raw response bodies.
            throw new RuntimeException('vedismm_api_error');
        }

        self::requireSuccess($response);

        return [
            'headers' => is_array($response['headers'] ?? null) ? $response['headers'] : [],
            'body' => is_array($response['body'] ?? null) ? $response['body'] : [],
        ];
    }

    /** @param array<string,mixed> $response */
    private static function requireSuccess(array $response): void
    {
        $body = is_array($response['body'] ?? null) ? $response['body'] : [];
        $status = (int) ($response['status'] ?? $body['status'] ?? 200);
        if ($status >= 200 && $status < 300) {
            return;
        }

        $message = match (true) {
            ($body['code'] ?? null) === 'inactive_account' =>
                'VediSMM requires attention for a connected social account. Check or reconnect it at https://vedismm.ru/app/accounts.',
            $status === 401 => 'VediSMM rejected the API token. Update it in the integration settings.',
            $status === 429 => 'VediSMM request limit reached. Pause requests and check https://vedismm.ru/app/api.',
            $status === 403 => 'VediSMM denied the operation. Check the API token permissions.',
            ($body['code'] ?? null) === 'provider_unavailable' =>
                'VediSMM could not reach the social network. It is temporarily unavailable.',
            default => "VediSMM rejected the request (HTTP {$status}).",
        };

        throw new RuntimeException($message, $status);
    }
}
