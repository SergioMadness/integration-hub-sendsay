<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Services;

use Illuminate\Support\Facades\Http;
use DomainException;
use professionalweb\IntegrationHub\Sendsay\Models\SendDataOptions;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\EventData;
use professionalweb\IntegrationHub\IntegrationHubCommon\Traits\HasProcessOptions;
use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\Models\SubsystemOptions;
use professionalweb\IntegrationHub\Sendsay\Interfaces\SendDataSubsystem as ISendDataSubsystem;

/**
 * Subsystem to integrate with Sendsay
 * @package professionalweb\IntegrationHub\Sendsay\Services
 */
class SendDataSubsystem implements ISendDataSubsystem
{
    use HasProcessOptions;

    /**
     * Get available options
     */
    public function getAvailableOptions(): SubsystemOptions
    {
        return new SendDataOptions();
    }

    /**
     * Process event data
     */
    public function process(EventData $eventData): EventData
    {
        $options = $this->getProcessOptions()->getOptions();
        if (!isset($options['api-key']) || empty($options['api-key'])) {
            throw new BadRequestHttpException('Api key required');
        }

        $data = $eventData->getData();
        if (!isset($data['anketaId'], $data['email'], $data['fields'])) {
            throw new BadRequestHttpException('Email and anketaId required');
        }

        $this->saveMember($options['api-key'], $data);
        return $eventData;
    }

    private function saveMember(string $key, array $data): void
    {
        $endpoint = 'https://api.sendsay.ru/';
        $form = [
            'request' => json_encode([
                'action' => 'member.set', 'apikey' => $key, 'email' => $data['email'],
                'addr_type' => 'email', 'source' => '', 'newbie.confirm"' => 0,
                'newbie.letter.confirm' => '', 'newbie.letter.no-confirm' => '',
                'obj' => [$data['anketaId'] => $data['fields']],
            ], JSON_THROW_ON_ERROR),
            'apiversion' => '100', 'json' => 1,
        ];
        $client = Http::asForm()->withoutRedirecting()->connectTimeout(5)->timeout(20);
        $response = $client->post($endpoint, $form);
        if ($response->successful() && is_string($route = $response->json('REDIRECT'))) {
            $response = $client->post($endpoint.ltrim($route, '/'), $form);
        }
        if ($response->json('REDIRECT') !== null) {
            throw new DomainException('SendSay returned another region redirect.');
        }
        if (!$response->successful() || !is_array($response->json()) || $response->json('errors') !== null) {
            $message = $response->json('errors.0.explain');
            if (is_array($message)) {
                $message = implode(', ', $message);
            }
            throw new DomainException($message ?: (string) ($response->json('errors.0.id') ?? 'SendSay rejected member.set.'));
        }
    }

}
