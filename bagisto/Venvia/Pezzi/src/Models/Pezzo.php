<?php

namespace Venvia\Pezzi\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Product\Models\Product;

/** Un singolo oggetto fisico. Pezzi equivalenti possono condividere la stessa scheda prodotto. */
class Pezzo extends Model
{
    public const STATI = ['lavorazione' => 'In lavorazione', 'disponibile' => 'Disponibile', 'venduto' => 'Venduto', 'ritirato' => 'Ritirato'];

    public const CANALI = ['entrambi' => 'Negozio e online', 'negozio' => 'Solo negozio', 'online' => 'Solo online'];

    public const GRADI = ['' => 'Non indicato', 'A' => 'A, come nuovo', 'B' => 'B, buono', 'C' => 'C, usurato', 'ricambi' => 'Per ricambi'];

    public const SERIALI = ['nessuno' => 'Nessuno', 'seriale' => 'Numero di serie', 'imei' => 'IMEI', 'altro' => 'Altro'];

    public const REGIMI = ['margine' => 'Regime del margine', 'ordinario' => 'IVA ordinaria'];

    public const CONDIZIONI = ['used' => 'Usato', 'refurbished' => 'Ricondizionato', 'open_box' => 'Confezione aperta', 'damaged' => 'Danneggiato', 'new' => 'Nuovo'];

    protected $table = 'venvia_pezzi';

    protected $guarded = ['id'];

    protected $casts = ['costo' => 'decimal:4', 'spese' => 'decimal:4'];

    public function prodotto()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public static function imeiValido(string $imei): bool
    {
        if (! preg_match('/^\d{15}$/', $imei)) {
            return false;
        }

        $somma = 0;

        foreach (str_split($imei) as $i => $cifra) {
            $n = (int) $cifra * ($i % 2 ? 2 : 1);
            $somma += $n > 9 ? $n - 9 : $n;
        }

        return $somma % 10 === 0;
    }
}
