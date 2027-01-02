<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class VenviaMagazzinoCronModuleFrontController extends ModuleFrontController
{
    public function init()
    {
        header('Content-Type: application/json');
        if (!hash_equals((string) Configuration::getGlobalValue('VENVIA_CRON'), (string) Tools::getValue('token'))) {
            http_response_code(403);
            exit('{"errore":"non autorizzato"}');
        }
        try {
            exit(json_encode(VenviaSync::esegui()));
        } catch (Throwable $e) {
            http_response_code(503);
            exit(json_encode(['errore' => $e->getMessage()]));
        }
    }
}
