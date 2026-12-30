<?php

namespace Venvia\Pezzi\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Venvia\Pezzi\Console\Sincronizza;
use Venvia\Pezzi\Services\Magazzino;

class PezziServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/menu.php', 'menu.admin');
        $this->mergeConfigFrom(__DIR__.'/../Config/acl.php', 'acl');
        $this->mergeConfigFrom(__DIR__.'/../Config/system.php', 'core');

        // Una sola istanza: durante un salvataggio deve riconoscere gli eventi che genera lei stessa.
        $this->app->singleton(Magazzino::class);

        $this->commands([Sincronizza::class]);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'venvia');

        // Per ultimo: prima Bagisto deve aver aggiornato il catalogo da cui si legge la scheda.
        $this->app->booted(function (): void {
            Event::listen('catalog.product.update.after', [Magazzino::class, 'schedaModificata']);
        });

        Event::listen('checkout.order.save.after', [Magazzino::class, 'assegnaOrdine']);
        Event::listen('sales.order.cancel.after', [Magazzino::class, 'liberaOrdine']);
        Event::listen('sales.shipment.save.after', fn ($spedizione) => app(Magazzino::class)->ricalcolaOrdine($spedizione->order));
        Event::listen('sales.refund.save.after', fn ($rimborso) => app(Magazzino::class)->ricalcolaOrdine($rimborso->order));

        $this->callAfterResolving(Schedule::class, function (Schedule $pianificazione): void {
            $pianificazione->command('venvia:sincronizza')->everyMinute()->withoutOverlapping(5);
        });
    }
}
