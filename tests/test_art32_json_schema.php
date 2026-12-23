<?php
/**
 * Fixture classes/anac/schema/art.32-v1.0.schema.json (cms#528): i quattro
 * JSON prodotti da Art32Serializer validano, e la fixture applica davvero il
 * oneOf dello schema ANAC (un file con due rami e' rifiutato). Il pattern
 * Importo di commons accetta anche "120000,55": il separatore delle migliaia
 * e' garantito dal tipo "amount" del dataset, non dallo schema - nessun
 * assert qui si aspetta il contrario.
 *
 * Run: vedi tests/test_art32_serializer.php (stessa immagine e mount).
 */
require_once '/var/www/html/vendor/autoload.php';
require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidVocabolarioException.php';
require __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require __DIR__ . '/../classes/anac/Serializer/Art32Serializer.php';
require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';

eval('namespace OpenPABootstrapItalia\\Anac; class IntestazioneProvider { public static function getAmministrazione() { return ["codiceFiscale" => "00000000000", "denominazione" => "Test"]; } }');

use OpenPABootstrapItalia\Anac\JsonSchemaValidator;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;
use OpenPABootstrapItalia\Anac\Serializer\Art32Serializer;

$passed = 0;
$failed = 0;
function valida($label, $json, $atteso)
{
    global $passed, $failed;
    try {
        JsonSchemaValidator::validate(\OpenPABootstrapItalia\Anac\AnacSchema::file('art.32'), $json);
        $esito = true;
    } catch (InvalidAnacSchemaException $e) {
        $esito = false;
    }
    if ($esito === $atteso) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAIL $label: atteso " . ($atteso ? 'valido' : 'rifiutato') . "\n";
}

$s = new class extends Art32Serializer {
    public function fetchRigheCosti() { return [['anno' => '2026', 'servizio' => 'Asili nido', 'costi' => '120.000,55']]; }
    public function fetchRigheServiziInRete() { return [['anno' => '2026', 'oggetto' => 'Risultati indagine']]; }
    public function fetchRigheClassAction() { return [['oggetto' => 'Ricorso', 'numero' => 'N. 1', 'data_sentenza' => '10/06/2025', 'url_sentenza' => 'https://h.it/s.pdf', 'misure' => '']]; }
};

valida('cs valido', $s->toJsonCarta('https://h.it/carta.pdf', '01/12/2026', '01/12/2026'), true);
valida('cc valido', $s->toJsonCosti('01/12/2026', '01/12/2026'), true);
valida('qs valido', $s->toJsonServiziInRete('01/12/2026', '01/12/2026'), true);
valida('ca senza misure valido', $s->toJsonClassAction('01/12/2026', '01/12/2026'), true);

$intestazione = ['amministrazione' => ['codiceFiscale' => '00000000000'], 'dataPrimaPubblicazione' => '01/12/2026', 'dataUltimaModifica' => '01/12/2026'];
$classAction = ['oggetto' => 'R', 'numero' => 'N. 1', 'dataSentenza' => '10/06/2025', 'urlSentenza' => 'https://h.it/s.pdf'];
$costi = [['anno' => 2026, 'servizio' => 'Musei', 'costi' => '1,00']];

valida('due rami nello stesso file rifiutati (oneOf)', json_encode(['$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.32'), 'intestazione' => $intestazione, 'costiContabilizzati' => $costi, 'classAction' => $classAction]), false);
valida('$schema mancante rifiutato', json_encode(['intestazione' => $intestazione, 'classAction' => $classAction]), false);
valida('classAction come lista rifiutata', json_encode(['$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.32'), 'intestazione' => $intestazione, 'classAction' => [$classAction]]), false);
valida('costiContabilizzati vuoto rifiutato (minItems)', json_encode(['$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.32'), 'intestazione' => $intestazione, 'costiContabilizzati' => []]), false);
valida('anno stringa rifiutato', json_encode(['$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.32'), 'intestazione' => $intestazione, 'costiContabilizzati' => [['anno' => '2026', 'servizio' => 'Musei', 'costi' => '1,00']]]), false);

echo "PASSED $passed, FAILED $failed\n";
exit($failed > 0 ? 1 : 0);
