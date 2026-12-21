<?php
/**
 * Verifica SolrQueryReader::assertSearchSucceeded(): quando eZ Find non riesce
 * a interrogare Solr (timeout, errore HTTP, risposta non valida) restituisce
 * `SearchResult => false`. Il lettore deve segnalarlo con un'eccezione che
 * riporta il motivo e la query, invece di un errore fatale
 * ("Call to a member function attribute() on bool").
 *
 * Logica pura sull'array di risposta, nessuna ricerca reale.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_solr_query_reader_failure.php 2>&1); echo "$OUT"'
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description'    => 'SolrQueryReader failure test',
    'use-session'    => false,
    'use-modules'    => true,
    'use-extensions' => true,
]);
$script->startup();
$script->initialize();

$PASSED = 0;
$FAILED = 0;

function assert_true(bool $condition, string $label): void
{
    global $PASSED, $FAILED;
    if ($condition) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else            { echo "\033[31m[FAIL]\033[0m $label\n"; $FAILED++; }
}

$query = 'classes [organization] and raw[subattr_type___tag_ids____si] in [123]';

// 1. risposta valida: nessuna eccezione
$ok = ['SearchResult' => [], 'SearchCount' => 0];
$thrown = false;
try {
    \OpenPABootstrapItalia\Anac\SolrQueryReader::assertSearchSucceeded($ok, $query);
} catch (\Exception $e) {
    $thrown = true;
}
assert_true(!$thrown, 'risposta valida: nessuna eccezione');

// 2. SearchResult false con il motivo di eZ Find: eccezione con motivo e query
$failed = [
    'SearchResult' => false,
    'SearchCount' => 0,
    'SearchExtras' => new ezfSearchResultInfo(['error' => 'Server not running']),
];
$message = null;
try {
    \OpenPABootstrapItalia\Anac\SolrQueryReader::assertSearchSucceeded($failed, $query);
} catch (\RuntimeException $e) {
    $message = $e->getMessage();
}
assert_true($message !== null, 'SearchResult false: eccezione lanciata');
assert_true($message !== null && strpos($message, 'Server not running') !== false, 'il messaggio riporta il motivo di eZ Find');
assert_true($message !== null && strpos($message, $query) !== false, 'il messaggio riporta la query');

// 3. SearchResult false senza SearchExtras: eccezione comunque, senza errori PHP
$message = null;
try {
    \OpenPABootstrapItalia\Anac\SolrQueryReader::assertSearchSucceeded(['SearchResult' => false], $query);
} catch (\RuntimeException $e) {
    $message = $e->getMessage();
}
assert_true($message !== null && strpos($message, $query) !== false, 'senza SearchExtras: eccezione con la query');

// 4. query molto lunga: messaggio troncato
$long = 'classes [organization] and id in [' . str_repeat('1234567,', 400) . ']';
$message = null;
try {
    \OpenPABootstrapItalia\Anac\SolrQueryReader::assertSearchSucceeded(['SearchResult' => false], $long);
} catch (\RuntimeException $e) {
    $message = $e->getMessage();
}
assert_true($message !== null && strlen($message) < 900, 'query molto lunga: messaggio troncato');

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
