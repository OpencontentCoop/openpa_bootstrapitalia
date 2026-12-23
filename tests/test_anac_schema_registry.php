<?php
/**
 * AnacSchema: identificativo -> URL (openpa.ini) -> file locale.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_schema_registry.php
 */
require_once '/var/www/html/vendor/autoload.php';
require __DIR__ . '/anac_ini_stub.php';
require __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require __DIR__ . '/../classes/anac/AnacSchema.php';

use OpenPABootstrapItalia\Anac\AnacSchema;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;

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
    echo "FAIL $label: atteso " . var_export($expected, true) . ', ottenuto ' . var_export($actual, true) . "\n";
}
function rifiuta($label, callable $fn, $contiene = '')
{
    try {
        $fn();
        check($label, 'eccezione', 'nessuna eccezione');
    } catch (InvalidAnacSchemaException $e) {
        check($label, true, $contiene === '' || strpos($e->getMessage(), $contiene) !== false);
    }
}

foreach ([
    'art.4-bis' => 'art.4-bis', 'art.12-pa' => 'art.12', 'art.12-pa-1bis' => 'art.12', 'art.13-pa' => 'art.13',
    'art.13-se' => 'art.13', 'art.20' => 'art.20', 'art.20-c2' => 'art.20', 'art.23' => 'art.23',
    'art.26-27-criteri' => 'art.26-27', 'art.26-27-atti' => 'art.26-27', 'art.31-oiv' => 'art.31',
    'art.31-or' => 'art.31', 'art.31-cc' => 'art.31', 'art.32-cc' => 'art.32', 'art.32-cs' => 'art.32',
    'art.35' => 'art.35', 'art.36' => 'art.36', 'art.39' => 'art.39', 'art.42' => 'art.42',
] as $identifier => $key) {
    check("chiave di $identifier", $key, AnacSchema::keyForIdentifier($identifier));
}
rifiuta('identificativo sconosciuto', function () { AnacSchema::keyForIdentifier('art.99'); });
rifiuta('prefisso ingannevole art.3 / art.321', function () { AnacSchema::keyForIdentifier('art.321'); });

foreach (['art.4-bis', 'art.12', 'art.13', 'art.20', 'art.23', 'art.26-27', 'art.31', 'art.32', 'art.35', 'art.36', 'art.39', 'art.42'] as $key) {
    try {
        $url = AnacSchema::url($key);
        $file = __DIR__ . '/../classes/anac/schema/' . AnacSchema::file($key);
        $schema = is_file($file) ? json_decode(file_get_contents($file)) : null;
        check("$key: file locale leggibile (senza BOM)", true, $schema !== null);
        check("$key: \$id uguale all'URL in ini", $url, isset($schema->{'$id'}) ? $schema->{'$id'} : null);
    } catch (InvalidAnacSchemaException $e) {
        check("$key configurato", 'ok', $e->getMessage());
    }
}

// const di art.4-bis: la libreria deve applicarlo
$json4bis = function ($schemaUrl) {
    return json_encode(['$schema' => $schemaUrl, 'intestazione' => ['amministrazione' => ['codiceFiscale' => '00000000000', 'denominazione' => 'T'], 'dataPrimaPubblicazione' => '01/12/2026', 'dataUltimaModifica' => '01/12/2026'], 'datiSuiPagamenti' => []]);
};
rifiuta('art.4-bis vuoto rifiutato (minItems)', function () use ($json4bis) {
    AnacSchema::validate('art.4-bis', $json4bis(AnacSchema::url('art.4-bis')));
});

$riga = ['anno' => '2026', 'trimestre' => '1 trimestre', 'categoria' => 'uscite correnti', 'tipologia' => 'Acquisto di beni e di servizi', 'importo' => '10,00', 'beneficiario' => 'Comune di Prova'];
$conRiga = function (array $r) use ($json4bis) {
    $d = json_decode($json4bis(AnacSchema::url('art.4-bis')), true);
    $d['datiSuiPagamenti'] = [$r];
    return json_encode($d);
};
// tipologia valida per le correnti, categoria inventata: solo "const" puo' rifiutarla
rifiuta('art.4-bis: const applicato su categoria', function () use ($conRiga, $riga) {
    AnacSchema::validate('art.4-bis', $conRiga(['categoria' => 'uscite a caso'] + $riga));
}, 'categoria');

OpenPAINI::$override['Trasparenza']['AnacSchemaUrl'] = ['art.42' => 'https://example.org/art.42-v9.9.schema.json'];
rifiuta('URL che punta a un file assente', function () { AnacSchema::validate('art.42', '{}'); }, 'art.42-v9.9.schema.json');

echo "$passed controlli ok, $failed falliti\n";
exit($failed ? 1 : 0);
