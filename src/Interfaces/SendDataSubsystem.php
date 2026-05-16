<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Interfaces;

use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\Services\Subsystem;

interface SendDataSubsystem extends Subsystem
{
    public const SEND_DATA_SUBSYSTEM_ID = 'sendsay-send-data';
}