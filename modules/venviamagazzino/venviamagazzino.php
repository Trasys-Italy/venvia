<?php
/**
 * Venvia Magazzino: pezzi usati e ricondizionati, sincronizzati tra negozio e sito online.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/VenviaPezzo.php';
require_once __DIR__ . '/classes/VenviaMagazzinoServizio.php';
require_once __DIR__ . '/classes/VenviaSync.php';

class VenviaMagazzino extends Module
{
    public function __construct()
    {
        $this->name = 'venviamagazzino';
        $this->tab = 'administration';
        $this->version = '0.1.0';
        $this->author = 'Venvia';
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => '9.99.99'];
        parent::__construct();
        $this->displayName = 'Venvia Magazzino';
        $this->description = 'Pezzi usati e ricondizionati, con giacenza sincronizzata tra negozio e sito online.';
        $this->confirmUninstall = 'I pezzi e lo storico dei movimenti restano nel database. Continuare?';
    }

    public function install()
    {
        return parent::install()
            && $this->installaTabelle()
            && $this->registerHook([
                'actionValidateOrder',
                'actionOrderStatusPostUpdate',
                'actionFrontControllerInitBefore',
            ])
            && $this->installaMenu()
            && $this->installaImpostazioni();
    }

    public function uninstall()
    {
        // Le tabelle non vengono cancellate: contengono lo storico dei pezzi.
        $idTab = (int) Tab::getIdFromClassName('AdminVenviaPezzi');
        if ($idTab) {
            (new Tab($idTab))->delete();
        }

        return parent::uninstall();
    }

    private function installaTabelle()
    {
        $db = Db::getInstance();
        $motore = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

        return $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'venvia_pezzo` (
            `id_venvia_pezzo` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `uid` CHAR(32) NOT NULL,
            `codice` VARCHAR(32) NOT NULL,
            `id_product` INT UNSIGNED NOT NULL,
            `tipo_seriale` VARCHAR(16) NOT NULL DEFAULT "nessuno",
            `seriale` VARCHAR(64) NOT NULL DEFAULT "",
            `grado` VARCHAR(16) NOT NULL DEFAULT "",
            `note` TEXT NULL,
            `costo` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `spese` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `regime_iva` VARCHAR(16) NOT NULL DEFAULT "margine",
            `canale` VARCHAR(16) NOT NULL DEFAULT "entrambi",
            `stato` VARCHAR(16) NOT NULL DEFAULT "lavorazione",
            `vendita_uid` VARCHAR(64) NOT NULL DEFAULT "",
            `vendita_rif` VARCHAR(64) NOT NULL DEFAULT "",
            `conflitto_uid` VARCHAR(64) NOT NULL DEFAULT "",
            `conflitto_rif` VARCHAR(64) NOT NULL DEFAULT "",
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_venvia_pezzo`),
            UNIQUE KEY `uid` (`uid`),
            UNIQUE KEY `codice` (`codice`),
            KEY `prodotto_stato` (`id_product`, `stato`),
            KEY `vendita` (`vendita_uid`)
        ) ' . $motore)
        && $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'venvia_evento` (
            `id_venvia_evento` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `uid` CHAR(32) NOT NULL,
            `nostro` TINYINT(1) NOT NULL,
            `inviato` TINYINT(1) NOT NULL DEFAULT 0,
            `tipo` VARCHAR(16) NOT NULL,
            `pezzo_uid` CHAR(32) NOT NULL,
            `dati` MEDIUMTEXT NOT NULL,
            `date_add` DATETIME NOT NULL,
            PRIMARY KEY (`id_venvia_evento`),
            UNIQUE KEY `uid` (`uid`),
            KEY `da_inviare` (`nostro`, `inviato`),
            KEY `pezzo` (`pezzo_uid`)
        ) ' . $motore);
    }

    private function installaMenu()
    {
        if (Tab::getIdFromClassName('AdminVenviaPezzi')) {
            return true;
        }
        $tab = new Tab();
        $tab->class_name = 'AdminVenviaPezzi';
        $tab->module = $this->name;
        $tab->id_parent = (int) Tab::getIdFromClassName('AdminCatalog');
        $tab->active = true;
        foreach (Language::getLanguages(false) as $lingua) {
            $tab->name[$lingua['id_lang']] = 'Venvia Pezzi';
        }

        return $tab->add();
    }

    private function installaImpostazioni()
    {
        $iniziali = [
            'VENVIA_RUOLO' => 'negozio',
            'VENVIA_URL_ONLINE' => '',
            'VENVIA_CHIAVE' => bin2hex(random_bytes(32)),
            'VENVIA_CRON' => bin2hex(random_bytes(16)),
            'VENVIA_MINUTI_STOP' => 10,
            'VENVIA_ULTIMO_CONTATTO' => 0,
            'VENVIA_CURSORE' => 0,
            'VENVIA_SOSPESO' => 0,
        ];
        foreach ($iniziali as $nome => $valore) {
            if (Configuration::getGlobalValue($nome) === false) {
                Configuration::updateGlobalValue($nome, $valore);
            }
        }

        return true;
    }

    /* ---------- Agganci ---------- */

    public function hookActionValidateOrder($params)
    {
        VenviaMagazzinoServizio::assegnaPezziOrdine($params['order']);
    }

    public function hookActionOrderStatusPostUpdate($params)
    {
        $ordine = new Order((int) $params['id_order']);
        $stato = (int) $params['newOrderStatus']->id;
        $annullati = [(int) Configuration::get('PS_OS_CANCELED'), (int) Configuration::get('PS_OS_ERROR')];
        if (in_array($stato, $annullati, true)) {
            VenviaMagazzinoServizio::liberaPezziOrdine($ordine);
        } elseif ($stato === (int) Configuration::get('PS_OS_REFUND')) {
            // Rimborsato non vuol dire rientrato: il pezzo torna in vendita solo a mano.
            VenviaMagazzinoServizio::chiudiConflittoOrdine($ordine);
        } else {
            VenviaMagazzinoServizio::assegnaPezziOrdine($ordine);
        }
    }

    /** Sul sito online: se il negozio non si fa sentire, ferma i pezzi in vendita su entrambi i canali. */
    public function hookActionFrontControllerInitBefore($params)
    {
        VenviaMagazzinoServizio::aggiornaSospensione();
    }

    /* ---------- Impostazioni ---------- */

    public function getContent()
    {
        $messaggio = '';
        if (Tools::isSubmit('submitVenvia')) {
            $url = rtrim(trim((string) Tools::getValue('VENVIA_URL_ONLINE')), '/');
            $chiave = trim((string) Tools::getValue('VENVIA_CHIAVE'));
            $ruolo = Tools::getValue('VENVIA_RUOLO') === 'online' ? 'online' : 'negozio';
            if ($url !== '' && !VenviaSync::urlAmmesso($url)) {
                $messaggio = $this->displayError('L\'indirizzo del sito online deve iniziare con https://');
            } elseif (strlen($chiave) < 32) {
                $messaggio = $this->displayError('La chiave deve avere almeno 32 caratteri.');
            } else {
                Configuration::updateGlobalValue('VENVIA_RUOLO', $ruolo);
                Configuration::updateGlobalValue('VENVIA_URL_ONLINE', $url);
                Configuration::updateGlobalValue('VENVIA_CHIAVE', $chiave);
                Configuration::updateGlobalValue('VENVIA_MINUTI_STOP', max(1, (int) Tools::getValue('VENVIA_MINUTI_STOP')));
                VenviaMagazzinoServizio::ricalcolaTutto();
                $messaggio = $this->displayConfirmation('Impostazioni salvate.');
            }
        }

        $modulo = new HelperForm();
        $modulo->module = $this;
        $modulo->submit_action = 'submitVenvia';
        $modulo->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $modulo->token = Tools::getAdminTokenLite('AdminModules');
        $modulo->default_form_language = (int) $this->context->language->id;
        foreach (['VENVIA_RUOLO', 'VENVIA_URL_ONLINE', 'VENVIA_CHIAVE', 'VENVIA_MINUTI_STOP'] as $nome) {
            $modulo->fields_value[$nome] = Tools::getValue($nome, Configuration::getGlobalValue($nome));
        }
        $cron = $this->context->link->getModuleLink($this->name, 'cron', ['token' => Configuration::getGlobalValue('VENVIA_CRON')]);

        return $messaggio . $modulo->generateForm([['form' => [
            'legend' => ['title' => 'Venvia Magazzino'],
            'input' => [
                ['type' => 'select', 'name' => 'VENVIA_RUOLO', 'label' => 'Questo PrestaShop è', 'options' => [
                    'id' => 'id', 'name' => 'nome',
                    'query' => [['id' => 'negozio', 'nome' => 'Il server del negozio'], ['id' => 'online', 'nome' => 'Il sito online']],
                ]],
                ['type' => 'text', 'name' => 'VENVIA_URL_ONLINE', 'label' => 'Indirizzo del sito online', 'desc' => 'Solo sul server del negozio.'],
                ['type' => 'text', 'name' => 'VENVIA_CHIAVE', 'label' => 'Chiave condivisa', 'desc' => 'Deve essere identica sui due server.'],
                ['type' => 'text', 'name' => 'VENVIA_MINUTI_STOP', 'label' => 'Minuti senza contatto', 'desc' => 'Dopo questi minuti il sito online smette di vendere i pezzi che sono anche in negozio.'],
            ],
            'submit' => ['title' => 'Salva'],
        ]]]) . '<div class="panel"><p>Sul server del negozio, richiamare questo indirizzo ogni minuto:</p><code>'
            . htmlspecialchars($cron, ENT_QUOTES) . '</code></div>';
    }
}
