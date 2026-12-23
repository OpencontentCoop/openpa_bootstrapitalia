<?php
/**
 * Il JSON art.12-pa prodotto da Art12AttiGeneraliSerializer::toJsonPa() contro lo schema ANAC reale
 * (classes/anac/schema/art.12-v1.0.schema.json). Logica pura + libreria vendor, nessun kernel eZ.
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art12_pa_json_schema.php
 */
require_once '/var/www/html/vendor/autoload.php';
require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidVocabolarioException.php';
require __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require __DIR__ . '/../classes/anac/Serializer/Art12AttiGeneraliSerializer.php';
require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';

use OpenPABootstrapItalia\Anac\JsonSchemaValidator;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;
use OpenPABootstrapItalia\Anac\Serializer\Art12AttiGeneraliSerializer as S;

$passed = 0;
$failed = 0;
function check($label, $expected, $actual)
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}
function valid($json)
{
    try {
        JsonSchemaValidator::validate('art.12-v1.0.schema.json', $json);
        return true;
    } catch (InvalidAnacSchemaException $e) {
        return $e->getMessage();
    }
}

$amm = ['codiceFiscale' => '00000000000', 'denominazione' => 'Ente di prova'];

$rif = ['riferimento' => 'D.lgs. 267/2000', 'link' => 'https://www.normattiva.it/x'];
$atto = ['tipoAtto' => 'Circolare', 'denominazione' => 'Circolare n. 3', 'data' => '05/03/2024', 'link' => 'https://a.it/3'];
$stat = ['tipoAtto' => 'Statuto', 'numero' => '1/2020', 'data' => '01/01/2020', 'link' => 'https://a.it/s'];
$prog = ['tipoAtto' => 'Obiettivo strategico', 'denominazione' => 'Obiettivo 1', 'data' => '15/06/2024', 'link' => 'https://a.it/o.pdf'];
$cod = ['dataAdozione' => '15/06/2024', 'link' => 'https://a.it/c.pdf'];

check('schema: tutti i blocchi', true, valid(S::toJsonPa('01/01/2025', '02/01/2025', [
    'riferimentiNormativi' => [$rif], 'attiGenerali' => [$atto], 'codiceDisciplinare' => $cod,
    'documentiProgrammazione' => [$prog], 'attiOrganismiIndipendentiDiValutazione' => 'https://ente.example/oiv', 'statuti' => [$stat],
], $amm)));
check('schema: un solo blocco', true, valid(S::toJsonPa('01/01/2025', '02/01/2025', ['statuti' => [$stat]], $amm)));
check('schema: nessun blocco (oggetto vuoto)', true, valid(S::toJsonPa('01/01/2025', '02/01/2025', [], $amm)));
check('schema: tutti i tipi di atto generale', true, valid(S::toJsonPa('01/01/2025', '02/01/2025', [
    'attiGenerali' => array_map(function ($t) use ($atto) { return ['tipoAtto' => $t] + $atto; }, S::TIPI_ATTO_GENERALE),
], $amm)));
check('schema: tipo fuori vocabolario e\' respinto (il test sa vedere un errore)', true, valid(S::toJsonPa('01/01/2025', '02/01/2025', [
    'attiGenerali' => [['tipoAtto' => 'Regolamento'] + $atto],
], $amm)) !== true);
check('schema: data prima del 2000 respinta dallo schema', true, valid(S::toJsonPa('01/01/2025', '02/01/2025', [
    'statuti' => [['data' => '01/01/1999'] + $stat],
], $amm)) !== true);

echo "\n$passed controlli ok, $failed falliti\n";
exit($failed === 0 ? 0 : 1);
