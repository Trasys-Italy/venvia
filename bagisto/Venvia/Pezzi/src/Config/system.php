<?php

return [
    [
        'key' => 'venvia',
        'name' => 'Venvia',
        'info' => 'Collegamento tra il negozio e il sito online.',
        'sort' => 20,
    ], [
        'key' => 'venvia.sito',
        'name' => 'Sito PrestaShop',
        'info' => 'Indirizzo e chiave del sito con il modulo Venvia Magazzino.',
        'icon' => 'settings/settings.svg',
        'sort' => 1,
    ], [
        'key' => 'venvia.sito.collegamento',
        'name' => 'Collegamento',
        'info' => 'La chiave si copia dalle impostazioni del modulo Venvia Magazzino su PrestaShop.',
        'sort' => 1,
        'fields' => [
            [
                'name' => 'modalita',
                'title' => 'Tipo di sito',
                'info' => 'Con un sito di prova gli ordini web non toccano il magazzino vero.',
                'type' => 'select',
                'default' => 'prova',
                'options' => [
                    ['title' => 'Sito di prova', 'value' => 'prova'],
                    ['title' => 'Sito vero', 'value' => 'reale'],
                ],
            ],
            ['name' => 'url', 'title' => 'Indirizzo del sito (https://)', 'type' => 'text', 'validation' => 'url'],
            ['name' => 'chiave', 'title' => 'Chiave condivisa', 'type' => 'password'],
        ],
    ],
];
