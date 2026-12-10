<?php

namespace Luinuxscl\LnxWebhooks;

use App\Support\Packages\PackageRegistry;
use App\Support\Permissions\PermissionRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Luinuxscl\LnxWebhooks\Console\PruneWebhooks;
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandlerRegistry;
use Luinuxscl\LnxWebhooks\Livewire\Endpoints\Index as EndpointsIndex;
use Luinuxscl\LnxWebhooks\Livewire\Sources\Index as SourcesIndex;
use Luinuxscl\LnxWebhooks\Models\WebhookEndpoint;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;
use Luinuxscl\LnxWebhooks\Policies\WebhookEndpointPolicy;
use Luinuxscl\LnxWebhooks\Policies\WebhookSourcePolicy;

/**
 * Proveedor del módulo de webhooks, autodescubierto según el contrato de módulo
 * de lnx: nada se concede ni se expone por el solo hecho de estar en `vendor/`.
 */
class LnxWebhooksServiceProvider extends ServiceProvider
{
    public const PERMISSIONS = [
        'lnx-webhooks.manage',
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lnx-webhooks.php', 'lnx-webhooks');

        $this->app->singleton(WebhookEventRegistry::class);
        $this->app->singleton(WebhookHandlerRegistry::class);
        $this->app->singleton(Webhooks::class);
    }

    public function boot(): void
    {
        $this->app->make(PermissionRegistry::class)->register('lnx-webhooks', self::PERMISSIONS);

        $this->app->make(WebhookEventRegistry::class)->register('lnx-webhooks', [
            'webhook.ping' => [
                'label' => 'lnx-webhooks::webhooks.events.ping',
            ],
        ]);

        $this->app->make(PackageRegistry::class)->register('lnx-webhooks', [
            'name' => 'luinuxscl/lnx-webhooks',
            'label' => 'lnx-webhooks::webhooks.package.label',
            'description' => 'lnx-webhooks::webhooks.package.description',
            'repository' => 'luinuxscl/lnx-webhooks',
            'url' => 'https://github.com/luinuxscl/lnx-webhooks',
        ]);

        Gate::policy(WebhookEndpoint::class, WebhookEndpointPolicy::class);
        Gate::policy(WebhookSource::class, WebhookSourcePolicy::class);

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'lnx-webhooks');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lnx-webhooks');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/inbound.php');

        // Livewire no reconstruye la clase `Index` desde el nombre colapsado.
        Livewire::component('luinuxscl.lnx-webhooks.livewire.endpoints', EndpointsIndex::class);
        Livewire::component('luinuxscl.lnx-webhooks.livewire.sources', SourcesIndex::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                PruneWebhooks::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('webhooks:prune')->daily());
    }
}
