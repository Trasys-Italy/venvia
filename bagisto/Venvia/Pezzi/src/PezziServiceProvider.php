<?php

namespace Venvia\Pezzi;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class PezziServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/migrations');
        Event::listen('checkout.order.save.after', [Pezzi::class, 'assegna']);
        Event::listen('sales.order.cancel.after', [Pezzi::class, 'libera']);
    }
}
