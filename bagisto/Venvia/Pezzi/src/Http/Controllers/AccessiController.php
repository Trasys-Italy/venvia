<?php

namespace Venvia\Pezzi\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Venvia\Pezzi\DataGrids\RegistroDataGrid;
use Venvia\Pezzi\Services\Ponte;
use Venvia\Pezzi\Services\Registro;

class AccessiController extends Controller
{
    public function registro()
    {
        return request()->ajax() ? datagrid(RegistroDataGrid::class)->process() : view('venvia::registro');
    }

    public function regole()
    {
        return view('venvia::regole', ['limite' => Ponte::stato('limite_acquisto')]);
    }

    public function salvaRegole(Request $richiesta, Registro $registro)
    {
        $richiesta->merge(['limite' => str_replace(',', '.', trim((string) $richiesta->input('limite')))]);
        $richiesta->validate(['limite' => ['nullable', 'numeric', 'min:0', 'max:9999999']], ['limite.*' => 'Scrivere un importo valido, per esempio 150 o 150,50.']);

        $limite = $richiesta->input('limite') === '' ? null : (string) (float) $richiesta->input('limite');
        $registro->nota('limite per acquisto: '.(Ponte::stato('limite_acquisto') ?? 'non impostato').' > '.($limite ?? 'non impostato'));
        Ponte::annota('limite_acquisto', $limite);

        return redirect()->route('admin.venvia.regole.edit')->with('success', 'Regole salvate.');
    }
}
