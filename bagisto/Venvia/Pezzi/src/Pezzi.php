<?php

namespace Venvia\Pezzi;

use Illuminate\Support\Facades\DB;
use Webkul\Sales\Exceptions\InsufficientInventoryException;
use Webkul\Product\Models\Product;

/** Prova: stesso nucleo del modulo PrestaShop, con un solo database per negozio e sito. */
class Pezzi
{
    /** Gira nella stessa transazione dell'ordine: se il pezzo manca, l'ordine non nasce. */
    public function assegna($ordine): void
    {
        foreach ($ordine->items as $riga) {
            if (! DB::table('venvia_pezzi')->where('product_id', $riga->product_id)->exists()) {
                continue;
            }
            for ($i = 0; $i < (int) $riga->qty_ordered; $i++) {
                $this->prendi($riga->product_id, 'ordine-'.$ordine->id);
            }
        }
    }

    public function libera($ordine): void
    {
        DB::table('venvia_pezzi')->where('vendita', 'ordine-'.$ordine->id)->update(['stato' => 'disponibile', 'vendita' => null]);
    }

    public function vendiAlBanco(string $codice): bool
    {
        return DB::transaction(function () use ($codice) {
            $pezzo = DB::table('venvia_pezzi')->where('codice', $codice)->lockForUpdate()->first();
            if ($pezzo->stato !== 'disponibile') {
                return false;
            }
            DB::table('venvia_pezzi')->where('id', $pezzo->id)->update(['stato' => 'venduto', 'vendita' => 'negozio-'.$codice]);
            if ($pezzo->uid) {
                PonteOnline::evento('venduto', $pezzo->uid, ['vendita' => 'negozio-'.$codice, 'riferimento' => 'Banco']);
            }
            Product::find($pezzo->product_id)->inventories()->where('qty', '>', 0)->limit(1)->decrement('qty');

            return true;
        });
    }

    private function prendi(int $prodotto, string $vendita): void
    {
        $id = DB::table('venvia_pezzi')->where('product_id', $prodotto)->where('stato', 'disponibile')->lockForUpdate()->value('id');
        if (! $id) {
            throw new InsufficientInventoryException('Pezzo non più disponibile');
        }
        DB::table('venvia_pezzi')->where('id', $id)->update(['stato' => 'venduto', 'vendita' => $vendita]);
    }
}
