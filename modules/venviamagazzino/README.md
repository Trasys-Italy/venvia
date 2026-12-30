# Venvia Magazzino 0.1.0

Modulo PrestaShop 9 per pezzi usati e ricondizionati, venduti in un negozio e su un sito online tenuti su due PrestaShop separati.

## Come funziona

- Ogni oggetto fisico è un **pezzo**, con costo, grado e, se esiste, seriale o IMEI. Un pezzo unico ha la sua scheda prodotto; pezzi equivalenti possono condividerne una.
- La giacenza di PrestaShop è sempre il numero di pezzi vendibili su quel canale. Non va modificata a mano.
- Il negozio comanda su pezzi, prezzi e schede. Il sito online comanda sui propri ordini.
- I due server si scambiano eventi (`pezzo`, `venduto`, `annullato`), mai quantità. Ogni evento ha un codice univoco e viene applicato una sola volta.
- Chiama sempre il negozio: non servono porte aperte verso internet.
- Costo, seriale e note interne non vengono inviati al sito online.

## Se la connessione cade

1. Il negozio continua a vendere. Gli eventi restano in coda.
2. Dopo i minuti impostati (10 di partenza) il sito online smette di vendere i pezzi che sono anche in negozio. Quelli "solo online" restano in vendita.
3. Se nel frattempo lo stesso pezzo è stato venduto due volte, vale la vendita al banco e l'ordine online compare in "Ordine da rimborsare". Il rimborso si fa a mano.

## Installazione

1. Installare lo stesso zip sui due PrestaShop.
2. Nelle impostazioni scegliere il ruolo e usare la stessa chiave sui due server.
3. Sul server del negozio indicare l'indirizzo `https://` del sito e richiamare ogni minuto l'indirizzo cron mostrato nelle impostazioni.

## Limiti di questa versione

- "Segna venduto al banco" aggiorna solo la giacenza: non emette scontrino né registra l'incasso.
- Immagini, categorie e aliquote IVA non vengono sincronizzate; le schede nascono senza IVA esposta, come nel regime del margine.
- Un pezzo rimborsato non torna in vendita da solo.
- Non gestisce i dati di chi vende l'oggetto né il registro dell'usato.
