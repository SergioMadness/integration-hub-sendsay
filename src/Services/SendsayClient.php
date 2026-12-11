<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Services;

use DomainException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use professionalweb\IntegrationHub\Sendsay\SendsayOperation;

final class SendsayClient
{
    private const ORIGIN = 'https://api.sendsay.ru';

    public function call(array $settings, SendsayOperation $operation, array $parameters): array
    {
        $key = $settings['apikey'] ?? null;
        if (! is_string($key) || trim($key) === '') {
            $key = $settings['api-key'] ?? null;
        }
        if (! is_string($key) || trim($key) === '') {
            throw new DomainException('Укажите API-ключ Sendsay.');
        }
        $account = $settings['account'] ?? '';
        if (! is_string($account) || in_array(trim($account), ['.', '..', '-'], true)) {
            throw new DomainException('Укажите код аккаунта Sendsay.');
        }
        $account = trim($account);
        $client = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(20);
        $action = $operation->action();
        $body = ['action' => $action] + $parameters;
        if ($account !== '') {
            $url = self::ORIGIN.'/general/api/v100/json/'.rawurlencode($account);
            $client->asJson()->withHeaders(['Authorization' => 'sendsay apikey='.rawurlencode($key)]);
        } elseif ($operation === SendsayOperation::SaveMember) {
            // Saved questionnaire steps predate account-specific endpoints.
            $url = self::ORIGIN.'/';
            $client->asForm();
            $requestId = $body['request.id'] ?? null;
            unset($body['request.id']);
            $body = ['apiversion' => '100', 'json' => 1, 'request' => json_encode($body + ['apikey' => $key], JSON_THROW_ON_ERROR)];
            if ($requestId !== null) {
                $body['request.id'] = $requestId;
            }
        } else {
            throw new DomainException('Укажите код аккаунта Sendsay.');
        }

        $response = $this->send($client, $url, $body);
        $result = $response->json();
        if (! empty($result['errors'])) {
            // For a duplicate bulk request Sendsay can return the original job receipt.
            if ($response->successful() && isset($parameters['request.id'], $result['obj']['track.id'])
                && in_array($operation, [SendsayOperation::SendIssue, SendsayOperation::ImportMembers], true)
                && is_array($result['errors']) && count($result['errors']) === 1
                && ($result['errors'][0]['id'] ?? null) === 'repeated_request.id' && empty($result['obj']['errors'])) {
                return $result['obj'];
            }
            throw new DomainException($this->errorMessage($action, $result['errors']));
        }
        if (! $response->successful() || ! is_array($result) || ! str_starts_with(ltrim($response->body()), '{')) {
            throw new DomainException("Sendsay не подтвердил выполнение {$action} (HTTP {$response->status()}).");
        }

        return $result;
    }

    private function send(PendingRequest $client, string $url, array $body): Response
    {
        $visited = [];
        $method = 'POST';
        while (! isset($visited[$method.' '.$url]) && count($visited) <= 10) {
            $visited[$method.' '.$url] = true;
            $response = $method === 'POST' ? $client->post($url, $body) : $client->get($url);
            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                $location = $response->header('Location');
                if ($response->status() === 303) {
                    $method = 'GET';
                }
            } elseif ($response->successful() && $response->json('REDIRECT') !== null) {
                $location = $response->json('REDIRECT');
            } else {
                return $response;
            }

            if (! is_string($location) || trim($location) === '') {
                throw new DomainException('Sendsay вернул пустой адрес перенаправления.');
            }
            $target = UriResolver::resolve(new Uri($url), new Uri($location));
            if ($target->getScheme() !== 'https' || $target->getAuthority() !== 'api.sendsay.ru') {
                throw new DomainException('Sendsay вернул перенаправление за пределы API.');
            }
            $url = (string) $target->withFragment('');
        }
        throw new DomainException('Превышен лимит перенаправлений Sendsay или обнаружен цикл.');
    }

    private function errorMessage(string $action, mixed $errors): string
    {
        $messages = [];
        foreach ((array) $errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $id = $error['id'] ?? '';
            $detail = $error['explain'] ?? '';
            if (is_array($detail)) {
                $detail = array_is_list($detail) && array_all($detail, static fn ($item): bool => is_scalar($item))
                    ? implode(', ', $detail)
                    : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $messages[] = trim((is_string($id) ? $id : '').' '.(is_scalar($detail) ? $detail : ''));
        }

        return trim("Sendsay {$action}. ".implode('; ', $messages));
    }
}
