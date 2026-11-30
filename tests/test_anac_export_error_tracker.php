<?php
/**
 * ExportErrorTracker: registra l'ultimo errore di export per schema (visibile
 * ai redattori nel banner della pagina di trasparenza), lo sovrascrive a ogni
 * nuovo errore e lo cancella dopo una pubblicazione riuscita.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_export_error_tracker.php 2>&1); echo "$OUT"'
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

$schema = 'art.test-' . substr(md5(uniqid()), 0, 8);
$tracker = new \OpenPABootstrapItalia\Anac\ExportErrorTracker($schema);

check('nessun errore all\'inizio', null, $tracker->getError());

$tracker->recordError('Primo errore');
$error = $tracker->getError();
check('errore registrato: messaggio', 'Primo errore', $error['message'] ?? null);
check('errore registrato: data di oggi', date('d/m/Y'), $error['date'] ?? null);

$tracker->recordError('Secondo errore');
check('un nuovo errore sovrascrive il precedente', 'Secondo errore', $tracker->getError()['message'] ?? null);

$other = new \OpenPABootstrapItalia\Anac\ExportErrorTracker($schema . '-altro');
check('un altro schema non e\' toccato', null, $other->getError());

$tracker->clear();
check('clear() cancella l\'errore', null, $tracker->getError());
$tracker->clear();
check('clear() senza errore non fa danni', null, $tracker->getError());

echo "\n$PASSED controlli ok, $FAILED falliti\n";
exit($FAILED === 0 ? 0 : 1);
