<?php
/**
 * Registra il pacchetto in Bagisto. Da eseguire nella cartella di Bagisto:
 *   php packages/Venvia/Pezzi/installa.php           aggiunge
 *   php packages/Venvia/Pezzi/installa.php --togli   toglie
 * Si può ripetere senza effetti. Dopo serve "composer dump-autoload".
 */
$togli = in_array('--togli', $argv, true);
$classe = '    Venvia\\Pezzi\\Providers\\PezziServiceProvider::class,';

if (! is_file('artisan') || ! is_file('bootstrap/providers.php')) {
    fwrite(STDERR, "Eseguire il comando nella cartella di Bagisto.\n");
    exit(1);
}

$composer = json_decode(file_get_contents('composer.json'), false, 512, JSON_THROW_ON_ERROR);
unset($composer->autoload->{'psr-4'}->{'Venvia\\Pezzi\\'});

if (! $togli) {
    $composer->autoload->{'psr-4'}->{'Venvia\\Pezzi\\'} = 'packages/Venvia/Pezzi/src';
}

$providers = str_replace($classe."\n", '', file_get_contents('bootstrap/providers.php'));

if (! $togli) {
    $fine = strrpos($providers, '];');

    if ($fine === false) {
        fwrite(STDERR, "bootstrap/providers.php ha una forma inattesa: nessuna modifica fatta.\n");
        exit(1);
    }

    $providers = substr($providers, 0, $fine).$classe."\n".substr($providers, $fine);
}

file_put_contents('composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
file_put_contents('bootstrap/providers.php', $providers);
echo $togli ? "Pacchetto tolto.\n" : "Pacchetto registrato.\n";
