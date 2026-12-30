<?php

namespace Venvia\Pezzi;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Webkul\Product\Models\Product;

/** Bagisto in negozio, PrestaShop online: stesso scambio firmato del modulo venviamagazzino. */
class PonteOnline
{
    public function __construct(private string $url, private string $chiave) {}

    public static function evento(string $tipo, string $pezzo, array $dati): void
    {
        DB::table('venvia_eventi')->insert(['uid' => bin2hex(random_bytes(16)), 'nostro' => true, 'tipo' => $tipo, 'pezzo' => $pezzo, 'dati' => json_encode($dati)]);
    }

    public static function pubblica(string $codice): void
    {
        $pezzo = DB::table('venvia_pezzi')->where('codice', $codice)->first();
        $uid = $pezzo->uid ?? bin2hex(random_bytes(16));
        DB::table('venvia_pezzi')->where('id', $pezzo->id)->update(['uid' => $uid]);
        $p = Product::find($pezzo->product_id);
        self::evento('pezzo', $uid, ['codice' => $codice, 'grado' => (string) $pezzo->grado, 'canale' => 'entrambi', 'stato' => $pezzo->stato, 'scheda' => [
            'riferimento' => $codice, 'nome' => $p->name, 'descrizione' => (string) $p->description,
            'prezzo' => (float) $p->price, 'condizione' => 'used', 'attiva' => true,
        ]]);
    }

    public function sincronizza(): array
    {
        $nostri = DB::table('venvia_eventi')->where('nostro', true)->where('inviato', false)->orderBy('id')->limit(100)->get();
        $corpo = json_encode([
            'dopo' => (int) DB::table('venvia_eventi')->where('nostro', false)->max('remoto'),
            'eventi' => $nostri->map(fn ($e) => ['id' => $e->id, 'uid' => $e->uid, 'tipo' => $e->tipo, 'pezzo' => $e->pezzo, 'dati' => json_decode($e->dati, true)])->all(),
        ]);
        $ora = (string) time();
        $r = \Illuminate\Support\Facades\Http::timeout(30)->withBody($corpo, 'application/json')
            ->withHeaders(['X-Venvia-Ora' => $ora, 'X-Venvia-Firma' => $this->firma('richiesta', $ora, $corpo)])
            ->post($this->url.'/index.php?fc=module&module=venviamagazzino&controller=sync');
        if ($r->status() !== 200 || ! hash_equals($this->firma('risposta', $r->header('X-Venvia-Ora'), $r->body()), $r->header('X-Venvia-Firma'))) {
            throw new RuntimeException('Risposta non valida: '.$r->status());
        }
        DB::table('venvia_eventi')->whereIn('id', $nostri->pluck('id'))->update(['inviato' => true]);
        foreach ($r->json('eventi') as $e) {
            DB::transaction(fn () => $this->applica($e));
        }

        return ['inviati' => $nostri->count(), 'ricevuti' => count($r->json('eventi'))];
    }

    private function applica(array $e): void
    {
        $nuovo = DB::table('venvia_eventi')->insertOrIgnore(['uid' => $e['uid'], 'nostro' => false, 'remoto' => $e['id'], 'tipo' => $e['tipo'], 'pezzo' => $e['pezzo'], 'dati' => json_encode($e['dati'])]);
        $pezzo = DB::table('venvia_pezzi')->where('uid', $e['pezzo'])->lockForUpdate()->first();
        if (! $nuovo || ! $pezzo) {
            return; // Già ricevuto, oppure pezzo dell'altra prova.
        }
        $giacenza = fn (int $n) => DB::table('product_inventories')->where('product_id', $pezzo->product_id)->increment('qty', $n);
        $riga = DB::table('venvia_pezzi')->where('id', $pezzo->id);
        $vendita = $e['dati']['vendita'];
        if ($e['tipo'] === 'venduto' && $pezzo->stato === 'disponibile') {
            $riga->update(['stato' => 'venduto', 'vendita' => $vendita]);
            $giacenza(-1);
        } elseif ($e['tipo'] === 'venduto' && $pezzo->vendita !== $vendita) {
            $riga->update(['conflitto' => $vendita.' '.$e['dati']['riferimento']]);
        } elseif ($e['tipo'] === 'annullato' && $pezzo->vendita === $vendita) {
            $riga->update(['stato' => 'disponibile', 'vendita' => null]);
            $giacenza(1);
        } elseif ($e['tipo'] === 'annullato') {
            $riga->update(['conflitto' => null]);
        }
    }

    private function firma(string $verso, string $ora, string $corpo): string
    {
        return hash_hmac('sha256', $verso."\n".$ora."\n".$corpo, $this->chiave);
    }
}
