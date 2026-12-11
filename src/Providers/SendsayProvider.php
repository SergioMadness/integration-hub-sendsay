<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Providers;

use Illuminate\Support\ServiceProvider;
use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\Services\SubsystemPool;
use professionalweb\IntegrationHub\Sendsay\Interfaces\SendDataSubsystem as ISendDataSubsystem;
use professionalweb\IntegrationHub\Sendsay\Models\SendDataOptions;
use professionalweb\IntegrationHub\Sendsay\SendsayOperation;
use professionalweb\IntegrationHub\Sendsay\Services\SendDataSubsystem;

class SendsayProvider extends ServiceProvider
{
    public function boot(SubsystemPool $pool): void
    {
        foreach (SendsayOperation::cases() as $operation) {
            $pool->register($operation->label(), $operation->value, new SendDataOptions($operation));
        }
    }

    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);

        $this->app->bind(ISendDataSubsystem::class, SendDataSubsystem::class);
    }
}
