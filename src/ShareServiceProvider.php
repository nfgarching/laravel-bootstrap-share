<?php

namespace Nfgarching\Share;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Nfgarching\Core\Navigation\NavbarNavigation;
use Nfgarching\Core\Navigation\SidebarNavigation;
use Nfgarching\Share\Client\PortalClient;
use Nfgarching\Share\Console\CheckCommand;
use Nfgarching\Share\Console\FetchUploadsCommand;
use Nfgarching\Share\Console\KeygenCommand;
use Nfgarching\Share\Console\SyncCommand;
use Nfgarching\Share\Livewire\ShareComposer;
use Nfgarching\Share\Livewire\ShareList;
use Nfgarching\Share\Support\KeyStore;

class ShareServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/share.php', 'nfshare');

        $this->app->bind(PortalClient::class, fn ($app) => PortalClient::fromConfig($app->make(HttpFactory::class)));

        $this->app->bind(KeyStore::class, fn () => new KeyStore((string) config('nfshare.uploads.key_path')));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'nfshare');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        Livewire::component('nf-share-composer', ShareComposer::class);
        Livewire::component('nf-share-list', ShareList::class);

        // Navbar (Badge mit neuen Eingängen) und Seitenleiste, sofern nfgarching/core installiert ist
        if (config('nfshare.navigation', true)) {
            $visible = fn (): bool => Route::has('nfshare.index') && auth()->check();

            // if (class_exists(NavbarNavigation::class)) {
            //     $this->app->make(NavbarNavigation::class)->item('nfshare::layouts.parts.navitems', order: 96, when: $visible);
            // }

            if (class_exists(SidebarNavigation::class)) {
                $this->app->make(SidebarNavigation::class)->section(
                    'nfshare::layouts.parts.sidebar', order: 96, when: $visible);
            }
        }

        // Abgleich mit dem Portal alle fünf Minuten (abschaltbar mit NFSHARE_SCHEDULE=false)
        if (config('nfshare.sync.schedule', true)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('share:sync')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
                $schedule->command('share:fetch-uploads')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
            });
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CheckCommand::class, SyncCommand::class, KeygenCommand::class, FetchUploadsCommand::class]);

            $this->publishes([
                __DIR__.'/../config/share.php' => config_path('nfshare.php'),
            ], 'nfshare-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/nfshare'),
            ], 'nfshare-views');
        }
    }
}
