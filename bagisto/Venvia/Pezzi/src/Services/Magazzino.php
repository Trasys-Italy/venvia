<?php

namespace Venvia\Pezzi\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stevebauman\Purify\Facades\Purify;
use Venvia\Pezzi\Models\Pezzo;
use Webkul\Product\Jobs\UpdateCreateInventoryIndex;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Sales\Exceptions\InsufficientInventoryException;

/**
 * Regole sui pezzi. Bagisto è il server del negozio e comanda su pezzi, prezzi e schede.
 * Ogni cambiamento diventa un evento da mandare al sito: mai quantità, sempre singoli pezzi.
 */
class Magazzino
{
    private const CANALI_NEGOZIO = ['entrambi', 'negozio'];

    private bool $salvataggio = false;

    public function __construct(private ProductRepository $prodotti) {}

    public function registraEvento(string $tipo, string $pezzoUid, array $dati): void
    {
        DB::table('venvia_eventi')->insert([
            'uid' => bin2hex(random_bytes(16)),
            'nostro' => true,
            'tipo' => $tipo,
            'pezzo_uid' => $pezzoUid,
            'dati' => json_encode($dati, JSON_THROW_ON_ERROR),
        ]);
    }

    /* ---------- Schede e giacenza ---------- */

    /** Salva pezzo e scheda insieme: se qualcosa fallisce non resta nulla a metà. */
    public function salva(Pezzo $pezzo, array $scheda): Pezzo
    {
        $this->salvataggio = true;

        try {
            DB::transaction(fn () => $this->salvaTutto($pezzo, $scheda));
        } finally {
            $this->salvataggio = false;
        }

        return $pezzo;
    }

    private function salvaTutto(Pezzo $pezzo, array $scheda): void
    {
        $pezzo->uid ??= bin2hex(random_bytes(16));
        $pezzo->codice = $pezzo->codice ?: 'VV'.strtoupper(substr($pezzo->uid, 0, 8));
        $precedente = $pezzo->product_id;
        $prodotto = $this->salvaScheda($scheda + ['sku' => $pezzo->codice]);
        $pezzo->product_id = $prodotto->id;
        $pezzo->save();
        $this->ricalcola($prodotto->id);

        if ($precedente && $precedente !== $prodotto->id) {
            $this->ricalcola($precedente);
        }

        $this->pubblica($pezzo);
    }

    /** Manda al sito pezzo e scheda. Costo, seriale e note restano in negozio. */
    public function pubblica(Pezzo $pezzo): void
    {
        $canale = core()->getDefaultChannel();
        $scheda = DB::table('product_flat')->where('product_id', $pezzo->product_id)
            ->where('channel', $canale->code)->where('locale', $canale->default_locale->code)->first();

        if (! $scheda) {
            Log::warning('Venvia: scheda prodotto mancante per il pezzo '.$pezzo->codice);

            return;
        }

        $this->registraEvento('pezzo', $pezzo->uid, [
            'codice' => $pezzo->codice,
            'grado' => (string) $pezzo->grado,
            'canale' => $pezzo->canale,
            'stato' => $pezzo->stato,
            'scheda' => [
                'riferimento' => $scheda->sku,
                // PrestaShop rifiuta questi caratteri nel nome e gli script nella descrizione.
                'nome' => Str::limit(trim(preg_replace('/[<>;=#{}]+/', ' ', (string) $scheda->name)) ?: $pezzo->codice, 120, ''),
                'descrizione' => Purify::clean((string) $scheda->description),
                'prezzo' => (float) $scheda->price,
                'condizione' => $pezzo->condizione,
                'attiva' => (bool) $scheda->status,
            ],
        ]);
    }

    /** Prezzo o testi cambiati dalla normale pagina prodotto di Bagisto: anche il sito va aggiornato. */
    public function schedaModificata($prodotto): void
    {
        if ($this->salvataggio) {
            return;
        }

        $pezzi = Pezzo::where('product_id', $prodotto->id)->where('stato', '<>', 'venduto')->get();

        if ($pezzi->isNotEmpty()) {
            $pezzi->each(fn (Pezzo $pezzo) => $this->pubblica($pezzo));
            $this->ricalcola($prodotto->id);
        }
    }

    /** Un sito nuovo parte vuoto: riceve tutti i pezzi ancora in negozio. */
    public function ripubblicaTutto(): void
    {
        DB::transaction(function (): void {
            DB::table('venvia_eventi')->where('nostro', true)->update(['inviato' => true]);
            Pezzo::where('stato', '<>', 'venduto')->orderBy('id')->each(fn (Pezzo $pezzo) => $this->pubblica($pezzo));
        });
    }

