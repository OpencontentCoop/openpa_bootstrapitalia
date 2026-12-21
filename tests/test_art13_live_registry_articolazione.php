<?php
/**
 * `articolazione-uffici` nel registro delle tabelle live: ha un fornitore,
 * sostituisce la tabella dichiarativa delle `organization` e produce JSON valido.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art13_live_registry_articolazione.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['description' => 'live registry articolazione', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\LiveRenderingRegistry;

$PASSED = 0;
$FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) {
        $PASSED++;
        echo "[PASS] $label\n";
        return;
    }
    $FAILED++;
    echo "[FAIL] $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

eZINI::instance('openpa.ini')->setVariable('Trasparenza', 'EnableAnacLiveRendering', 'enabled');
check('fornitore registrato', true, LiveRenderingRegistry::hasProvider('articolazione-uffici'));
check('sostituisce la tabella dichiarativa delle organization', 'organization', LiveRenderingRegistry::REPLACES_CLASS_IDENTIFIER['articolazione-uffici'] ?? null);
$json = LiveRenderingRegistry::render('articolazione-uffici');
check('render restituisce JSON di righe', true, is_string($json) && is_array(json_decode($json, true)));
check('non e\' server-side', false, LiveRenderingRegistry::isServerSide('articolazione-uffici'));

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
