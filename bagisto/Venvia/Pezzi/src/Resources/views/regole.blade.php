<x-admin::layouts>
    <x-slot:title>Regole di acquisto</x-slot>

    <x-admin::form :action="route('admin.venvia.regole.update')" method="PUT">
        <div class="flex items-center justify-between">
            <p class="text-xl font-bold text-gray-800 dark:text-white">Regole di acquisto</p>
            <button type="submit" class="primary-button">Salva</button>
        </div>

        <div class="box-shadow mt-3.5 max-w-xl rounded-sm bg-white p-4 dark:bg-gray-900">
            @include('venvia::campo', ['nome' => 'limite', 'etichetta' => 'Importo massimo per acquisto ('.core()->getBaseCurrencyCode().')', 'valore' => $limite === null ? '' : number_format((float) $limite, 2, ',', ''), 'aiuto' => 'Vale per chi non ha il permesso "Acquistare oltre il limite di importo". Finché è vuoto, ogni costo va registrato da un responsabile autorizzato.'])
        </div>
    </x-admin::form>
</x-admin::layouts>
