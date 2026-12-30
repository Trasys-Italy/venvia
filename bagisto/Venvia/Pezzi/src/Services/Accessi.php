<?php

namespace Venvia\Pezzi\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\User\Models\AdminProxy;
use Webkul\User\Models\RoleProxy;

/** Ruoli di Venvia sopra quelli di Bagisto, e regole che valgono per gli account amministrativi. */
class Accessi
{
    private bool $creazione = false;

    /** Crea i ruoli mancanti. Quelli esistenti si toccano solo con $ripristina. Restituisce i nomi toccati. */
    public function creaRuoli(bool $ripristina = false): array
    {
        return DB::transaction(function () use ($ripristina): array {
            $toccati = [];

            foreach (config('venvia-ruoli') as $codice => $definizione) {
                $ruolo = $this->ruolo($codice);

                if ($ruolo && ! $ripristina) {
                    continue;
                }

                $dati = ['permission_type' => 'custom', 'permissions' => $this->permessi($definizione)];

                if ($ruolo) {
                    $ruolo->update($dati);
                } else {
                    // Il collegamento nasce subito dopo il ruolo: fino ad allora il controllo non può riconoscerlo.
                    $this->creazione = true;

                    try {
                        $ruolo = RoleProxy::modelClass()::create(['name' => $definizione['nome'], 'description' => $definizione['descrizione']] + $dati);
                    } finally {
                        $this->creazione = false;
                    }

                    DB::table('venvia_ruoli')->updateOrInsert(['codice' => $codice], ['role_id' => $ruolo->id]);
                }

                $toccati[] = $ruolo->name;
            }

            return $toccati;
        });
    }

    public function ruolo(string $codice)
    {
        $id = DB::table('venvia_ruoli')->where('codice', $codice)->value('role_id');

        return $id ? RoleProxy::modelClass()::find($id) : null;
    }

    private function permessi(array $definizione): array
    {
        $scelti = [];

        foreach (array_column(config('acl'), 'key') as $chiave) {
            if (Str::is($definizione['permessi'], $chiave) && ! Str::is($definizione['esclusi'] ?? [], $chiave)) {
                for ($voce = $chiave; $voce !== ''; $voce = str_contains($voce, '.') ? Str::beforeLast($voce, '.') : '') {
                    $scelti[$voce] = true;
                }
            }
        }

        return array_keys($scelti);
    }

    private function regola(?int $ruoloId): array
    {
        $codice = $ruoloId ? DB::table('venvia_ruoli')->where('role_id', $ruoloId)->value('codice') : null;

        return $codice ? config('venvia-ruoli.'.$codice, []) : [];
    }

    /** Un ruolo con tutti i permessi vale almeno quanto i due amministratori. */
    public function codiceObbligatorio($utente): bool
    {
        return $utente->role?->permission_type === 'all' || ($this->regola((int) $utente->role_id)['codice'] ?? false);
    }

    public function controllaUtente($utente): void
    {
        if (! $utente->isDirty('role_id') || ! ($this->regola((int) $utente->role_id)['unico'] ?? false)) {
            return;
        }

        if (AdminProxy::modelClass()::where('role_id', $utente->role_id)->whereKeyNot($utente->id ?? 0)->exists()) {
            throw ValidationException::withMessages(['role_id' => 'L\'Amministratore Tecnico è unico: esiste già un account con questo ruolo.']);
        }
    }

    public function controllaRuolo($ruolo): void
    {
        if ($this->creazione || $ruolo->permission_type === 'all' || ($this->regola((int) $ruolo->id)['utenti'] ?? false)) {
            return;
        }

        foreach ((array) $ruolo->permissions as $permesso) {
            if (Str::is(['settings.users*', 'settings.roles*'], $permesso)) {
                throw ValidationException::withMessages(['permissions' => 'Solo i due amministratori possono gestire utenti e ruoli.']);
            }
        }
    }
}
