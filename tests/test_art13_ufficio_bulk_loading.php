<?php
/**
 * Art13Serializer: i due caricamenti "a blocchi" (figli di un organo da una
 * mappa costruita una volta sola; responsabili di piu' uffici con una sola
 * ricerca) devono dare ESATTAMENTE gli stessi risultati delle ricerche per
 * singolo organo/ufficio che sostituiscono, nello stesso ordine.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art13_ufficio_bulk_loading.php 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
ini_set('memory_limit', '1024M');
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

function privateMethod($object, $name)
{
    $method = new ReflectionMethod($object, $name);
    $method->setAccessible(true);

    return $method;
}

$ids = eZDB::instance()->arrayQuery(
    "select o.id from ezcontentobject o join ezcontentclass cl on cl.id = o.contentclass_id where cl.identifier = 'organization' and o.status = 1 order by o.id limit 300",
    ['column' => 'id']
);
$offices = [];
foreach ($ids as $id) {
    $object = eZContentObject::fetch((int)$id);
    if ($object instanceof eZContentObject) {
        $offices[] = $object;
    }
}
if (count($offices) < 2) {
    echo "Salto: meno di 2 organizzazioni su questo sito\n";
    exit(0);
}

// --- Figli: mappa in memoria contro la ricerca Solr per singolo organo (metodo precedente)
$serializer = new \OpenPABootstrapItalia\Anac\Serializer\Art13Serializer();
$fetchFigli = privateMethod($serializer, 'fetchFigliDiOrgano');
$resolveTagId = privateMethod($serializer, 'resolveTagId');
$tagId = $resolveTagId->invoke(null, \OpenPABootstrapItalia\Anac\Serializer\Art13Serializer::TAG_REMOTE_ID_STRUTTURA_AMMINISTRATIVA);
$mismatches = 0;
$withChildren = 0;
foreach ($offices as $office) {
    $new = array_map(function ($o) { return (int)$o->attribute('id'); }, $fetchFigli->invoke($serializer, $office));
    $old = array_map(function ($o) { return (int)$o->attribute('id'); }, \OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects(
        'classes [organization] and raw[subattr_type___tag_ids____si] in [' . $tagId . '] and raw[submeta_hold_employment___id____si] in [' . (int)$office->attribute('id') . ']'
    ));
    if ($new !== $old) {
        $mismatches++;
        echo "  differenza per l'organo " . $office->attribute('id') . ': nuovo [' . implode(',', $new) . '] vecchio [' . implode(',', $old) . "]\n";
    }
    if (!empty($old)) { $withChildren++; }
}
check('figli: nessuna differenza tra mappa in memoria e ricerca per organo (stesso ordine)', 0, $mismatches);
printf("figli: %d organi controllati, %d con figli\n", count($offices), $withChildren);

// --- Responsabili: caricamento a blocchi contro OpenPARoles ufficio per ufficio
$single = new \OpenPABootstrapItalia\Anac\Serializer\Art13Serializer();
$bulk = new \OpenPABootstrapItalia\Anac\Serializer\Art13Serializer();
$fetchResp = privateMethod($single, 'fetchResponsabile');
$preload = privateMethod($bulk, 'preloadResponsabili');
$preload->invoke($bulk, $offices);
$fetchRespBulk = privateMethod($bulk, 'fetchResponsabile');
$differences = 0;
$withManager = 0;
foreach ($offices as $office) {
    $a = $fetchResp->invoke($single, $office);
    $b = $fetchRespBulk->invoke($bulk, $office);
    if ($a !== $b) {
        $differences++;
        echo '  differenza per ' . $office->attribute('id') . ': singolo ' . json_encode($a) . ' a blocchi ' . json_encode($b) . "\n";
    }
    if ($a !== null) { $withManager++; }
}
check('responsabili: nessuna differenza tra caricamento a blocchi e per ufficio', 0, $differences);
printf("responsabili: %d uffici controllati, %d con responsabile\n", count($offices), $withManager);

echo "\n$PASSED controlli ok, $FAILED falliti\n";
exit($FAILED === 0 ? 0 : 1);
