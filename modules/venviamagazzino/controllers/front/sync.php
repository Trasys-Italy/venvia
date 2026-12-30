<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class VenviaMagazzinoSyncModuleFrontController extends ModuleFrontController
{
    public function init()
    {
        // Risponde prima di sessione, carrello e tema: qui parla solo il server del negozio.
        try {
            [$codice, $intestazioni, $corpo] = VenviaSync::ricevi(
                (string) file_get_contents('php://input'),
                (string) ($_SERVER['HTTP_X_VENVIA_ORA'] ?? ''),
                (string) ($_SERVER['HTTP_X_VENVIA_FIRMA'] ?? '')
            );
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('Venvia sync: ' . $e->getMessage(), 3, null, null, null, true);
            [$codice, $intestazioni, $corpo] = [500, [], '{"errore":"errore interno"}'];
        }
        http_response_code($codice);
        header('Content-Type: application/json');
        array_map('header', $intestazioni);
        exit($corpo);
    }
}
