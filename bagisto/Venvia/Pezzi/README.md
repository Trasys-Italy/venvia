# Venvia Pezzi 0.3.0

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

## Ruoli e accessi

`php artisan venvia:ruoli` crea i 14 ruoli Venvia (elenco e permessi in `src/Config/ruoli.php`). Si può ripetere: i ruoli già presenti non cambiano, salvo con `--ripristina`. I permessi si modificano poi da **Impostazioni > Ruoli**.

| Codice | Ruolo | Costi |
|---|---|---|
| `tecnico` | Amministratore Tecnico, un solo account | no |
| `operativo` | Amministratore Operativo | sì |
| `direttore` | Direttore Commerciale / Supervisor | sì |
| `area` | Area Manager | no |
| `negozio` | Store Manager | no |
| `reparto` | Responsabile Reparto | no |
| `commerciale` | Commerciale | no |
| `cassiere` | Cassiere / Addetto vendita | no |
| `buyer` | Buyer | sì |
| `valutatore` | Valutatore Usato | sì, entro il limite di acquisto |
| `laboratorio` | Tecnico di Laboratorio | solo spese di riparazione |
| `logistica` | Responsabile Logistica | no |
| `magazziniere` | Magazziniere | no |
| `contabilita` | Contabilità | sì, in sola lettura |

- **Assegnare un ruolo:** dalla pagina Utenti, oppure `php artisan venvia:ruoli nome@esempio.it operativo`.
- **Codice di verifica (TOTP):** obbligatorio per i due amministratori e per ogni ruolo con tutti i permessi, compreso l'account iniziale di Bagisto. Al primo accesso si apre la pagina dove attivarlo. Chi perde telefono e codici di riserva: `php artisan venvia:azzera-codice nome@esempio.it`.
- **Utenti e ruoli:** li gestiscono solo i due amministratori, ciascuno per i ruoli di cui possiede i permessi.
- **Limite di acquisto:** in **Venvia > Regole di acquisto**. Finché è vuoto, il Valutatore non può registrare costi.
- **Registro:** in **Venvia > Registro**, accessi e operazioni di amministrazione. Gli importi di costo non vi compaiono. Le righe non vengono cancellate da sole.

## Installazione

Copiare questa cartella in `packages/Venvia/Pezzi` dentro Bagisto, poi dalla cartella di Bagisto, con l'utente del server web:

```sh
php packages/Venvia/Pezzi/installa.php
composer dump-autoload --no-interaction
php artisan migrate --force --no-interaction
php artisan venvia:ruoli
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

Ricaricare il server web. Le tabelle `venvia_*` restano, con storico dei pezzi e registro. Restano anche i ruoli creati, senza più obbligo del codice.

## Limiti di questa versione

- "Venduto al banco" aggiorna solo la giacenza: non emette scontrino né registra l'incasso.
- Foto, categorie e aliquote IVA non passano al sito.
- Non gestisce i dati di chi vende l'oggetto né il registro dell'usato.
- Un pezzo reso dopo un rimborso non torna in vendita da solo.
- I permessi non sono ancora limitati per negozio, area, reparto o magazzino, e mancano soglie di sconto, approvazioni e budget del Buyer.
- L'accesso è con email, non con nome utente.
- Chi può modificare un pezzo ne può cambiare anche il prezzo di vendita.
- Il campo "Costo" della normale pagina prodotto di Bagisto non è usato né protetto da questo pacchetto: il costo va scritto sul pezzo.
