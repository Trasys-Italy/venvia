<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** Un singolo oggetto fisico. Più pezzi equivalenti possono stare sotto la stessa scheda prodotto. */
class VenviaPezzo extends ObjectModel
{
    public const STATI = ['lavorazione' => 'In lavorazione', 'disponibile' => 'Disponibile', 'venduto' => 'Venduto', 'ritirato' => 'Ritirato'];
    public const CANALI = ['entrambi' => 'Negozio e online', 'negozio' => 'Solo negozio', 'online' => 'Solo online'];
    public const GRADI = ['' => 'Non indicato', 'A' => 'A, come nuovo', 'B' => 'B, buono', 'C' => 'C, usurato', 'ricambi' => 'Per ricambi'];
    public const SERIALI = ['nessuno' => 'Nessuno', 'seriale' => 'Numero di serie', 'imei' => 'IMEI', 'altro' => 'Altro'];
    public const REGIMI = ['margine' => 'Regime del margine', 'ordinario' => 'IVA ordinaria'];

    public $uid;
    public $codice;
    public $id_product;
    public $tipo_seriale = 'nessuno';
    public $seriale = '';
    public $grado = '';
    public $note = '';
    public $costo = 0;
    public $spese = 0;
    public $regime_iva = 'margine';
    public $canale = 'entrambi';
    public $stato = 'lavorazione';
    public $vendita_uid = '';
    public $vendita_rif = '';
    public $conflitto_uid = '';
    public $conflitto_rif = '';
    public $date_add;
    public $date_upd;

    public static $definition = [
        'table' => 'venvia_pezzo',
        'primary' => 'id_venvia_pezzo',
        'fields' => [
            'uid' => ['type' => self::TYPE_STRING, 'validate' => 'isMd5', 'required' => true, 'size' => 32],
            'codice' => ['type' => self::TYPE_STRING, 'validate' => 'isReference', 'required' => true, 'size' => 32],
            'id_product' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'tipo_seriale' => ['type' => self::TYPE_STRING, 'values' => ['nessuno', 'seriale', 'imei', 'altro']],
            'seriale' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 64],
            'grado' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 16],
            'note' => ['type' => self::TYPE_STRING, 'validate' => 'isCleanHtml', 'size' => 65000],
            'costo' => ['type' => self::TYPE_FLOAT, 'validate' => 'isPrice'],
            'spese' => ['type' => self::TYPE_FLOAT, 'validate' => 'isPrice'],
            'regime_iva' => ['type' => self::TYPE_STRING, 'values' => ['margine', 'ordinario']],
            'canale' => ['type' => self::TYPE_STRING, 'values' => ['entrambi', 'negozio', 'online']],
            'stato' => ['type' => self::TYPE_STRING, 'values' => ['lavorazione', 'disponibile', 'venduto', 'ritirato']],
            'vendita_uid' => ['type' => self::TYPE_STRING, 'size' => 64],
            'vendita_rif' => ['type' => self::TYPE_STRING, 'size' => 64],
            'conflitto_uid' => ['type' => self::TYPE_STRING, 'size' => 64],
            'conflitto_rif' => ['type' => self::TYPE_STRING, 'size' => 64],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    public static function daUid(string $uid): ?self
    {
        $id = (int) Db::getInstance()->getValue('SELECT `id_venvia_pezzo` FROM `' . _DB_PREFIX_ . 'venvia_pezzo` WHERE `uid` = "' . pSQL($uid) . '"', false);

        return $id ? new self($id) : null;
    }

    public static function imeiValido(string $imei): bool
    {
        if (!preg_match('/^\d{15}$/', $imei)) {
            return false;
        }
        $somma = 0;
        foreach (str_split($imei) as $i => $cifra) {
            $n = (int) $cifra * ($i % 2 ? 2 : 1);
            $somma += $n > 9 ? $n - 9 : $n;
        }

        return $somma % 10 === 0;
    }
}
