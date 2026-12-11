<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Listeners;

use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\EventData;
use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\Events\EventToProcess;
use professionalweb\IntegrationHub\Sendsay\Interfaces\SendDataSubsystem as SendDataContract;
use professionalweb\IntegrationHub\Sendsay\SendsayOperation;
use professionalweb\IntegrationHub\Sendsay\Services\SendDataSubsystem;

class NewEventListener
{
    public function handle(EventToProcess $eventToProcess): ?EventData
    {
        $config = $eventToProcess->getProcessOptions();
        $operation = SendsayOperation::tryFrom($config->getSubsystemId());
        if ($operation === null) {
            return null;
        }

        $subsystem = $operation === SendsayOperation::SaveMember ? app(SendDataContract::class) : new SendDataSubsystem($operation);

        return $subsystem->setProcessOptions($config)->process($eventToProcess->getEventData());
    }
}
