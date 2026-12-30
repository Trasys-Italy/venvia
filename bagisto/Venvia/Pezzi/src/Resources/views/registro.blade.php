<x-admin::layouts>
    <x-slot:title>Registro</x-slot>

    <p class="text-xl font-bold text-gray-800 dark:text-white">Registro di accessi e operazioni</p>
    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Si può solo leggere. I costi compaiono come "cambiato", senza importo.</p>

    <x-admin::datagrid :src="route('admin.venvia.registro.index')" />
</x-admin::layouts>
