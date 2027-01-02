<?php

namespace Venvia\Pezzi\Console;

use Illuminate\Console\Command;
use Throwable;
use Venvia\Pezzi\Services\Ponte;

class Sincronizza extends Command
{
    protected $signature = 'venvia:sincronizza';

    protected $description = 'Scambia pezzi e vendite con il sito PrestaShop';

    public function handle(Ponte $ponte): int
    {
        if (! $ponte->configurato()) {
            $this->info('Collegamento non ancora configurato.');

            return self::SUCCESS;
        }

        try {
            $this->line(json_encode($ponte->sincronizza()));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
