<?php

return [
    ['key' => 'venvia', 'name' => 'Venvia', 'route' => 'admin.venvia.pezzi.index', 'sort' => 3],
    ['key' => 'venvia.pezzi', 'name' => 'Vedere i pezzi', 'route' => 'admin.venvia.pezzi.index', 'sort' => 1],
    ['key' => 'venvia.pezzi.modifica', 'name' => 'Creare e modificare i pezzi', 'route' => ['admin.venvia.pezzi.create', 'admin.venvia.pezzi.store', 'admin.venvia.pezzi.edit', 'admin.venvia.pezzi.update'], 'sort' => 1],
    ['key' => 'venvia.pezzi.vendi', 'name' => 'Vendere al banco', 'route' => ['admin.venvia.pezzi.vendi', 'admin.venvia.pezzi.annulla'], 'sort' => 2],
    ['key' => 'venvia.pezzi.sincronizza', 'name' => 'Sincronizzare con il sito', 'route' => 'admin.venvia.pezzi.sincronizza', 'sort' => 3],
];
