<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Services;

use DomainException;
use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\EventData;
use professionalweb\IntegrationHub\IntegrationHubCommon\Traits\HasProcessOptions;
use professionalweb\IntegrationHub\Sendsay\Interfaces\SendDataSubsystem as SendDataContract;
use professionalweb\IntegrationHub\Sendsay\Models\SendDataOptions;
use professionalweb\IntegrationHub\Sendsay\SendsayOperation as Operation;

class SendDataSubsystem implements SendDataContract
{
    use HasProcessOptions;

    public function __construct(private readonly Operation $operation = Operation::SaveMember) {}

    public function getAvailableOptions(): SendDataOptions
    {
        return new SendDataOptions($this->operation);
    }

    public function process(EventData $eventData): EventData
    {
        $settings = $this->getProcessOptions()->getOptions();
        $input = $eventData->getData();
        if (! is_array($input)) {
            throw new DomainException('Для шага Sendsay нужен объект входных данных.');
        }
        $schema = $this->getAvailableOptions();
        $defaults = array_intersect_key($settings, $schema->getOptions(), $schema->getAvailableFields());
        $parameters = SendsayParameters::build($this->operation, $input + array_filter($defaults, filled(...)));
        if (in_array($this->operation, [Operation::ImportMembers, Operation::SendIssue], true)
            && ! isset($parameters['request.id']) && filled($eventData->id ?? null) && filled($eventData->getCurrentStep())) {
            $parameters['request.id'] = hash('sha256', implode('/', [$eventData->id, $eventData->getCurrentFlow(), $eventData->getCurrentStep()]));
        }
        $result = (new SendsayClient)->call($settings, $this->operation, $parameters);
        if ($this->operation === Operation::SaveMember) {
            // Legacy account-less flows pass their mapped fields through verbatim.
            if (filled($settings['account'] ?? null) || ! empty($parameters['return_fresh_obj'])) {
                $input['sendsay'] = $result;
                $eventData->setData($input);
            }
        } else {
            $eventData->setData($this->output($result, $parameters));
        }

        return $eventData;
    }

    private function output(array $result, array $parameters): array
    {
        if ($this->operation === Operation::MemberExists) {
            $list = $result['list'] ?? null;
            if (! is_array($list) || count($list) !== 1) {
                throw new DomainException('Sendsay не вернул результат проверки контакта.');
            }
            $result['exists'] = match (reset($list)) {
                1, '1' => true,
                0, '0' => false,
                null => null,
                default => throw new DomainException('Sendsay вернул неизвестный результат проверки контакта.'),
            };
        }
        if ($this->operation === Operation::GetTrack) {
            if (! isset($result['obj']['status'])) {
                throw new DomainException('Sendsay не вернул статус задания.');
            }
            $result['status'] = $result['obj']['status'];
            $result['track_id'] = $result['obj']['id'] ?? $parameters['id'];
        } elseif (is_int($result['track.id'] ?? null) || (is_string($result['track.id'] ?? null) && trim($result['track.id']) !== '')) {
            $result['track_id'] = $result['track.id'];
        } elseif (in_array($this->operation, [Operation::ImportMembers, Operation::SendIssue], true)
            || (str_starts_with($this->operation->action(), 'sequence.member.')
                && (isset($parameters['group']) || count($parameters['list'] ?? []) > 1))) {
            throw new DomainException('Sendsay не вернул ID задания.');
        } elseif ($this->operation === Operation::Statistics && ! is_array($result['list'] ?? null)) {
            throw new DomainException('Sendsay не вернул отчёт или ID задания.');
        } elseif ($this->operation === Operation::GetMember
            && ! isset($result['obj']) && ! array_key_exists('datakey', $result) && ! isset($result['missing'])) {
            throw new DomainException('Sendsay не вернул данные контакта.');
        }

        return $result;
    }
}