    private function salvaScheda(array $scheda): Product
    {
        $sku = Str::slug($scheda['riferimento'] ?? '') ?: Str::slug($scheda['sku']);
        $prodotto = Product::where('sku', $sku)->first();

        if ($prodotto && $prodotto->type !== 'simple') {
            throw new \DomainException('Il riferimento è già usato da un prodotto di altro tipo.');
        }

        $nuovo = ! $prodotto;

        if ($nuovo) {
            Event::dispatch('catalog.product.create.before');
            $prodotto = $this->prodotti->create(['type' => 'simple', 'attribute_family_id' => 1, 'sku' => $sku]);
            Event::dispatch('catalog.product.create.after', $prodotto);
        }

        $canale = core()->getDefaultChannel();
        $dati = [
            'channel' => $canale->code,
            'locale' => $canale->default_locale->code,
            'sku' => $sku,
            'name' => $scheda['nome'],
            'price' => $scheda['prezzo'],
        ];

        if ($nuovo || $scheda['descrizione'] !== null) {
            $dati['description'] = $scheda['descrizione'] ?: $scheda['nome'];
        }

        if ($nuovo) {
            $dati += [
                'short_description' => $scheda['nome'],
                'url_key' => Str::slug($scheda['nome'].'-'.$sku),
                'weight' => 1,
                'status' => 1,
                'visible_individually' => 1,
                'guest_checkout' => 1,
                'manage_stock' => 1,
                'channels' => [$canale->id],
                'categories' => [$canale->root_category_id],
            ];
        }

        Event::dispatch('catalog.product.update.before', $prodotto->id);
        // Senza l'elenco degli attributi Bagisto azzererebbe categorie e canali di una scheda esistente.
        $prodotto = $this->prodotti->update($dati, $prodotto->id, $nuovo ? [] : array_diff(array_keys($dati), ['channel', 'locale']));
        Event::dispatch('catalog.product.update.after', $prodotto);

        return $prodotto;
    }

    /**
     * Bagisto toglie dalla giacenza i pezzi ordinati e non ancora spediti: qui vanno riaggiunti,
     * altrimenti lo stesso pezzo verrebbe scalato due volte.
     */
    public function ricalcola(int $prodottoId): void
    {
        $sorgente = core()->getDefaultChannel()->inventory_sources->where('status', 1)->first();

        if (! $sorgente) {
            throw new \DomainException('Nessun magazzino attivo nel canale predefinito.');
        }

        $vendibili = Pezzo::where('product_id', $prodottoId)->where('stato', 'disponibile')->whereIn('canale', self::CANALI_NEGOZIO)->count();
        $ordinati = (int) DB::table('product_ordered_inventories')->where('product_id', $prodottoId)->sum('qty');

        DB::table('product_inventories')->updateOrInsert(
            ['product_id' => $prodottoId, 'inventory_source_id' => $sorgente->id, 'vendor_id' => 0],
            ['qty' => $vendibili + $ordinati]
        );

        // Subito, senza aspettare la coda: chi compra deve vedere la disponibilità giusta.
        DB::afterCommit(fn () => UpdateCreateInventoryIndex::dispatchSync([$prodottoId]));
    }

    public function ricalcolaOrdine($ordine): void
    {
        $prodotti = $ordine->items->pluck('product_id')->unique();

        foreach (Pezzo::whereIn('product_id', $prodotti)->distinct()->pluck('product_id') as $id) {
            $this->ricalcola($id);
        }
    }

    /* ---------- Vendite ---------- */

    /** Prende il pezzo solo se è ancora disponibile: di due vendite contemporanee ne passa una. */
    private function prendi(int $id, string $vendita, string $riferimento): bool
    {
        return Pezzo::whereKey($id)->where('stato', 'disponibile')
            ->update(['stato' => 'venduto', 'vendita_uid' => $vendita, 'vendita_rif' => $riferimento]) === 1;
    }

    public function vendiAlBanco(Pezzo $pezzo): bool
    {
        if (! in_array($pezzo->canale, self::CANALI_NEGOZIO, true)) {
            return false;
        }

        return DB::transaction(function () use ($pezzo): bool {
            $vendita = 'negozio-'.bin2hex(random_bytes(12));

            if (! $this->prendi($pezzo->id, $vendita, 'Banco')) {
                return false;
            }

            $this->registraEvento('venduto', $pezzo->uid, ['vendita' => $vendita, 'riferimento' => 'Banco']);
            $this->ricalcola($pezzo->product_id);

            return true;
        });
    }

    public function annullaVenditaAlBanco(Pezzo $pezzo): bool
    {
        return DB::transaction(function () use ($pezzo): bool {
            $pezzo = Pezzo::lockForUpdate()->find($pezzo->id);

            if ($pezzo->stato !== 'venduto' || $pezzo->vendita_rif !== 'Banco' || $pezzo->conflitto_uid) {
                return false;
            }

            $vendita = $pezzo->vendita_uid;
            $pezzo->update(['stato' => 'disponibile', 'vendita_uid' => null, 'vendita_rif' => null]);
            $this->registraEvento('annullato', $pezzo->uid, ['vendita' => $vendita]);
            $this->ricalcola($pezzo->product_id);

            return true;
        });
    }

