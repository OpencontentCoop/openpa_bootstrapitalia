<?php
/**
 * Test di Art2627Serializer::mapRigaAtti() (logica pura - non richiede il
 * kernel eZ).
 * Run: php tests/test_art2627_atti.php
 */

require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidDateException.php';
require __DIR__ . '/../classes/anac/DateRules.php';
require __DIR__ . '/../classes/anac/ExcludedRows.php';
require __DIR__ . '/../classes/anac/InvalidImportoException.php';
require __DIR__ . '/../classes/anac/ImportoNormalizer.php';
require __DIR__ . '/../classes/anac/InvalidTelefonoException.php';
require __DIR__ . '/../classes/anac/TelefonoNormalizer.php';
require __DIR__ . '/../classes/anac/Serializer/Art2627Serializer.php';
require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require_once __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';

use OpenPABootstrapItalia\Anac\Serializer\Art2627Serializer;
use OpenPABootstrapItalia\Anac\InvalidTelefonoException;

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

$ref = new ReflectionClass(Art2627Serializer::class);
$instance = $ref->newInstanceWithoutConstructor();
$mapRigaAtti = $ref->getMethod('mapRigaAtti');
$mapRigaAtti->setAccessible(true);

$rigaBase = [
    'numero' => '123', 'anno' => '2026', 'beneficiario' => 'Acme S.r.l. - 12345678901',
    'importo' => '1500', 'identificativo_norma' => 'Delibera 5/2026',
    'nominativo_resp_proc' => 'Mario Rossi', 'qualifica_resp_proc' => 'Dirigente',
    'ufficio_resp_proc' => 'Ufficio Contributi', 'telefono_resp_proc' => '06 12345678',
    'peo' => 'contributi@comune.it', 'pec' => '', 'modalita_individuazione' => 'Avviso pubblico',
    'link_progetto' => '', 'numero_atto_revoca' => '', 'anno_atto_revoca' => '', 'motivazione_revoca' => '',
];

$riga = $mapRigaAtti->invoke($instance, $rigaBase);
check('mapRigaAtti importo normalizzato', '1.500,00', $riga['importo']);
check('mapRigaAtti telefono validato', '06 12345678', $riga['responsabile']['telefono']);
check('mapRigaAtti senza revoca -> null', null, $riga['revoca']);
check('mapRigaAtti peo presente', 'contributi@comune.it', $riga['responsabile']['peo'] ?? null);

$rigaConRevoca = $mapRigaAtti->invoke($instance, array_merge($rigaBase, [
    'numero_atto_revoca' => '7', 'anno_atto_revoca' => '2026', 'motivazione_revoca' => 'Rinuncia del beneficiario',
]));
check('mapRigaAtti con revoca: numero', '7', $rigaConRevoca['revoca']['numero']);
check('mapRigaAtti con revoca: anno (int)', 2026, $rigaConRevoca['revoca']['anno']);
check('mapRigaAtti con revoca: motivazione', 'Rinuncia del beneficiario', $rigaConRevoca['revoca']['motivazione']);

// Telefono malformato: deve lanciare, non pubblicare un valore non conforme.
$harLanciato = false;
try {
    $mapRigaAtti->invoke($instance, array_merge($rigaBase, ['telefono_resp_proc' => 'non è un numero']));
} catch (InvalidTelefonoException $e) {
    $harLanciato = true;
}
check('telefono malformato lancia InvalidTelefonoException', true, $harLanciato);

// hasRevoca(): non valida mai gli altri campi (usata dalla pagina di trasparenza,
// che non deve andare in errore per un telefono sbagliato in una riga).
$serializer = new Art2627Serializer();
$rigaTelefonoSbagliato = ['telefono_resp_proc' => 'Settore Politiche Sociali', 'numero_atto_revoca' => '12'];
check('hasRevoca: true con numero revoca, anche se il telefono e\' sbagliato', true, $serializer->hasRevoca($rigaTelefonoSbagliato));
check('hasRevoca: false senza numero revoca, anche se il telefono e\' sbagliato', false, $serializer->hasRevoca(['telefono_resp_proc' => 'Settore Politiche Sociali', 'numero_atto_revoca' => '  ']));
check('hasRevoca: false se la chiave manca', false, $serializer->hasRevoca(['telefono_resp_proc' => 'Settore Politiche Sociali']));
$lanciata = false;
try {
    $serializer->mapRigaAtti(array_merge(['numero' => '1', 'anno' => '2026', 'beneficiario' => 'x', 'importo' => '10', 'identificativo_norma' => 'n', 'nominativo_resp_proc' => 'n', 'qualifica_resp_proc' => 'q', 'ufficio_resp_proc' => 'u', 'modalita_individuazione' => 'm', 'anno_atto_revoca' => '', 'motivazione_revoca' => ''], $rigaTelefonoSbagliato));
} catch (InvalidTelefonoException $e) {
    $lanciata = true;
}
check('mapRigaAtti continua a lanciare su un telefono sbagliato (serve al cron)', true, $lanciata);

echo "\nPassed: $passed, Failed: $failed\n";
exit($failed > 0 ? 1 : 0);
