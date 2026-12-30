<?php

namespace Venvia\Pezzi\Providers;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Venvia\Pezzi\Console\AzzeraCodice;
use Venvia\Pezzi\Console\Ruoli;
use Venvia\Pezzi\Console\Sincronizza;
use Venvia\Pezzi\Http\Middleware\Controlli;
use Venvia\Pezzi\Models\Pezzo;
use Venvia\Pezzi\Services\Accessi;
use Venvia\Pezzi\Services\Magazzino;
use Venvia\Pezzi\Services\Registro;
use Webkul\User\Models\AdminProxy;
use Webkul\User\Models\RoleProxy;

class PezziServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/menu.php', 'menu.admin');
        $this->mergeConfigFrom(__DIR__.'/../Config/acl.php', 'acl');
        $this->mergeConfigFrom(__DIR__.'/../Config/system.php', 'core');

        // Una sola istanza: durante un salvataggio deve riconoscere gli eventi che genera lei stessa.
        $this->app->singleton(Magazzino::class);
        $this->app->singleton(Registro::class);
        $this->app->singleton(Accessi::class);

        $this->mergeConfigFrom(__DIR__.'/../Config/ruoli.php', 'venvia-ruoli');
        $this->commands([Sincronizza::class, Ruoli::class, AzzeraCodice::class]);
    }

    public function boot(Router $router): void
    {
        $router->pushMiddlewareToGroup('web', Controlli::class);
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'venvia');

        // Per ultimo: prima Bagisto deve aver aggiornato il catalogo da cui si legge la scheda.
        $this->app->booted(function (): void {
            Event::listen('catalog.product.update.after', [Magazzino::class, 'schedaModificata']);
            $this->sorvegliaAccount();
        });

        Event::listen('checkout.order.save.after', [Magazzino::class, 'assegnaOrdine']);
        Event::listen('sales.order.cancel.after', [Magazzino::class, 'liberaOrdine']);
        Event::listen('sales.shipment.save.after', fn ($spedizione) => app(Magazzino::class)->ricalcolaOrdine($spedizione->order));
        Event::listen('sales.refund.save.after', fn ($rimborso) => app(Magazzino::class)->ricalcolaOrdine($rimborso->order));

        $this->callAfterResolving(Schedule::class, function (Schedule $pianificazione): void {
            $pianificazione->command('venvia:sincronizza')->everyMinute()->withoutOverlapping(5);
        });
    }

    /** Regole sugli account e note per il registro: valgono da qualsiasi pagina arrivi la modifica. */
    private function sorvegliaAccount(): void
    {
        $utente = AdminProxy::modelClass();
        $ruolo = RoleProxy::modelClass();

        $utente::saving(fn ($u) => app(Accessi::class)->controllaUtente($u));
        $ruolo::saving(fn ($r) => app(Accessi::class)->controllaRuolo($r));

        $utente::saved(fn ($u) => app(Registro::class)->notaUtente($u));
        $utente::deleted(fn ($u) => app(Registro::class)->nota('Utente '.$u->email.' eliminato'));
        $ruolo::saved(fn ($r) => app(Registro::class)->notaRuolo($r));
        $ruolo::deleted(fn ($r) => app(Registro::class)->nota('Ruolo "'.$r->name.'" eliminato'));
        Pezzo::saved(fn ($p) => app(Registro::class)->notaPezzo($p));

        Event::listen(Login::class, fn ($e) => $e->guard === 'admin' && app(Registro::class)->scrivi('Accesso', utente: $e->user));
        Event::listen(Logout::class, fn ($e) => $e->guard === 'admin' && $e->user && app(Registro::class)->scrivi('Uscita', utente: $e->user));
        Event::listen(Failed::class, fn ($e) => $e->guard === 'admin' && app(Registro::class)->scrivi('Accesso', 'Email usata: '.($e->credentials['email'] ?? ''), false));
        Event::listen(Lockout::class, fn ($e) => $e->request->routeIs('admin.*') && app(Registro::class)->scrivi('Accesso', 'Troppi tentativi, email usata: '.$e->request->input('email'), false));
    }
}
