<?php

namespace Venvia\Pezzi\DataGrids;

use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;

class RegistroDataGrid extends DataGrid
{
    protected $primaryColumn = 'id';

    public function prepareQueryBuilder()
    {
        return DB::table('venvia_registro')->select('id', 'quando', 'utente', 'azione', 'riuscita', 'dettagli', 'ip');
    }

    public function prepareColumns()
    {
        $this->addColumn([
            'index' => 'quando', 'label' => 'Quando', 'type' => 'datetime', 'sortable' => true, 'filterable' => true, 'filterable_type' => 'datetime_range',
            'closure' => fn ($riga) => core()->formatDate($riga->quando, 'd/m/Y H:i:s'),
        ]);

        // La tabella mostra i valori come HTML: i testi vanno sempre protetti.
        foreach (['utente' => 'Utente', 'azione' => 'Azione', 'dettagli' => 'Dettagli', 'ip' => 'Indirizzo'] as $indice => $nome) {
            $this->addColumn([
                'index' => $indice, 'label' => $nome, 'type' => 'string', 'searchable' => true, 'sortable' => $indice !== 'dettagli', 'filterable' => true,
                'closure' => fn ($riga) => '<span class="break-words">'.e($riga->$indice).'</span>',
            ]);
        }

        $this->addColumn([
            'index' => 'riuscita', 'label' => 'Esito', 'type' => 'boolean', 'sortable' => true, 'filterable' => true,
            'closure' => fn ($riga) => $riga->riuscita ? 'Riuscita' : '<span class="text-red-600">Rifiutata</span>',
        ]);
    }
}
