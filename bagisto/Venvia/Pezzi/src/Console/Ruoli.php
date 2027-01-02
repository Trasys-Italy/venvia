<?php

namespace Venvia\Pezzi\Console;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Venvia\Pezzi\Services\Accessi;
use Webkul\User\Models\AdminProxy;

class Ruoli extends Command
{
    protected $signature = 'venvia:ruoli
        {email? : Account a cui dare un ruolo}
        {ruolo? : Codice del ruolo, per esempio tecnico o operativo}
        {--ripristina : Riporta i permessi dei ruoli Venvia a quelli previsti}';

    protected $description = 'Crea i ruoli Venvia mancanti e, se indicato, ne assegna uno a un account';

    public function handle(Accessi $accessi): int
    {
        $toccati = $accessi->creaRuoli((bool) $this->option('ripristina'));
        $this->info($toccati ? 'Ruoli scritti: '.implode(', ', $toccati) : 'I ruoli Venvia ci sono già.');

        if (! $this->argument('email')) {
            return self::SUCCESS;
        }

        $ruolo = $accessi->ruolo((string) $this->argument('ruolo'));
        $utente = AdminProxy::modelClass()::where('email', $this->argument('email'))->first();

        if (! $ruolo || ! $utente) {
            $this->error($utente ? 'Ruolo sconosciuto. Codici: '.implode(', ', array_keys(config('venvia-ruoli'))) : 'Nessun account con questa email.');

            return self::FAILURE;
        }

        try {
            $utente->update(['role_id' => $ruolo->id]);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($utente->email.': '.$ruolo->name);

        return self::SUCCESS;
    }
}
