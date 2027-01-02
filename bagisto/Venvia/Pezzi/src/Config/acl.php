<?php

// Le voci senza pagina propria hanno un nome di percorso inesistente: valgono solo come permesso.
return [
    ['key' => 'venvia', 'name' => 'Venvia', 'route' => 'admin.venvia.pezzi.index', 'sort' => 3],
    ['key' => 'venvia.pezzi', 'name' => 'Vedere i pezzi', 'route' => ['admin.venvia.pezzi.index', 'admin.venvia.pezzi.edit'], 'sort' => 1],
    ['key' => 'venvia.pezzi.modifica', 'name' => 'Creare e modificare i pezzi', 'route' => ['admin.venvia.pezzi.create', 'admin.venvia.pezzi.store', 'admin.venvia.pezzi.update'], 'sort' => 1],
    ['key' => 'venvia.pezzi.vendi', 'name' => 'Vendere al banco', 'route' => ['admin.venvia.pezzi.vendi', 'admin.venvia.pezzi.annulla'], 'sort' => 2],
    ['key' => 'venvia.pezzi.sincronizza', 'name' => 'Sincronizzare con il sito', 'route' => 'admin.venvia.pezzi.sincronizza', 'sort' => 3],
    ['key' => 'venvia.pezzi.costi', 'name' => 'Vedere e scrivere costi e spese', 'route' => 'venvia.permesso.costi', 'sort' => 4],
    ['key' => 'venvia.pezzi.spese', 'name' => 'Vedere e scrivere solo le spese di riparazione', 'route' => 'venvia.permesso.spese', 'sort' => 5],
    ['key' => 'venvia.pezzi.oltre_limite', 'name' => 'Acquistare oltre il limite di importo', 'route' => 'venvia.permesso.oltre_limite', 'sort' => 6],
    ['key' => 'venvia.pezzi.rettifica', 'name' => 'Ritirare un pezzo dal magazzino o rimetterlo', 'route' => 'venvia.permesso.rettifica', 'sort' => 7],
    ['key' => 'venvia.registro', 'name' => 'Vedere il registro di accessi e operazioni', 'route' => 'admin.venvia.registro.index', 'sort' => 2],
    ['key' => 'venvia.regole', 'name' => 'Impostare le regole di acquisto', 'route' => ['admin.venvia.regole.edit', 'admin.venvia.regole.update'], 'sort' => 3],
    ['key' => 'venvia.collegamento', 'name' => 'Impostare il collegamento con il sito', 'route' => 'venvia.permesso.collegamento', 'sort' => 4],
];
