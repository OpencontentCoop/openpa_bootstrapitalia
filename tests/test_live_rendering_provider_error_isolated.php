<?php
/**
 * Un errore nel calcolo di una tabella live (qui: la tassonomia "Struttura
 * politica" non esiste, Art13Serializer::resolveTagId() lancia una
 * RuntimeException) non deve mandare in errore l'intera pagina di
 * trasparenza: da loggato compare l'errore al posto della tabella, da
 * anonimo non compare nulla. Rinomina temporaneamente il remote_id del tag
 * e lo ripristina a fine esecuzione.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_live_rendering_provider_error_isolated.php 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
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

$bindings = \SchemaPubblicazioneLookup::fetchAllBindings();
$page = $bindings['art.13-op'] ?? null;
if (!$page instanceof eZContentObject) {
    echo "Salto: nessuna pagina con schema art.13-op su questo sito\n";
    exit(0);
}

$remoteId = \OpenPABootstrapItalia\Anac\Serializer\Art13Serializer::TAG_REMOTE_ID_STRUTTURA_POLITICA;
$tag = eZTagsObject::fetchByRemoteID($remoteId);
if (!$tag instanceof eZTagsObject) {
    echo "Salto: tag $remoteId assente\n";
    exit(0);
}
register_shutdown_function(function () use ($tag, $remoteId) {
    $tag->setAttribute('remote_id', $remoteId);
    $tag->store();
});
$tag->setAttribute('remote_id', $remoteId . '-test-assente');
$tag->store();

function liveRendering(eZContentObject $page)
{
    // Istanza nuova a ogni chiamata: instanceFromContentObject() riusa le
    // istanze e l'handler memorizza i risultati, quindi il secondo utente
    // vedrebbe quelli del primo. Si svuota la cache statica delle istanze.
    $instances = new ReflectionProperty('OpenPAObjectHandler', 'instances');
    $instances->setAccessible(true);
    $instances->setValue(null, []);
    $handler = OpenPAObjectHandler::instanceFromContentObject($page);

    return $handler->attribute('content_trasparenza')->attribute('live_rendering_blocks');
}

// Anonimo: nessuna eccezione, nessun errore mostrato.
eZUser::setCurrentlyLoggedInUser(eZUser::fetch((int)eZUser::anonymousId()), (int)eZUser::anonymousId());
try {
    $anonymous = liveRendering($page);
    check('anonimo: nessuna eccezione', true, true);
    $anonymousErrors = is_array($anonymous) ? $anonymous['errors'] : [];
    check('anonimo: nessun errore mostrato', [], $anonymousErrors);
} catch (\Throwable $e) {
    check('anonimo: nessuna eccezione', 'nessuna', $e->getMessage());
}

// Admin: l'errore compare al posto della tabella.
$admin = eZUser::fetchByName('admin');
eZUser::setCurrentlyLoggedInUser($admin, $admin->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);
try {
    $logged = liveRendering($page);
    check('loggato: nessuna eccezione', true, true);
    check('loggato: la pagina ha un errore da mostrare', true, is_array($logged) && count($logged['errors']) >= 1);
    $first = is_array($logged) ? ($logged['errors'][0] ?? []) : [];
    check('loggato: schema dell\'errore', 'art.13-op', $first['schema'] ?? null);
    check('loggato: il messaggio dice cosa manca', true, strpos($first['message'] ?? '', 'Tag non trovato') !== false);
} catch (\Throwable $e) {
    check('loggato: nessuna eccezione', 'nessuna', $e->getMessage());
}

echo "\n$PASSED controlli ok, $FAILED falliti\n";
exit($FAILED === 0 ? 0 : 1);
