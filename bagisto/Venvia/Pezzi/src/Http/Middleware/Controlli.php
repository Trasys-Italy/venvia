<?php

namespace Venvia\Pezzi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Venvia\Pezzi\Services\Accessi;
use Venvia\Pezzi\Services\Registro;

/** Passaggio comune a tutte le pagine di amministrazione: codice obbligatorio, impostazioni riservate, registro. */
class Controlli
{
    /** Accesso e uscita hanno righe proprie; gli altri sono preferenze o notifiche personali. */
    private const NON_REGISTRATI = [
        'admin.session.*', 'admin.notification.*', 'admin.datagrid.*', 'admin.magic_ai.*', 'admin.tinymce.*', 'admin.command_palette.*',
    ];

    public function __construct(private Accessi $accessi, private Registro $registro) {}

    public function handle(Request $richiesta, Closure $avanti)
    {
        if (! $richiesta->routeIs('admin.*')) {
            return $avanti($richiesta);
        }

        $utente = auth()->guard('admin')->user();
        $risposta = ($utente ? $this->blocca($richiesta, $utente) : null) ?? $avanti($richiesta);

        if (! $richiesta->isMethodSafe() && ! $richiesta->routeIs(self::NON_REGISTRATI)) {
            $this->registro->scrivi(
                $this->azione($richiesta),
                $this->oggetto($richiesta),
                ! $this->inAttesaDelCodice($richiesta, $utente) && $risposta->getStatusCode() < 400 && ! array_intersect(['error', 'errors'], (array) session('_flash.new')),
                $utente
            );
        }

        return $risposta;
    }

    private function blocca(Request $richiesta, $utente)
    {
        if ($this->accessi->codiceObbligatorio($utente)) {
            $messaggio = 'Per il tuo ruolo il codice di verifica è obbligatorio.';

            if ($richiesta->routeIs('admin.two_factor.disable')) {
                return response()->json(['message' => $messaggio], 403);
            }

            if (! $utente->two_factor_enabled && ! $richiesta->routeIs(['admin.two_factor.*', 'admin.account.*', 'admin.session.*'])) {
                return $richiesta->expectsJson()
                    ? response()->json(['message' => $messaggio], 403)
                    : redirect()->route('admin.account.edit')->with('warning', $messaggio.' Attivalo in questa pagina per continuare.');
            }
        }

        // Bagisto ha un solo permesso per tutte le configurazioni: la chiave del sito ne richiede uno suo.
        $collegamento = $richiesta->routeIs('admin.configuration.*') && ($richiesta->route('slug') === 'venvia' || $richiesta->has('venvia'));

        if ($collegamento && ! bouncer()->hasPermission('venvia.collegamento')) {
            return $richiesta->expectsJson()
                ? response()->json(['message' => 'Il collegamento con il sito è riservato all\'Amministratore Tecnico.'], 403)
                : redirect()->route('admin.configuration.index')->with('error', 'Il collegamento con il sito è riservato all\'Amministratore Tecnico.');
        }

        return null;
    }

    /** Password giusta ma codice non ancora inserito: Bagisto rimanda alla pagina del codice senza eseguire nulla. */
    private function inAttesaDelCodice(Request $richiesta, $utente): bool
    {
        return $utente?->two_factor_enabled && ! $richiesta->routeIs('admin.two_factor.*')
            && (int) session('two_factor_passed_for') !== (int) $utente->id;
    }

    private function azione(Request $richiesta): string
    {
        $percorso = $richiesta->route()->getName();
        $propri = [
            'admin.two_factor.verify.store' => 'Codice di verifica',
            'admin.two_factor.enable' => 'Attivazione del codice di verifica',
            'admin.two_factor.disable' => 'Disattivazione del codice di verifica',
            'admin.forget_password.store' => 'Richiesta nuova password',
            'admin.reset_password.store' => 'Nuova password',
            'admin.account.update' => 'Modifica del proprio account',
            'admin.venvia.pezzi.annulla' => 'Pezzi: annulla vendita al banco',
        ];

        if (isset($propri[$percorso])) {
            return $propri[$percorso];
        }

        $chiave = acl()->getRoles()[$percorso] ?? null;
        $nomi = array_column(config('acl'), 'name', 'key');
        $parti = [];

        for ($voce = (string) $chiave; $voce !== ''; $voce = str_contains($voce, '.') ? Str::beforeLast($voce, '.') : '') {
            array_unshift($parti, trans($nomi[$voce] ?? $voce));
        }

        $metodo = ['POST' => 'invio', 'PUT' => 'modifica', 'PATCH' => 'modifica', 'DELETE' => 'eliminazione'][$richiesta->method()] ?? $richiesta->method();

        return ($parti ? implode(' > ', $parti) : $percorso).' ('.$metodo.')';
    }

    private function oggetto(Request $richiesta): string
    {
        $parametri = array_filter($richiesta->route()->parameters(), 'is_scalar');
        unset($parametri['token']);

        return implode(', ', array_map(fn ($nome, $valore) => $nome.' '.$valore, array_keys($parametri), $parametri));
    }
}