    private function venditaOrdine($ordine): string
    {
        return 'negozio-ordine-'.$ordine->id;
    }

    /** Gira nella stessa transazione dell'ordine Bagisto: se il pezzo manca, l'ordine non nasce. */
    public function assegnaOrdine($ordine): void
    {
        $vendita = $this->venditaOrdine($ordine);

        foreach ($ordine->items()->get()->groupBy('product_id') as $prodottoId => $righe) {
            if (! $prodottoId || ! Pezzo::where('product_id', $prodottoId)->exists()) {
                continue;
            }

            $quantita = (int) $righe->sum('qty_ordered');
            $pezzi = Pezzo::where('product_id', $prodottoId)->where('stato', 'disponibile')
                ->whereIn('canale', self::CANALI_NEGOZIO)->orderBy('id')->limit($quantita)->lockForUpdate()->get();

            if ($pezzi->count() < $quantita) {
                throw new InsufficientInventoryException('Il pezzo non è più disponibile.');
            }

            foreach ($pezzi as $pezzo) {
                $pezzo->update(['stato' => 'venduto', 'vendita_uid' => $vendita, 'vendita_rif' => '#'.$ordine->increment_id]);
                $this->registraEvento('venduto', $pezzo->uid, ['vendita' => $vendita, 'riferimento' => '#'.$ordine->increment_id]);
            }

            $this->ricalcola((int) $prodottoId);
        }
    }

    public function liberaOrdine($ordine): void
    {
        DB::transaction(function () use ($ordine): void {
            $vendita = $this->venditaOrdine($ordine);

            foreach (Pezzo::where('vendita_uid', $vendita)->whereNull('conflitto_uid')->lockForUpdate()->get() as $pezzo) {
                $pezzo->update(['stato' => 'disponibile', 'vendita_uid' => null, 'vendita_rif' => null]);
                $this->registraEvento('annullato', $pezzo->uid, ['vendita' => $vendita]);
            }

            $this->ricalcolaOrdine($ordine);
        });
    }

    /* ---------- Eventi ricevuti dal sito ---------- */

    public function applica(array $evento, string $sito, bool $reale): void
    {
        DB::transaction(function () use ($evento, $sito, $reale): void {
            $nuovo = DB::table('venvia_eventi')->insertOrIgnore([
                'uid' => $evento['uid'],
                'nostro' => false,
                'sito' => $sito,
                'numero_remoto' => $evento['id'],
                'tipo' => $evento['tipo'],
                'pezzo_uid' => $evento['pezzo'],
                'dati' => json_encode($evento['dati'], JSON_THROW_ON_ERROR),
            ]);

            if (! $nuovo) {
                return;
            }

            $pezzo = Pezzo::where('uid', $evento['pezzo'])->lockForUpdate()->first();

            if (! $pezzo) {
                Log::warning('Venvia: il sito ha venduto un pezzo sconosciuto al negozio.', $evento);

                return;
            }

            if (! $reale) {
                // Sito di prova: il pezzo vero non si tocca, e sul sito torna subito disponibile.
                if ($evento['tipo'] === 'venduto') {
                    $this->registraEvento('annullato', $pezzo->uid, ['vendita' => $evento['dati']['vendita']]);
                }

                return;
            }

            match ($evento['tipo']) {
                'venduto' => $this->applicaVendita($pezzo, $evento['dati']['vendita'], $evento['dati']['riferimento']),
                'annullato' => $this->applicaAnnullo($pezzo, $evento['dati']['vendita']),
                default => throw new \DomainException('Evento sconosciuto: '.$evento['tipo']),
            };

            $this->ricalcola($pezzo->product_id);
        });
    }

    /** Se il pezzo è già uscito dal negozio vale quella vendita, e l'ordine web va rimborsato. */
    private function applicaVendita(Pezzo $pezzo, string $vendita, string $riferimento): void
    {
        if ($pezzo->vendita_uid === $vendita) {
            return;
        }

        $pezzo->update($pezzo->stato === 'venduto'
            ? ['conflitto_uid' => $vendita, 'conflitto_rif' => $riferimento]
            : ['stato' => 'venduto', 'vendita_uid' => $vendita, 'vendita_rif' => $riferimento]);
    }

    private function applicaAnnullo(Pezzo $pezzo, string $vendita): void
    {
        if ($pezzo->conflitto_uid === $vendita) {
            $pezzo->update(['conflitto_uid' => null, 'conflitto_rif' => null]);
        } elseif ($pezzo->vendita_uid === $vendita) {
            $pezzo->update(['stato' => 'disponibile', 'vendita_uid' => null, 'vendita_rif' => null]);
        }
    }
}
