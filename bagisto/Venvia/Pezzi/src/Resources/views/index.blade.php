<x-admin::layouts>
    <x-slot:title>Pezzi</x-slot>

    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
        <p class="text-xl font-bold text-gray-800 dark:text-white">Pezzi</p>

        <div class="flex items-center gap-x-2.5">
            @if ($configurato && bouncer()->hasPermission('venvia.pezzi.sincronizza'))
                <form method="POST" action="{{ route('admin.venvia.pezzi.sincronizza') }}">
                    @csrf
                    <button type="submit" class="secondary-button">Sincronizza ora</button>
                </form>
            @endif

            @if (bouncer()->hasPermission('venvia.pezzi.modifica'))
                <a href="{{ route('admin.venvia.pezzi.create') }}" class="primary-button">Nuovo pezzo</a>
            @endif
        </div>
    </div>

    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
        @if (! $configurato)
            Il sito online non è ancora collegato. Indirizzo e chiave si impostano in Configura, Venvia, Sito PrestaShop.
        @elseif ($errore)
            <span class="text-red-600">Ultima sincronizzazione non riuscita: {{ $errore }}</span>
        @elseif ($contatto)
            Ultimo contatto con il sito: {{ core()->formatDate(\Illuminate\Support\Carbon::createFromTimestamp((int) $contatto), 'd/m/Y H:i') }}
        @else
            Collegamento impostato, in attesa della prima sincronizzazione.
        @endif
    </p>

    @if ($configurato && ! $reale)
        <p class="mt-2 text-sm font-semibold text-gray-800 dark:text-white">Sito di prova: gli ordini fatti sul sito non toccano il magazzino.</p>
    @endif

    @if ($conflitti)
        <p class="mt-2 text-sm font-semibold text-red-600">
            Pezzi venduti sia in negozio sia online: {{ $conflitti }}. Rimborsare o annullare su PrestaShop gli ordini indicati in rosso nella colonna "Venduto con".
        </p>
    @endif

    <x-admin::datagrid :src="route('admin.venvia.pezzi.index')" />
</x-admin::layouts>
