<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Providers;

use Illuminate\Support\ServiceProvider;
use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\Services\SubsystemPool;
use professionalweb\IntegrationHub\Sendsay\Models\SendDataOptions;
use professionalweb\IntegrationHub\Sendsay\Services\SendDataSubsystem;
use professionalweb\IntegrationHub\Sendsay\Interfaces\SendDataSubsystem as ISendDataSubsystem;

class SendsayProvider extends ServiceProvider
{
    public function boot(SubsystemPool $pool): void
    {
        $pool->register('Передать данные в SendSay', ISendDataSubsystem::SEND_DATA_SUBSYSTEM_ID, new SendDataOptions());
    }

    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);

        $this->app->bind(ISendDataSubsystem::class, SendDataSubsystem::class);
    }
}
