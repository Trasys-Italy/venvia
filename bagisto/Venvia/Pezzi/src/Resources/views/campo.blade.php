<x-admin::form.control-group>
    <x-admin::form.control-group.label class="{{ ($obbligatorio ?? false) ? 'required' : '' }}">{{ $etichetta }}</x-admin::form.control-group.label>

    @if (isset($voci))
        <x-admin::form.control-group.control type="select" :id="$nome" :name="$nome" :value="old($nome, $valore)" :label="$etichetta">
            @foreach ($voci as $id => $voce)
                <option value="{{ $id }}">{{ $voce }}</option>
            @endforeach
        </x-admin::form.control-group.control>
    @else
        <x-admin::form.control-group.control :type="$tipo ?? 'text'" :id="$nome" :name="$nome" :rules="($obbligatorio ?? false) ? 'required' : ''" :value="old($nome, $valore)" :label="$etichetta" />
    @endif

    @isset($aiuto)
        <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ $aiuto }}</p>
    @endisset

    <x-admin::form.control-group.error :control-name="$nome" />
</x-admin::form.control-group>
