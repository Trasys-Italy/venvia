<?php

namespace Venvia\Pezzi\DataGrids;

use Illuminate\Support\Facades\DB;
use Venvia\Pezzi\Models\Pezzo;
use Webkul\DataGrid\DataGrid;

class PezziDataGrid extends DataGrid
{
    protected $primaryColumn = 'id';

    public function prepareQueryBuilder()
    {
        $canale = core()->getDefaultChannel();

        $query = DB::table('venvia_pezzi')
            ->leftJoin('product_flat', function ($join) use ($canale): void {
                $join->on('product_flat.product_id', '=', 'venvia_pezzi.product_id')
                    ->where('product_flat.channel', $canale->code)
                    ->where('product_flat.locale', $canale->default_locale->code);
            })
            ->select('venvia_pezzi.id', 'codice', 'product_flat.name as nome', 'seriale', 'product_flat.price as prezzo', 'canale', 'stato', 'vendita_rif', 'conflitto_rif');

        $this->addFilter('id', 'venvia_pezzi.id');
        $this->addFilter('nome', 'product_flat.name');
        $this->addFilter('prezzo', 'product_flat.price');

        return $query;
    }

    public function prepareColumns()
    {
        // La tabella mostra i valori come HTML: i testi vanno sempre protetti.
        $testo = fn (string $indice, string $nome, ?callable $mostra = null) => $this->addColumn([
            'index' => $indice, 'label' => $nome, 'type' => 'string', 'searchable' => true, 'sortable' => true, 'filterable' => true,
            'closure' => $mostra ?? fn ($riga) => e($riga->$indice),
        ]);
        $importo = fn (string $indice, string $nome) => $this->addColumn([
            'index' => $indice, 'label' => $nome, 'type' => 'decimal', 'sortable' => true, 'filterable' => true,
            'closure' => fn ($riga) => core()->formatBasePrice($riga->$indice),
        ]);
        $scelta = fn (string $indice, string $nome, array $voci) => $this->addColumn([
            'index' => $indice, 'label' => $nome, 'type' => 'string', 'sortable' => true, 'filterable' => true,
            'filterable_type' => 'dropdown',
            'filterable_options' => array_map(fn ($id, $voce) => ['label' => $voce, 'value' => $id], array_keys($voci), $voci),
            'closure' => fn ($riga) => $voci[$riga->$indice] ?? $riga->$indice,
        ]);

        $testo('codice', 'Codice');
        $testo('nome', 'Prodotto');
        $testo('seriale', 'Seriale o IMEI');
        $importo('prezzo', 'Prezzo');
        $scelta('canale', 'Canale', Pezzo::CANALI);
        $scelta('stato', 'Stato', Pezzo::STATI);
        $testo('vendita_rif', 'Venduto con', fn ($riga) => e($riga->vendita_rif)
            .($riga->conflitto_rif ? '<br><span class="text-red-600">Da rimborsare: '.e($riga->conflitto_rif).'</span>' : ''));
    }

    public function prepareActions()
    {
        $this->addAction([
            'icon' => 'icon-edit',
            'title' => 'Apri',
            'method' => 'GET',
            'url' => fn ($riga) => route('admin.venvia.pezzi.edit', $riga->id),
        ]);
    }
}
