<?php

declare(strict_types=1);

namespace Kintai\BundleManager;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Kintai\BundleManager\Commands\InstallCommand;
use Kintai\BundleManager\Commands\MarketCommand;
use Kintai\BundleManager\Commands\RemoveCommand;
use Kintai\Contract\PluginHost;

/**
 * Découvert automatiquement par Laravel. Ne suppose du noyau que `Kintai\Contract\PluginHost`.
 */
final class BundleManagerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/bundle-manager.php', 'bundle-manager');

        $this->app->singleton(BundleInstaller::class, fn ($app): BundleInstaller => new BundleInstaller(
            $app->make(PluginHost::class),
            $app->make(HttpFactory::class),
            (int) config('bundle-manager.taille_max'),
            (int) config('bundle-manager.fichiers_max'),
        ));

        $this->app->singleton(Marche::class, fn ($app): Marche => new Marche(
            $app->make(HttpFactory::class),
            (string) config('bundle-manager.registre'),
        ));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/bundle-manager.php' => config_path('bundle-manager.php')], 'bundle-manager-config');

        if ($this->app->runningInConsole()) {
            $this->commands([MarketCommand::class, InstallCommand::class, RemoveCommand::class]);
        }
    }
}
