<?php

namespace Venvia\Pezzi\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Registro di accessi e operazioni. Non contiene password, chiavi né importi di costo. */
class Registro
{
    private array $note = [];

    /** Dettaglio dell'operazione in corso: nelle pagine lo scrive il filtro a fine richiesta. */
    public function nota(string $testo): void
    {
        if (app()->runningInConsole()) {
            $this->scrivi('Riga di comando', $testo);
        } else {
            $this->note[] = $testo;
        }
    }

    public function scrivi(string $azione, ?string $dettagli = null, bool $riuscita = true, $utente = null): void
    {
        $dettagli = implode('; ', array_filter([$dettagli, ...$this->note]));
        $this->note = [];

        DB::table('venvia_registro')->insert([
            'quando' => now(),
            'admin_id' => $utente?->id,
            'utente' => $utente ? Str::limit($utente->name.' ('.$utente->email.')', 250, '') : (app()->runningInConsole() ? 'Server' : 'Sconosciuto'),
            'azione' => Str::limit($azione, 250, ''),
            'riuscita' => $riuscita,
            'dettagli' => Str::limit($dettagli, 5000) ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    public function notaUtente($utente): void
    {
        $nomi = ['name' => 'nome', 'email' => 'email', 'password' => 'password', 'status' => 'stato', 'role_id' => 'ruolo', 'two_factor_enabled' => 'codice di verifica'];
        $cambi = array_intersect_key($nomi, $utente->wasRecentlyCreated ? $utente->getAttributes() : $utente->getChanges());

        if (! $cambi) {
            return;
        }

        if (isset($cambi['role_id'])) {
            $cambi['role_id'] = 'ruolo "'.$utente->role()->value('name').'"';
        }

        if (isset($cambi['status'])) {
            $cambi['status'] = $utente->status ? 'attivo' : 'sospeso';
        }

        if (isset($cambi['two_factor_enabled'])) {
            $cambi['two_factor_enabled'] .= $utente->two_factor_enabled ? ' attivato' : ' spento';
        }

        $this->nota('Utente '.$utente->email.($utente->wasRecentlyCreated ? ' creato' : ' modificato').': '.implode(', ', $cambi));
    }

    public function notaRuolo($ruolo): void
    {
        $nuovi = (array) $ruolo->permissions;
        $vecchi = $ruolo->wasRecentlyCreated ? [] : (array) json_decode((string) ($ruolo->getPrevious()['permissions'] ?? json_encode($nuovi)), true);
        $parti = array_filter([
            $ruolo->permission_type === 'all' ? 'tutti i permessi' : '',
            ($piu = array_diff($nuovi, $vecchi)) ? 'aggiunti '.implode(', ', $piu) : '',
            ($meno = array_diff($vecchi, $nuovi)) ? 'tolti '.implode(', ', $meno) : '',
        ]);

        $this->nota('Ruolo "'.$ruolo->name.'"'.($parti ? ': '.implode('; ', $parti) : ''));
    }

    public function notaPezzo($pezzo): void
    {
        // Senza una pagina di amministrazione aperta è una vendita o la sincronizzazione: resta fra gli eventi dei pezzi.
        if (app()->runningInConsole() || ! request()->routeIs('admin.*')) {
            return;
        }

        $cambi = array_diff_key($pezzo->wasRecentlyCreated ? [] : $pezzo->getChanges(), array_flip(['updated_at', 'vendita_uid', 'conflitto_uid', 'product_id']));
        $prima = $pezzo->getPrevious();
        $parti = [];

        foreach ($cambi as $campo => $valore) {
            // Il registro si può leggere senza il permesso sui costi, quindi qui gli importi non compaiono.
            $parti[] = in_array($campo, ['costo', 'spese', 'note'], true)
                ? $campo.' cambiato'
                : $campo.': '.($prima[$campo] ?? 'vuoto').' > '.($valore ?? 'vuoto');
        }

        $this->nota('Pezzo '.$pezzo->codice.($pezzo->wasRecentlyCreated ? ' creato' : '').($parti ? ' ('.implode(', ', $parti).')' : ''));
    }
}
