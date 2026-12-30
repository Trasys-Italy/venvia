<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Regole sui pezzi. Ogni cambiamento diventa un evento: i due server si scambiano gli eventi,
 * mai le quantità, così una connessione interrotta non fa perdere né contare due volte nulla.
 */
class VenviaMagazzinoServizio
{
    public static function online(): bool
    {
        return Configuration::getGlobalValue('VENVIA_RUOLO') === 'online';
    }

    private static function sql(string $query): int
    {
        $db = Db::getInstance();
        if (!$db->execute($query)) {
            throw new PrestaShopException('Venvia: ' . $db->getMsgError());
        }

        return (int) $db->Affected_Rows();
    }

    /** Esegue tutto o niente. Le chiamate annidate restano nella transazione esterna. */
    public static function transazione(callable $lavoro)
    {
        static $aperta = false;
        if ($aperta) {
            return $lavoro();
        }
        $aperta = true;
        self::sql('START TRANSACTION');
        try {
            $esito = $lavoro();
            self::sql('COMMIT');

            return $esito;
        } catch (Throwable $e) {
            Db::getInstance()->execute('ROLLBACK');
            throw $e;
        } finally {
            $aperta = false;
        }
    }

    public static function registraEvento(string $tipo, string $pezzoUid, array $dati, ?string $uid = null): bool
    {
        return 1 === self::sql('INSERT IGNORE INTO `' . _DB_PREFIX_ . 'venvia_evento`
            (`uid`, `nostro`, `tipo`, `pezzo_uid`, `dati`, `date_add`) VALUES ("'
            . pSQL($uid ?? bin2hex(random_bytes(16))) . '", ' . ($uid === null ? 1 : 0) . ', "' . pSQL($tipo) . '", "'
            . pSQL($pezzoUid) . '", "' . Db::getInstance()->escape(json_encode($dati, JSON_THROW_ON_ERROR), true) . '", NOW())');
    }

    /* ---------- Schede e giacenza ---------- */

    /** Il server del negozio comunica al sito la scheda e il pezzo. Costo e seriale restano in negozio. */
    public static function pubblica(VenviaPezzo $pezzo): void
    {
        self::transazione(function () use ($pezzo) {
            $prodotto = new Product($pezzo->id_product, false, (int) Configuration::get('PS_LANG_DEFAULT'));
            self::registraEvento('pezzo', $pezzo->uid, [
                'codice' => $pezzo->codice,
                'grado' => $pezzo->grado,
                'canale' => $pezzo->canale,
                'stato' => $pezzo->stato,
                'scheda' => [
                    'riferimento' => $prodotto->reference,
                    'nome' => $prodotto->name,
                    'descrizione' => $prodotto->description,
                    'prezzo' => (float) $prodotto->price,
                    'condizione' => $prodotto->condition,
                    'attiva' => (bool) $prodotto->active,
                ],
            ]);
        });
        self::ricalcola($pezzo->id_product);
    }

    public static function trovaOCreaProdotto(array $scheda): int
    {
        $id = (int) Db::getInstance()->getValue('SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product` WHERE `reference` = "' . pSQL($scheda['riferimento']) . '" ORDER BY `id_product`', false);
        $prodotto = new Product($id ?: null);
        foreach (Language::getIDs(false) as $lingua) {
            $prodotto->name[$lingua] = $scheda['nome'];
            $prodotto->description[$lingua] = $scheda['descrizione'];
            if (!$id) {
                $prodotto->link_rewrite[$lingua] = Tools::str2url($scheda['nome']) ?: 'pezzo';
            }
        }
        $prodotto->reference = $scheda['riferimento'];
        $prodotto->price = (float) $scheda['prezzo'];
        $prodotto->condition = $scheda['condizione'];
        $prodotto->show_condition = true;
        $prodotto->active = (bool) $scheda['attiva'];
        if (!$id) {
            $prodotto->id_category_default = (int) Configuration::get('PS_HOME_CATEGORY');
            $prodotto->id_tax_rules_group = 0;
        }
        if (!$prodotto->save()) {
            throw new PrestaShopException('Venvia: scheda prodotto non salvata');
        }
        if (!$id) {
            $prodotto->addToCategories([$prodotto->id_category_default]);
            // Un pezzo unico non si vende mai "su ordinazione".
            StockAvailable::setProductOutOfStock((int) $prodotto->id, 0);
        }

        return (int) $prodotto->id;
    }

    /** La giacenza PrestaShop è sempre il numero di pezzi vendibili su questo canale. */
    public static function ricalcola(int $idProdotto): void
    {
        if (self::online()) {
            $canali = Configuration::getGlobalValue('VENVIA_SOSPESO') ? '"online"' : '"entrambi", "online"';
        } else {
            $canali = '"entrambi", "negozio"';
        }
        $quantita = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'venvia_pezzo`
            WHERE `id_product` = ' . $idProdotto . ' AND `stato` = "disponibile" AND `canale` IN (' . $canali . ')', false);
        StockAvailable::setQuantity($idProdotto, 0, $quantita, null, false);
    }

    public static function ricalcolaTutto(): void
    {
        foreach (Db::getInstance()->executeS('SELECT DISTINCT `id_product` FROM `' . _DB_PREFIX_ . 'venvia_pezzo`', true, false) as $riga) {
            self::ricalcola((int) $riga['id_product']);
        }
    }

    public static function aggiornaSospensione(): void
    {
        if (!self::online()) {
            return;
        }
        $limite = time() - 60 * max(1, (int) Configuration::getGlobalValue('VENVIA_MINUTI_STOP'));
        $sospeso = (int) ((int) Configuration::getGlobalValue('VENVIA_ULTIMO_CONTATTO') < $limite);
        if ($sospeso !== (int) Configuration::getGlobalValue('VENVIA_SOSPESO')) {
            Configuration::updateGlobalValue('VENVIA_SOSPESO', $sospeso);
            self::ricalcolaTutto();
        }
    }

    /* ---------- Vendite ---------- */

    /** Prende il pezzo solo se è ancora disponibile: di due vendite contemporanee ne passa una. */
    private static function prendi(string $pezzoUid, string $venditaUid, string $riferimento): bool
    {
        return 1 === self::sql('UPDATE `' . _DB_PREFIX_ . 'venvia_pezzo`
            SET `stato` = "venduto", `vendita_uid` = "' . pSQL($venditaUid) . '", `vendita_rif` = "' . pSQL($riferimento) . '", `date_upd` = NOW()
            WHERE `uid` = "' . pSQL($pezzoUid) . '" AND `stato` = "disponibile"');
    }

    private static function libera(string $pezzoUid, string $venditaUid): bool
    {
        return 1 === self::sql('UPDATE `' . _DB_PREFIX_ . 'venvia_pezzo`
            SET `stato` = "disponibile", `vendita_uid` = "", `vendita_rif` = "", `date_upd` = NOW()
            WHERE `uid` = "' . pSQL($pezzoUid) . '" AND `stato` = "venduto" AND `vendita_uid` = "' . pSQL($venditaUid) . '" AND `conflitto_uid` = ""');
    }

    private static function chiudiConflitto(string $pezzoUid, string $venditaUid): bool
    {
        return 1 === self::sql('UPDATE `' . _DB_PREFIX_ . 'venvia_pezzo`
            SET `conflitto_uid` = "", `conflitto_rif` = "", `date_upd` = NOW()
            WHERE `uid` = "' . pSQL($pezzoUid) . '" AND `conflitto_uid` = "' . pSQL($venditaUid) . '"');
    }

    public static function vendiInNegozio(VenviaPezzo $pezzo): bool
    {
        if (self::online() || $pezzo->canale === 'online') {
            return false;
        }
        $fatto = self::transazione(function () use ($pezzo) {
            $vendita = 'negozio-' . bin2hex(random_bytes(12));
            if (!self::prendi($pezzo->uid, $vendita, 'Banco')) {
                return false;
            }
            self::registraEvento('venduto', $pezzo->uid, ['vendita' => $vendita, 'riferimento' => 'Banco']);

            return true;
        });
        self::ricalcola((int) $pezzo->id_product);

        return $fatto;
    }

    /** Annulla una vendita al banco: il pezzo torna disponibile. */
    public static function annullaVenditaNegozio(VenviaPezzo $pezzo): bool
    {
        if (self::online() || strpos($pezzo->vendita_uid, 'negozio-') !== 0) {
            return false;
        }
        $fatto = self::transazione(function () use ($pezzo) {
            if (!self::libera($pezzo->uid, $pezzo->vendita_uid)) {
                return false;
            }
            self::registraEvento('annullato', $pezzo->uid, ['vendita' => $pezzo->vendita_uid]);

            return true;
        });
        self::ricalcola((int) $pezzo->id_product);

        return $fatto;
    }

    private static function venditaOrdine(Order $ordine): string
    {
        return (self::online() ? 'online' : 'negozio') . '-ordine-' . (int) $ordine->id;
    }

    /** Si può richiamare più volte: assegna solo i pezzi che mancano ancora all'ordine. */
    public static function assegnaPezziOrdine(Order $ordine): void
    {
        $vendita = self::venditaOrdine($ordine);
        $canali = self::online() ? '"entrambi", "online"' : '"entrambi", "negozio"';
        $db = Db::getInstance();
        $tabella = '`' . _DB_PREFIX_ . 'venvia_pezzo`';
        $righe = $db->executeS('SELECT `product_id`, SUM(`product_quantity` - `product_quantity_refunded`) AS quantita
            FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order` = ' . (int) $ordine->id . ' GROUP BY `product_id`', true, false);
        foreach ($righe as $riga) {
            $prodotto = (int) $riga['product_id'];
            if (!$db->getValue('SELECT 1 FROM ' . $tabella . ' WHERE `id_product` = ' . $prodotto, false)) {
                continue; // Prodotto non gestito a pezzi.
            }
            $assegnati = (int) $db->getValue('SELECT COUNT(*) FROM ' . $tabella . ' WHERE `id_product` = ' . $prodotto . '
                AND (`vendita_uid` = "' . pSQL($vendita) . '" OR `conflitto_uid` = "' . pSQL($vendita) . '")', false);
            $mancanti = (int) $riga['quantita'] - $assegnati;
            while ($mancanti > 0) {
                $uid = $db->getValue('SELECT `uid` FROM ' . $tabella . ' WHERE `id_product` = ' . $prodotto . ' AND `stato` = "disponibile"
                    AND `canale` IN (' . $canali . ') ORDER BY `id_venvia_pezzo`', false);
                if (!$uid) {
                    PrestaShopLogger::addLog('Venvia: ordine ' . $ordine->reference . ' senza pezzo disponibile', 3, null, 'Order', (int) $ordine->id, true);
                    break;
                }
                $preso = self::transazione(function () use ($uid, $vendita, $ordine) {
                    if (!self::prendi($uid, $vendita, $ordine->reference)) {
                        return false;
                    }
                    self::registraEvento('venduto', $uid, ['vendita' => $vendita, 'riferimento' => $ordine->reference]);

                    return true;
                });
                $mancanti -= $preso ? 1 : 0;
            }
            self::ricalcola($prodotto);
        }
    }

    public static function liberaPezziOrdine(Order $ordine): void
    {
        $vendita = self::venditaOrdine($ordine);
        $pezzi = Db::getInstance()->executeS('SELECT `uid`, `id_product` FROM `' . _DB_PREFIX_ . 'venvia_pezzo`
            WHERE `vendita_uid` = "' . pSQL($vendita) . '" OR `conflitto_uid` = "' . pSQL($vendita) . '"', true, false);
        foreach ($pezzi as $pezzo) {
            self::transazione(function () use ($pezzo, $vendita) {
                if (self::chiudiConflitto($pezzo['uid'], $vendita) || self::libera($pezzo['uid'], $vendita)) {
                    self::registraEvento('annullato', $pezzo['uid'], ['vendita' => $vendita]);
                }
            });
        }
        // PrestaShop ha già rimesso in giacenza l'ordine: si riparte dal conteggio dei pezzi.
        foreach ($ordine->getProductsDetail() as $riga) {
            if (Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'venvia_pezzo` WHERE `id_product` = ' . (int) $riga['product_id'], false)) {
                self::ricalcola((int) $riga['product_id']);
            }
        }
    }

    public static function chiudiConflittoOrdine(Order $ordine): void
    {
        $vendita = self::venditaOrdine($ordine);
        foreach (Db::getInstance()->executeS('SELECT `uid` FROM `' . _DB_PREFIX_ . 'venvia_pezzo` WHERE `conflitto_uid` = "' . pSQL($vendita) . '"', true, false) as $pezzo) {
            self::transazione(function () use ($pezzo, $vendita) {
                if (self::chiudiConflitto($pezzo['uid'], $vendita)) {
                    self::registraEvento('annullato', $pezzo['uid'], ['vendita' => $vendita]);
                }
            });
        }
    }

    /* ---------- Eventi ricevuti dall'altro server ---------- */

    public static function applica(array $evento): void
    {
        $prodotto = self::transazione(function () use ($evento) {
            $uid = $evento['pezzo'];
            $dati = $evento['dati'];
            if (!self::registraEvento($evento['tipo'], $uid, $dati, $evento['uid'])) {
                return 0; // Già ricevuto.
            }
            if ($evento['tipo'] === 'pezzo') {
                return self::applicaPezzo($uid, $dati);
            }
            $pezzo = VenviaPezzo::daUid($uid);
            if (!$pezzo) {
                throw new PrestaShopException('Venvia: pezzo sconosciuto ' . $uid);
            }
            if ($evento['tipo'] === 'venduto') {
                self::applicaVendita($pezzo, $dati['vendita'], $dati['riferimento']);
            } elseif ($evento['tipo'] === 'annullato') {
                self::chiudiConflitto($uid, $dati['vendita']) || self::libera($uid, $dati['vendita']);
            } else {
                throw new PrestaShopException('Venvia: evento sconosciuto');
            }

            return (int) $pezzo->id_product;
        });
        if ($prodotto) {
            self::ricalcola($prodotto);
        }
    }

    private static function applicaPezzo(string $uid, array $dati): int
    {
        if (!self::online()) {
            throw new PrestaShopException('Venvia: le schede si modificano solo in negozio');
        }
        $pezzo = VenviaPezzo::daUid($uid) ?? new VenviaPezzo();
        $pezzo->uid = $uid;
        $pezzo->codice = $dati['codice'];
        $pezzo->grado = $dati['grado'];
        $pezzo->canale = $dati['canale'];
        $pezzo->id_product = self::trovaOCreaProdotto($dati['scheda']);
        // Una modifica alla scheda non rimette mai in vendita un pezzo già venduto.
        if ($pezzo->stato !== 'venduto' && $dati['stato'] !== 'venduto') {
            $pezzo->stato = $dati['stato'];
        }
        if (!$pezzo->save()) {
            throw new PrestaShopException('Venvia: pezzo non salvato');
        }

        return (int) $pezzo->id_product;
    }

    /**
     * Se il pezzo risulta già venduto dall'altra parte, vale la vendita al banco (la merce è uscita)
     * e l'ordine online viene segnalato come da rimborsare.
     */
    private static function applicaVendita(VenviaPezzo $pezzo, string $vendita, string $riferimento): void
    {
        if ($pezzo->vendita_uid === $vendita || self::prendi($pezzo->uid, $vendita, $riferimento)) {
            return;
        }
        if ($pezzo->stato !== 'venduto') {
            // Pezzo ritirato o in lavorazione qui, ma venduto di là: vale la vendita.
            $pezzo->stato = 'venduto';
            $pezzo->vendita_uid = $vendita;
            $pezzo->vendita_rif = $riferimento;
        } elseif (strpos($vendita, 'negozio-') === 0) {
            $pezzo->conflitto_uid = $pezzo->vendita_uid;
            $pezzo->conflitto_rif = $pezzo->vendita_rif;
            $pezzo->vendita_uid = $vendita;
            $pezzo->vendita_rif = $riferimento;
        } else {
            $pezzo->conflitto_uid = $vendita;
            $pezzo->conflitto_rif = $riferimento;
        }
        if (!$pezzo->save()) {
            throw new PrestaShopException('Venvia: vendita non salvata');
        }
    }
}
