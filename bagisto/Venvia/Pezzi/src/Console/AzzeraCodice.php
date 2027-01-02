<?php

namespace Venvia\Pezzi\Console;

use Illuminate\Console\Command;
use Webkul\User\Models\AdminProxy;

/** Per chi ha perso telefono e codici di riserva: al prossimo accesso il codice va configurato di nuovo. */
class AzzeraCodice extends Command
{
    protected $signature = 'venvia:azzera-codice {email}';

    protected $description = 'Azzera il codice di verifica di un account';

    public function handle(): int
    {
        $utente = AdminProxy::modelClass()::where('email', $this->argument('email'))->first();

        if (! $utente) {
            $this->error('Nessun account con questa email.');

            return self::FAILURE;
        }

        $utente->update(two_factor_authentication()->getDisableValues());
        $this->info('Codice azzerato.');

        return self::SUCCESS;
    }
}
