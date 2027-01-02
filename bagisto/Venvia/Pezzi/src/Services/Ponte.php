<?php

namespace Venvia\Pezzi\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Scambio firmato con il modulo PrestaShop venviamagazzino. Chiama sempre il negozio. */
class Ponte
{
    private const LOTTO = 100;

    private const TOLLERANZA = 300;

    public function __construct(private Magazzino $magazzino) {}

    public function configurato(): bool
    {
        return $this->url() !== '' && $this->chiave() !== '';
    }

    /** In mancanza di una scelta esplicita il sito è di prova. */
    public function reale(): bool
    {
        return core()->getConfigData('venvia.sito.collegamento.modalita') === 'reale';
    }

    private function url(): string
    {
        return rtrim((string) core()->getConfigData('venvia.sito.collegamento.url'), '/');
    }

    private function chiave(): string
    {
        return (string) core()->getConfigData('venvia.sito.collegamento.chiave');
    }

    public static function stato(string $nome): ?string
    {
        return DB::table('venvia_stato')->where('nome', $nome)->value('valore');
    }

    public static function annota(string $nome, ?string $valore): void
    {
        DB::table('venvia_stato')->updateOrInsert(['nome' => $nome], ['valore' => $valore]);
    }

    public function sincronizza(): array
    {
        $blocco = Cache::lock('venvia-sincronizza', 300);

        if (! $blocco->get()) {
            return ['inviati' => 0, 'ricevuti' => 0, 'occupato' => true];
        }

        try {
            $esito = $this->scambia();
            self::annota('ultimo_contatto', (string) time());
            self::annota('ultimo_errore', null);

            return $esito;
        } catch (Throwable $e) {
            self::annota('ultimo_errore', $e->getMessage());

            throw $e;
        } finally {
            $blocco->release();
        }
    }

    private function scambia(): array
    {
        $url = $this->url();

        if (! str_starts_with($url, 'https://') && ! config('app.venvia_prova_http')) {
            throw new RuntimeException('L\'indirizzo del sito deve iniziare con https://');
        }

        $sito = md5($url);
        $reale = $this->reale();

        if (self::stato('sito') !== $sito) {
            $this->magazzino->ripubblicaTutto();
            self::annota('sito', $sito);
        }

        $inviati = $ricevuti = 0;

        do {
            $nostri = DB::table('venvia_eventi')->where('nostro', true)->where('inviato', false)->orderBy('id')->limit(self::LOTTO)->get();
            $risposta = $this->chiama($url, [
                'dopo' => (int) DB::table('venvia_eventi')->where('sito', $sito)->max('numero_remoto'),
                'eventi' => $nostri->map(fn ($e) => [
                    'id' => $e->id, 'uid' => $e->uid, 'tipo' => $e->tipo, 'pezzo' => $e->pezzo_uid, 'dati' => json_decode($e->dati, true),
                ])->all(),
            ]);

            DB::table('venvia_eventi')->whereIn('id', $nostri->pluck('id'))->update(['inviato' => true]);

            foreach ($risposta['eventi'] as $evento) {
                $this->magazzino->applica($evento, $sito, $reale);
            }

            $inviati += $nostri->count();
            $ricevuti += count($risposta['eventi']);
        } while ($nostri->count() === self::LOTTO || count($risposta['eventi']) === self::LOTTO);

        return ['inviati' => $inviati, 'ricevuti' => $ricevuti];
    }

    private function chiama(string $url, array $richiesta): array
    {
        $corpo = json_encode($richiesta, JSON_THROW_ON_ERROR);
        $ora = (string) time();

        $r = Http::connectTimeout(5)->timeout(30)->withoutRedirecting()->withBody($corpo, 'application/json')
            ->withHeaders(['X-Venvia-Ora' => $ora, 'X-Venvia-Firma' => $this->firma('richiesta', $ora, $corpo)])
            ->post($url.'/index.php?fc=module&module=venviamagazzino&controller=sync');

        if ($r->redirect()) {
            throw new RuntimeException('Il sito rimanda a un altro indirizzo: usare esattamente quello del negozio PrestaShop ('.$r->header('Location').').');
        }

        if ($r->status() !== 200) {
            throw new RuntimeException('Il sito ha risposto con un errore ('.$r->status().'). Controllare indirizzo, chiave e ruolo del modulo PrestaShop.');
        }

        $oraRisposta = $r->header('X-Venvia-Ora');

        if (! ctype_digit($oraRisposta) || abs(time() - (int) $oraRisposta) > self::TOLLERANZA
            || ! hash_equals($this->firma('risposta', $oraRisposta, $r->body()), $r->header('X-Venvia-Firma'))) {
            throw new RuntimeException('La risposta del sito non è firmata correttamente. Controllare la chiave.');
        }

        return $r->json();
    }

    private function firma(string $verso, string $ora, string $corpo): string
    {
        return hash_hmac('sha256', $verso."\n".$ora."\n".$corpo, $this->chiave());
    }
}
