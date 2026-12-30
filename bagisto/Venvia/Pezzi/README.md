# Venvia Pezzi 0.2.0

Pacchetto per Bagisto 2.5: Bagisto è il gestionale del negozio e scambia pezzi e vendite con un sito PrestaShop 9 che ha il modulo [Venvia Magazzino](../../../modules/venviamagazzino/README.md).

## Come funziona

- Ogni oggetto è un **pezzo** con condizione, grado, costo e, se esiste, seriale o IMEI. La giacenza di Bagisto è il numero di pezzi vendibili in negozio e non va modificata a mano.
- Un ordine Bagisto prende il pezzo nella stessa operazione: se il pezzo manca, l'ordine non nasce.
- La sincronizzazione parte ogni minuto dal pianificatore di Laravel. Chiama sempre il negozio, quindi non servono porte aperte.
- Costo, seriale e note interne non vengono inviati al sito.

## Sito di prova e sito vero

In **Configura > Venvia > Sito PrestaShop** si scelgono tipo di sito, indirizzo e chiave.

- **Sito di prova** (scelta iniziale): il sito riceve i pezzi veri, ma i suoi ordini non toccano il magazzino. Il pezzo ordinato torna disponibile sul sito alla sincronizzazione seguente.
- **Sito vero:** gli ordini web bloccano il pezzo in negozio. Se lo stesso pezzo è già stato venduto al banco, l'ordine web viene segnalato da rimborsare.

Quando cambia l'indirizzo, il nuovo sito riceve tutti i pezzi non venduti. Usare un PrestaShop senza ordini di prova e l'indirizzo esatto del negozio, in `https://`.

## Installazione

Copiare questa cartella in `packages/Venvia/Pezzi` dentro Bagisto, poi dalla cartella di Bagisto, con l'utente del server web:

```sh
php packages/Venvia/Pezzi/installa.php
composer dump-autoload --no-interaction
php artisan migrate --force --no-interaction
php artisan optimize:clear
php artisan queue:restart
```

Infine ricaricare il server web come amministratore (`apachectl graceful`): senza questo passo le pagine nuove rispondono 404, perché PHP tiene in memoria i file vecchi.

## Rimozione

```sh
php packages/Venvia/Pezzi/installa.php --togli
composer dump-autoload --no-interaction
php artisan optimize:clear
php artisan queue:restart
```

Ricaricare il server web. Le tabelle `venvia_*` restano, con lo storico dei pezzi.

## Limiti di questa versione

- "Venduto al banco" aggiorna solo la giacenza: non emette scontrino né registra l'incasso.
- Foto, categorie e aliquote IVA non passano al sito.
- Non gestisce i dati di chi vende l'oggetto né il registro dell'usato.
- Un pezzo reso dopo un rimborso non torna in vendita da solo.
