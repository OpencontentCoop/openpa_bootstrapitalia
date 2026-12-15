<?php
/**
 * Gli otto identificativi art.12 co.1-2 (cms#484) sono registrati con gli id 45-52 (32-44 sono presi da dev:
 * art.32, 35, 42, 39) e hanno un'etichetta. Gli id sono scritti nei contenuti installati (opzioni di
 * `schema_pubblicazione`): una volta rilasciati non si cambiano.
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_schema_pubblicazione_lookup_art12.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$PASSED = 0;
$FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) {
        $PASSED++;
        return;
    }
    $FAILED++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

$expected = [
    'art.12-rif' => 45,
    'art.12-atti-gen' => 46,
    'art.12-cod' => 47,
    'art.12-prog' => 48,
    'art.12-atti-val' => 49,
    'art.12-statuti' => 50,
    'art.12-pa' => 51,
    'art.12-as' => 52,
];
foreach ($expected as $schema => $id) {
    check("$schema id", $id, SchemaPubblicazioneLookup::OPTION_IDS[$schema] ?? null);
    check("label non vuota per $schema", true, isset(SchemaPubblicazioneLookup::LABELS[$schema]) && SchemaPubblicazioneLookup::LABELS[$schema] !== '');
}
check('nessun id duplicato', count(SchemaPubblicazioneLookup::OPTION_IDS), count(array_unique(SchemaPubblicazioneLookup::OPTION_IDS)));
check('gli id degli schemi art.12 esistenti non cambiano', [13, 14], [SchemaPubblicazioneLookup::OPTION_IDS['art.12-scadenz'], SchemaPubblicazioneLookup::OPTION_IDS['art.12-pa-1bis']]);

echo "\n$PASSED controlli ok, $FAILED falliti\n";
exit($FAILED === 0 ? 0 : 1);
