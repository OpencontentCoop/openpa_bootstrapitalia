<?php
/**
 * Art23Serializer::fetchProvvedimentiPerExport() (lettura a blocchi, righe
 * semplici, memoria costante) deve produrre ESATTAMENTE lo stesso CSV e lo
 * stesso JSON di fetchProvvedimenti() (che conserva un eZContentObject per
 * riga), e trattenere molta meno memoria per riga.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art23_export_rows_streaming.php 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
ini_set('memory_limit', '2048M');
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

$PASSED = 0; $FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) { $PASSED++; return; }
    $FAILED++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

$serializer = new \OpenPABootstrapItalia\Anac\Serializer\Art23Serializer(['codiceFiscale' => '01657120216', 'denominazione' => 'Test']);

$before = memory_get_usage();
$old = $serializer->fetchProvvedimenti();
$oldBytes = memory_get_usage() - $before;
$n = count($old);
if ($n === 0) {
    echo "Salto: nessun provvedimento su questo sito\n";
    exit(0);
}
$csvOrgani = $serializer->toCsvOrganiConAllegati($old);
$csvDirigenti = $serializer->toCsvDirigentiConAllegati($old);
$json = $serializer->toJson('01/01/2026', '30/11/2026', $serializer->getOrgani($old), $serializer->getDirigenti($old));
unset($old);
gc_collect_cycles();
eZContentObject::clearCache();

$before = memory_get_usage();
$new = $serializer->fetchProvvedimentiPerExport();
$newBytes = memory_get_usage() - $before;

check('stesso numero di righe', $n, count($new));
check('CSV organi identico', $csvOrgani, $serializer->toCsvOrganiConAllegati($new));
check('CSV dirigenti identico', $csvDirigenti, $serializer->toCsvDirigentiConAllegati($new));
check('JSON identico', $json, $serializer->toJson('01/01/2026', '30/11/2026', $serializer->getOrgani($new), $serializer->getDirigenti($new)));
check('le righe del percorso nuovo non contengono oggetti eZ', true, $new[0]['object'] === null);
check('memoria trattenuta per riga: meno di 20 KB (prima circa 245 KB)', true, $newBytes / $n < 20 * 1024);
printf("righe: %d | memoria trattenuta: vecchio %.1f MB (%.0f KB/riga), nuovo %.1f MB (%.2f KB/riga)\n", $n, $oldBytes / 1048576, $oldBytes / 1024 / $n, $newBytes / 1048576, $newBytes / 1024 / $n);

echo "\n$PASSED controlli ok, $FAILED falliti\n";
exit($FAILED === 0 ? 0 : 1);
