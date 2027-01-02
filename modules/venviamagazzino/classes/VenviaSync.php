<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/** Scambio eventi. Chiama sempre il negozio, quindi in negozio non serve aprire porte verso internet. */
class VenviaSync
{
    private const LOTTO = 100;
    private const TOLLERANZA = 300;

    public static function urlAmmesso(string $url): bool
    {
        return strpos($url, 'https://') === 0
            || (Configuration::getGlobalValue('VENVIA_PROVA_HTTP') && strpos($url, 'http://') === 0);
    }

    private static function firma(string $verso, string $ora, string $corpo): string
    {
        return hash_hmac('sha256', $verso . "\n" . $ora . "\n" . $corpo, (string) Configuration::getGlobalValue('VENVIA_CHIAVE'));
    }

    private static function firmaValida(string $verso, string $ora, string $corpo, string $firma): bool
    {
        return ctype_digit($ora) && abs(time() - (int) $ora) <= self::TOLLERANZA
            && hash_equals(self::firma($verso, $ora, $corpo), $firma);
    }

    private static function daInviare(int $dopo = 0): array
    {
        $condizione = $dopo === 0 && !VenviaMagazzinoServizio::online() ? '`inviato` = 0' : '`id_venvia_evento` > ' . $dopo;
        $eventi = [];
        foreach (Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'venvia_evento`
            WHERE `nostro` = 1 AND ' . $condizione . ' ORDER BY `id_venvia_evento` LIMIT ' . self::LOTTO, true, false) as $r) {
            $eventi[] = [
                'id' => (int) $r['id_venvia_evento'], 'uid' => $r['uid'], 'tipo' => $r['tipo'],
                'pezzo' => $r['pezzo_uid'], 'dati' => json_decode($r['dati'], true, 32, JSON_THROW_ON_ERROR),
            ];
        }

        return $eventi;
    }

    /** Sul server del negozio. Restituisce quanti eventi sono partiti e quanti arrivati. */
    public static function esegui(): array
    {
        $url = (string) Configuration::getGlobalValue('VENVIA_URL_ONLINE');
        if (VenviaMagazzinoServizio::online() || !self::urlAmmesso($url)) {
            throw new PrestaShopException('Venvia: sincronizzazione non configurata');
        }
        $db = Db::getInstance();
        if (!$db->getValue('SELECT GET_LOCK("' . pSQL(_DB_NAME_ . '_venvia_sync') . '", 0)', false)) {
            return ['inviati' => 0, 'ricevuti' => 0, 'occupato' => true];
        }
        try {
            $inviati = $ricevuti = 0;
            do {
                $cursore = (int) Configuration::getGlobalValue('VENVIA_CURSORE');
                $eventi = self::daInviare();
                $risposta = self::chiama($url, ['dopo' => $cursore, 'eventi' => $eventi]);
                if ($eventi) {
                    $db->execute('UPDATE `' . _DB_PREFIX_ . 'venvia_evento` SET `inviato` = 1
                        WHERE `id_venvia_evento` IN (' . implode(',', array_map('intval', array_column($eventi, 'id'))) . ')');
                }
                foreach ($risposta['eventi'] as $evento) {
                    VenviaMagazzinoServizio::applica($evento);
                    Configuration::updateGlobalValue('VENVIA_CURSORE', (int) $evento['id']);
                }
                $inviati += count($eventi);
                $ricevuti += count($risposta['eventi']);
            } while (count($eventi) === self::LOTTO || count($risposta['eventi']) === self::LOTTO);
            Configuration::updateGlobalValue('VENVIA_ULTIMO_CONTATTO', time());

            return ['inviati' => $inviati, 'ricevuti' => $ricevuti];
        } finally {
            $db->getValue('SELECT RELEASE_LOCK("' . pSQL(_DB_NAME_ . '_venvia_sync') . '")', false);
        }
    }

    private static function chiama(string $url, array $richiesta): array
    {
        $corpo = json_encode($richiesta, JSON_THROW_ON_ERROR);
        $ora = (string) time();
        $intestazioni = [];
        $curl = curl_init($url . '/index.php?fc=module&module=venviamagazzino&controller=sync');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $corpo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Venvia-Ora: ' . $ora, 'X-Venvia-Firma: ' . self::firma('richiesta', $ora, $corpo)],
            CURLOPT_HEADERFUNCTION => function ($c, $riga) use (&$intestazioni) {
                $parti = explode(':', $riga, 2);
                if (count($parti) === 2) {
                    $intestazioni[strtolower(trim($parti[0]))] = trim($parti[1]);
                }

                return strlen($riga);
            },
        ]);
        $testo = curl_exec($curl);
        $codice = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($testo === false) {
            throw new PrestaShopException('Venvia: sito online non raggiungibile (' . curl_error($curl) . ')');
        }
        if ($codice !== 200 || !self::firmaValida('risposta', $intestazioni['x-venvia-ora'] ?? '', $testo, $intestazioni['x-venvia-firma'] ?? '')) {
            throw new PrestaShopException('Venvia: risposta non valida dal sito online (' . $codice . ')');
        }

        return json_decode($testo, true, 32, JSON_THROW_ON_ERROR);
    }

    /** Sul sito online. Restituisce [codice HTTP, intestazioni, corpo]. */
    public static function ricevi(string $corpo, string $ora, string $firma): array
    {
        if (!VenviaMagazzinoServizio::online() || !self::firmaValida('richiesta', $ora, $corpo, $firma)) {
            return [403, [], '{"errore":"non autorizzato"}'];
        }
        $richiesta = json_decode($corpo, true, 32, JSON_THROW_ON_ERROR);
        foreach ($richiesta['eventi'] as $evento) {
            VenviaMagazzinoServizio::applica($evento);
        }
        Configuration::updateGlobalValue('VENVIA_ULTIMO_CONTATTO', time());
        VenviaMagazzinoServizio::aggiornaSospensione();
        $risposta = json_encode(['eventi' => self::daInviare((int) $richiesta['dopo'])], JSON_THROW_ON_ERROR);
        $adesso = (string) time();

        return [200, ['X-Venvia-Ora: ' . $adesso, 'X-Venvia-Firma: ' . self::firma('risposta', $adesso, $risposta)], $risposta];
    }
}
