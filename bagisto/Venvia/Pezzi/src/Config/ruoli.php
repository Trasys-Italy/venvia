<?php

/**
 * Ruoli creati da "php artisan venvia:ruoli". L'asterisco vale per tutte le voci che iniziano così.
 * Le voci superiori, necessarie per i menu, vengono aggiunte da sole.
 * "codice": verifica in due passaggi obbligatoria. "utenti": può gestire account e ruoli. "unico": un solo account.
 */
return [
    'tecnico' => [
        'nome' => 'Amministratore Tecnico', 'descrizione' => 'Impostazioni tecniche, account tecnici e collegamento con il sito.',
        'codice' => true, 'utenti' => true, 'unico' => true,
        'permessi' => ['settings.users*', 'settings.roles*', 'settings.locales*', 'settings.channels*', 'settings.data_transfer*', 'configuration', 'venvia.collegamento', 'venvia.registro'],
    ],
    'operativo' => [
        'nome' => 'Amministratore Operativo', 'descrizione' => 'Gestione aziendale, utenti operativi, ruoli e regole commerciali.',
        'codice' => true, 'utenti' => true,
        'permessi' => ['*'],
        'esclusi' => ['settings.locales*', 'settings.channels*', 'settings.data_transfer*', 'venvia.collegamento'],
    ],
    'direttore' => [
        'nome' => 'Direttore Commerciale / Supervisor', 'descrizione' => 'Strategia commerciale, listini, marginalità e approvazioni.',
        'permessi' => ['dashboard', 'sales*', 'catalog*', 'customers.customers', 'customers.groups*', 'customers.reviews*', 'marketing*', 'reporting*', 'venvia.pezzi*'],
        'esclusi' => ['customers.customers.*'],
    ],
    'area' => [
        'nome' => 'Area Manager', 'descrizione' => 'Coordinamento dei negozi, risultati e rettifiche inventariali.',
        'permessi' => ['dashboard', 'sales.orders*', 'sales.invoices*', 'sales.shipments*', 'sales.refunds*', 'sales.rma.requests*', 'catalog.products', 'catalog.products.edit', 'customers.customers', 'reporting*', 'venvia.pezzi', 'venvia.pezzi.modifica', 'venvia.pezzi.vendi', 'venvia.pezzi.sincronizza', 'venvia.pezzi.rettifica'],
    ],
    'negozio' => [
        'nome' => 'Store Manager', 'descrizione' => 'Gestione del punto vendita e operatività quotidiana.',
        'permessi' => ['dashboard', 'sales.orders*', 'sales.invoices*', 'sales.shipments*', 'sales.refunds*', 'sales.rma.requests*', 'customers.customers', 'customers.customers.create', 'customers.customers.edit', 'customers.addresses*', 'reporting.sales', 'reporting.products', 'venvia.pezzi', 'venvia.pezzi.modifica', 'venvia.pezzi.vendi', 'venvia.pezzi.sincronizza'],
    ],
    'reparto' => [
        'nome' => 'Responsabile Reparto', 'descrizione' => 'Prodotti, esposizione e disponibilità del reparto.',
        'permessi' => ['catalog.products', 'catalog.products.edit', 'catalog.categories', 'venvia.pezzi', 'venvia.pezzi.modifica'],
    ],
    'commerciale' => [
        'nome' => 'Commerciale', 'descrizione' => 'Clienti, preventivi, trattative, ordini e vendite.',
        'permessi' => ['sales.orders', 'sales.orders.create', 'sales.orders.view', 'sales.invoices', 'sales.invoices.view', 'customers.customers', 'customers.customers.create', 'customers.customers.edit', 'customers.addresses*', 'customers.note', 'venvia.pezzi'],
    ],
    'cassiere' => [
        'nome' => 'Cassiere / Addetto vendita', 'descrizione' => 'Vendite al banco, incassi e documenti autorizzati.',
        'permessi' => ['sales.orders', 'sales.orders.create', 'sales.orders.view', 'sales.invoices', 'sales.invoices.view', 'sales.invoices.create', 'customers.customers', 'customers.customers.create', 'venvia.pezzi', 'venvia.pezzi.vendi'],
    ],
    'buyer' => [
        'nome' => 'Buyer', 'descrizione' => 'Acquisti, fornitori e negoziazione.',
        'permessi' => ['catalog.products', 'reporting.products', 'venvia.pezzi', 'venvia.pezzi.modifica', 'venvia.pezzi.costi', 'venvia.pezzi.oltre_limite'],
    ],
    'valutatore' => [
        'nome' => 'Valutatore Usato', 'descrizione' => 'Valutazione e acquisto al banco dell\'usato, entro il limite di importo.',
        'permessi' => ['venvia.pezzi', 'venvia.pezzi.modifica', 'venvia.pezzi.costi'],
    ],
    'laboratorio' => [
        'nome' => 'Tecnico di Laboratorio', 'descrizione' => 'Controllo, riparazione e ricondizionamento dei pezzi.',
        'permessi' => ['venvia.pezzi', 'venvia.pezzi.modifica', 'venvia.pezzi.spese'],
    ],
    'logistica' => [
        'nome' => 'Responsabile Logistica', 'descrizione' => 'Magazzini, trasferimenti e distribuzione.',
        'permessi' => ['sales.orders', 'sales.orders.view', 'sales.shipments*', 'settings.inventory_sources*', 'venvia.pezzi', 'venvia.pezzi.modifica', 'venvia.pezzi.sincronizza'],
    ],
    'magazziniere' => [
        'nome' => 'Magazziniere', 'descrizione' => 'Ricezione merci, carichi, scarichi, movimenti e inventari.',
        'permessi' => ['sales.orders', 'sales.orders.view', 'sales.shipments*', 'venvia.pezzi', 'venvia.pezzi.modifica'],
    ],
    'contabilita' => [
        'nome' => 'Contabilità', 'descrizione' => 'Fatturazione, registrazioni, scadenze e attività amministrative.',
        'permessi' => ['sales.orders', 'sales.orders.view', 'sales.invoices*', 'sales.refunds', 'sales.refunds.view', 'sales.transactions*', 'customers.customers', 'reporting.sales', 'venvia.pezzi', 'venvia.pezzi.costi'],
    ],
];
