# Venvia Pezzi per Bagisto 2.5: prova tecnica, non da usare in negozio

- `Pezzi.php`: assegna il pezzo dentro la transazione dell'ordine; se il pezzo manca, l'ordine non nasce.
- `PonteOnline.php`: scambia gli eventi con il modulo PrestaShop `venviamagazzino` 0.1.0, senza modificarlo.
- Mancano interfaccia, impostazioni, controllo dell'indirizzo https e della data della risposta, gestione di più di 100 eventi per volta.
