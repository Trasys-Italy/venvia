<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminVenviaPezziController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'venvia_pezzo';
        $this->className = 'VenviaPezzo';
        $this->identifier = 'id_venvia_pezzo';
        $this->_defaultOrderBy = 'id_venvia_pezzo';
        $this->_defaultOrderWay = 'DESC';
        parent::__construct();
        $this->list_no_link = true;

        $prefisso = _DB_PREFIX_;
        $this->_select = 'pl.`name` AS scheda, p.`price` AS prezzo';
        $this->_join = "LEFT JOIN `{$prefisso}product` p ON p.`id_product` = a.`id_product`
            LEFT JOIN `{$prefisso}product_lang` pl ON pl.`id_product` = a.`id_product`
                AND pl.`id_lang` = " . (int) $this->context->language->id . ' AND pl.`id_shop` = ' . (int) $this->context->shop->id;
        $this->fields_list = [
            'codice' => ['title' => 'Codice'],
            'scheda' => ['title' => 'Prodotto', 'filter_key' => 'pl!name'],
            'seriale' => ['title' => 'Seriale o IMEI'],
            'grado' => ['title' => 'Grado'],
            'costo' => ['title' => 'Costo', 'type' => 'price'],
            'spese' => ['title' => 'Spese', 'type' => 'price'],
            'prezzo' => ['title' => 'Prezzo', 'type' => 'price', 'filter_key' => 'p!price'],
            'canale' => ['title' => 'Canale', 'type' => 'select', 'list' => VenviaPezzo::CANALI, 'filter_key' => 'a!canale'],
            'stato' => ['title' => 'Stato', 'type' => 'select', 'list' => VenviaPezzo::STATI, 'filter_key' => 'a!stato'],
            'vendita_rif' => ['title' => 'Venduto con'],
            'conflitto_rif' => ['title' => 'Ordine da rimborsare'],
        ];
        if (!VenviaMagazzinoServizio::online()) {
            $this->addRowAction('edit');
            $this->addRowAction('vendi');
        }
    }

    public function initToolbar()
    {
        parent::initToolbar();
        if (VenviaMagazzinoServizio::online()) {
            unset($this->toolbar_btn['new']);
        }
    }

    public function renderList()
    {
        $aperti = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'venvia_pezzo` WHERE `conflitto_uid` <> ""', false);
        if ($aperti) {
            $this->warnings[] = 'Pezzi venduti sia in negozio sia online: ' . $aperti . '. Rimborsare o annullare gli ordini online indicati nella colonna "Ordine da rimborsare".';
        }

        return parent::renderList();
    }

    public function displayVendiLink($token, $id)
    {
        $pezzo = new VenviaPezzo((int) $id);
        $base = self::$currentIndex . '&id_venvia_pezzo=' . (int) $id . '&token=' . ($token ?: $this->token);
        if ($pezzo->stato === 'disponibile' && $pezzo->canale !== 'online') {
            return '<a href="' . htmlspecialchars($base . '&vendi=1', ENT_QUOTES) . '"><i class="icon-shopping-cart"></i> Segna venduto al banco</a>';
        }
        if ($pezzo->stato === 'venduto' && $pezzo->vendita_rif === 'Banco' && $pezzo->conflitto_uid === '') {
            return '<a href="' . htmlspecialchars($base . '&annulla=1', ENT_QUOTES) . '"><i class="icon-undo"></i> Annulla vendita al banco</a>';
        }

        return '';
    }

    public function renderForm()
    {
        $scelte = function (array $voci) {
            $query = [];
            foreach ($voci as $id => $nome) {
                $query[] = ['id' => $id, 'nome' => $nome];
            }

            return ['id' => 'id', 'name' => 'nome', 'query' => $query];
        };
        $stati = VenviaPezzo::STATI;
        unset($stati['venduto']);
        $pezzo = $this->loadObject(true);
        if ($pezzo && $pezzo->id) {
            $prodotto = new Product((int) $pezzo->id_product, false, (int) Configuration::get('PS_LANG_DEFAULT'));
            $this->fields_value = [
                'riferimento' => $prodotto->reference, 'nome' => $prodotto->name,
                'descrizione' => $prodotto->description, 'prezzo' => (float) $prodotto->price, 'condizione' => $prodotto->condition,
            ];
        } else {
            $this->fields_value = ['condizione' => 'used'];
        }
        foreach (['riferimento', 'nome', 'descrizione', 'prezzo', 'condizione'] as $campo) {
            $this->fields_value[$campo] = Tools::getValue($campo, $this->fields_value[$campo] ?? '');
        }
        $this->fields_form = [
            'legend' => ['title' => 'Pezzo'],
            'input' => [
                ['type' => 'text', 'name' => 'codice', 'label' => 'Codice del pezzo', 'desc' => 'Lasciare vuoto per generarlo.'],
                ['type' => 'text', 'name' => 'riferimento', 'label' => 'Riferimento della scheda', 'desc' => 'Pezzi con lo stesso riferimento condividono scheda e prezzo. Vuoto per un pezzo unico.'],
                ['type' => 'text', 'name' => 'nome', 'label' => 'Nome', 'required' => true],
                ['type' => 'textarea', 'name' => 'descrizione', 'label' => 'Descrizione'],
                ['type' => 'text', 'name' => 'prezzo', 'label' => 'Prezzo di vendita', 'required' => true],
                ['type' => 'select', 'name' => 'condizione', 'label' => 'Condizione', 'options' => $scelte(['used' => 'Usato', 'refurbished' => 'Ricondizionato', 'open_box' => 'Confezione aperta', 'damaged' => 'Danneggiato', 'new' => 'Nuovo'])],
                ['type' => 'select', 'name' => 'grado', 'label' => 'Grado', 'options' => $scelte(VenviaPezzo::GRADI)],
                ['type' => 'select', 'name' => 'tipo_seriale', 'label' => 'Tipo di seriale', 'options' => $scelte(VenviaPezzo::SERIALI)],
                ['type' => 'text', 'name' => 'seriale', 'label' => 'Seriale o IMEI'],
                ['type' => 'text', 'name' => 'costo', 'label' => 'Costo di acquisto'],
                ['type' => 'text', 'name' => 'spese', 'label' => 'Spese di riparazione'],
                ['type' => 'select', 'name' => 'regime_iva', 'label' => 'IVA', 'options' => $scelte(VenviaPezzo::REGIMI)],
                ['type' => 'select', 'name' => 'canale', 'label' => 'In vendita', 'options' => $scelte(VenviaPezzo::CANALI)],
                ['type' => 'select', 'name' => 'stato', 'label' => 'Stato', 'options' => $scelte($stati)],
                ['type' => 'textarea', 'name' => 'note', 'label' => 'Note interne'],
            ],
            'submit' => ['title' => 'Salva'],
        ];

        return parent::renderForm();
    }

    public function postProcess()
    {
        $azione = Tools::getIsset('vendi') ? 'vendi' : (Tools::getIsset('annulla') ? 'annulla' : '');
        if ($azione !== '') {
            if (!$this->access('edit')) {
                $this->errors[] = 'Permesso negato.';

                return false;
            }
            $pezzo = new VenviaPezzo((int) Tools::getValue('id_venvia_pezzo'));
            $fatto = $azione === 'vendi' ? VenviaMagazzinoServizio::vendiInNegozio($pezzo) : VenviaMagazzinoServizio::annullaVenditaNegozio($pezzo);
            if ($fatto) {
                Tools::redirectAdmin(self::$currentIndex . '&conf=4&token=' . $this->token);
            }
            $this->errors[] = 'Il pezzo non è più in quello stato: ricaricare la pagina.';

            return false;
        }

        return parent::postProcess();
    }

    public function processSave()
    {
        if (VenviaMagazzinoServizio::online()) {
            $this->errors[] = 'I pezzi si modificano solo sul server del negozio.';

            return false;
        }
        $id = (int) Tools::getValue('id_venvia_pezzo');
        $pezzo = new VenviaPezzo($id ?: null);
        if ($pezzo->stato === 'venduto') {
            $this->errors[] = 'Il pezzo è già venduto e non si può modificare.';

            return false;
        }
        $testo = fn ($nome) => trim((string) Tools::getValue($nome));
        $importo = fn ($nome) => str_replace(',', '.', $testo($nome)) ?: '0';
        $pezzo->uid = $pezzo->uid ?: bin2hex(random_bytes(16));
        $pezzo->codice = $testo('codice') ?: ($pezzo->codice ?: 'VV' . strtoupper(substr($pezzo->uid, 0, 8)));
        foreach (['tipo_seriale', 'seriale', 'grado', 'note', 'regime_iva', 'canale', 'stato'] as $campo) {
            $pezzo->$campo = $testo($campo);
        }
        $pezzo->costo = $importo('costo');
        $pezzo->spese = $importo('spese');
        $prezzo = $importo('prezzo');
        $nome = $testo('nome');

        $doppio = Db::getInstance()->getValue('SELECT `codice` FROM `' . _DB_PREFIX_ . 'venvia_pezzo` WHERE `id_venvia_pezzo` <> ' . $id . '
            AND (`codice` = "' . pSQL($pezzo->codice) . '"' . ($pezzo->seriale !== '' ? ' OR (`seriale` = "' . pSQL($pezzo->seriale) . '" AND `stato` <> "venduto")' : '') . ')', false);
        if ($doppio) {
            $this->errors[] = 'Codice o seriale già presente sul pezzo ' . $doppio . '.';
        }
        if ($pezzo->tipo_seriale === 'imei' && !VenviaPezzo::imeiValido($pezzo->seriale)) {
            $this->errors[] = 'IMEI non valido: servono 15 cifre, controllare anche l\'ultima.';
        }
        if ($nome === '' || !Validate::isCatalogName($nome)) {
            $this->errors[] = 'Nome mancante o con caratteri non ammessi.';
        }
        if (!Validate::isPrice($prezzo) || !Validate::isPrice($pezzo->costo) || !Validate::isPrice($pezzo->spese)) {
            $this->errors[] = 'Un importo non è valido.';
        }
        if ($pezzo->stato === 'venduto' || !isset(VenviaPezzo::STATI[$pezzo->stato])) {
            $this->errors[] = 'Stato non valido.';
        }
        if ($this->errors) {
            $this->display = 'edit'; // Riapre il modulo con i dati già scritti.

            return false;
        }

        try {
            VenviaMagazzinoServizio::transazione(function () use ($pezzo, $testo, $prezzo, $nome) {
                $pezzo->id_product = VenviaMagazzinoServizio::trovaOCreaProdotto([
                    'riferimento' => $testo('riferimento') ?: $pezzo->codice,
                    'nome' => $nome,
                    'descrizione' => (string) Tools::getValue('descrizione'),
                    'prezzo' => $prezzo,
                    'condizione' => $testo('condizione'),
                    'attiva' => true,
                ]);
                $pezzo->save();
                VenviaMagazzinoServizio::pubblica($pezzo);
            });
        } catch (PrestaShopException $e) {
            $this->errors[] = $e->getMessage();
            $this->display = 'edit';

            return false;
        }
        $this->redirect_after = self::$currentIndex . '&conf=' . ($id ? 4 : 3) . '&token=' . $this->token;

        return $pezzo;
    }
}
