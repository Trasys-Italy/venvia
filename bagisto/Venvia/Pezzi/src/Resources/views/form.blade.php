@php
    use Venvia\Pezzi\Models\Pezzo;

    $venduto = $pezzo->stato === 'venduto';
    $numero = fn ($n) => $n === null ? '' : number_format((float) $n, 2, ',', '');
    $descrizione = \Venvia\Pezzi\Http\Controllers\PezziController::testoSemplice($prodotto?->description);
    $stati = array_diff_key(Pezzo::STATI, ['venduto' => 1]);
    $costi = bouncer()->hasPermission('venvia.pezzi.costi');
@endphp

<x-admin::layouts>
    <x-slot:title>{{ $pezzo->exists ? 'Pezzo '.$pezzo->codice : 'Nuovo pezzo' }}</x-slot>

    @if ($pezzo->exists)
        <div class="mb-4 flex items-center justify-between gap-4 max-sm:flex-wrap">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Stato: <strong>{{ Pezzo::STATI[$pezzo->stato] }}</strong>
                @if ($pezzo->vendita_rif) ({{ $pezzo->vendita_rif }}) @endif
                @if ($pezzo->conflitto_rif) <span class="text-red-600">Da rimborsare online: {{ $pezzo->conflitto_rif }}</span> @endif
            </p>

            @if (bouncer()->hasPermission('venvia.pezzi.vendi'))
                @if ($pezzo->stato === 'disponibile' && $pezzo->canale !== 'online')
                    <form method="POST" action="{{ route('admin.venvia.pezzi.vendi', $pezzo->id) }}">
                        @csrf
                        <button type="submit" class="secondary-button">Venduto al banco</button>
                    </form>
                @elseif ($venduto && $pezzo->vendita_rif === 'Banco' && ! $pezzo->conflitto_uid)
                    <form method="POST" action="{{ route('admin.venvia.pezzi.annulla', $pezzo->id) }}">
                        @csrf
                        <button type="submit" class="secondary-button">Annulla vendita al banco</button>
                    </form>
                @endif
            @endif
        </div>
    @endif

    <x-admin::form :action="$pezzo->exists ? route('admin.venvia.pezzi.update', $pezzo->id) : route('admin.venvia.pezzi.store')" :method="$pezzo->exists ? 'PUT' : 'POST'">
        <div class="flex items-center justify-between">
            <p class="text-xl font-bold text-gray-800 dark:text-white">{{ $pezzo->exists ? 'Pezzo '.$pezzo->codice : 'Nuovo pezzo' }}</p>

            <div class="flex items-center gap-x-2.5">
                <a href="{{ route('admin.venvia.pezzi.index') }}" class="transparent-button hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800">Indietro</a>

                @if (! $venduto && bouncer()->hasPermission('venvia.pezzi.modifica'))
                    <button type="submit" class="primary-button">Salva</button>
                @endif
            </div>
        </div>

        <div class="mt-3.5 flex gap-2.5 max-xl:flex-wrap">
            <div class="box-shadow flex-1 rounded-sm bg-white p-4 dark:bg-gray-900">
                <p class="mb-4 text-base font-semibold text-gray-800 dark:text-white">Scheda di vendita</p>
                @include('venvia::campo', ['nome' => 'nome', 'etichetta' => 'Nome', 'valore' => $prodotto?->name, 'obbligatorio' => true])
                @include('venvia::campo', ['nome' => 'descrizione', 'etichetta' => 'Descrizione', 'valore' => $descrizione, 'tipo' => 'textarea'])
                @include('venvia::campo', ['nome' => 'prezzo', 'etichetta' => 'Prezzo di vendita', 'valore' => $numero($prodotto?->price), 'obbligatorio' => true])
                @include('venvia::campo', ['nome' => 'riferimento', 'etichetta' => 'Riferimento della scheda', 'valore' => $prodotto?->sku, 'aiuto' => 'Pezzi con lo stesso riferimento condividono nome, descrizione e prezzo. Vuoto per un pezzo unico.'])
                @include('venvia::campo', ['nome' => 'canale', 'etichetta' => 'In vendita', 'valore' => $pezzo->canale, 'voci' => Pezzo::CANALI])
                @if (! $venduto)
                    @include('venvia::campo', ['nome' => 'stato', 'etichetta' => 'Stato', 'valore' => $pezzo->stato, 'voci' => $stati])
                @endif
            </div>

            <div class="box-shadow flex-1 rounded-sm bg-white p-4 dark:bg-gray-900">
                <p class="mb-4 text-base font-semibold text-gray-800 dark:text-white">Oggetto</p>
                @include('venvia::campo', ['nome' => 'codice', 'etichetta' => 'Codice del pezzo', 'valore' => $pezzo->codice, 'aiuto' => 'Vuoto per generarlo.'])
                @include('venvia::campo', ['nome' => 'condizione', 'etichetta' => 'Condizione', 'valore' => $pezzo->condizione, 'voci' => Pezzo::CONDIZIONI])
                @include('venvia::campo', ['nome' => 'grado', 'etichetta' => 'Grado', 'valore' => $pezzo->grado, 'voci' => Pezzo::GRADI])
                @include('venvia::campo', ['nome' => 'tipo_seriale', 'etichetta' => 'Tipo di seriale', 'valore' => $pezzo->tipo_seriale, 'voci' => Pezzo::SERIALI])
                @include('venvia::campo', ['nome' => 'seriale', 'etichetta' => 'Seriale o IMEI', 'valore' => $pezzo->seriale])
                @if ($costi)
                    @include('venvia::campo', ['nome' => 'costo', 'etichetta' => 'Costo di acquisto', 'valore' => $numero($pezzo->costo)])
                @endif
                @if ($costi || bouncer()->hasPermission('venvia.pezzi.spese'))
                    @include('venvia::campo', ['nome' => 'spese', 'etichetta' => 'Spese di riparazione', 'valore' => $numero($pezzo->spese)])
                @endif
                @include('venvia::campo', ['nome' => 'regime_iva', 'etichetta' => 'IVA', 'valore' => $pezzo->regime_iva, 'voci' => Pezzo::REGIMI])
                @include('venvia::campo', ['nome' => 'note', 'etichetta' => 'Note interne', 'valore' => $pezzo->note, 'tipo' => 'textarea', 'aiuto' => 'Costo, seriale e note non vengono inviati al sito online.'])
            </div>
        </div>
    </x-admin::form>
</x-admin::layouts>
