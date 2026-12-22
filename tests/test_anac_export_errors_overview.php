<?php
/**
 * ExportErrorsOverview: elenco e conteggio degli errori di export di tutti gli
 * schemi (bottone con pallino rosso nella toolbar dei redattori), e chi puo'
 * vederlo (solo i ruoli Editor Trasparenza e Editor Struttura Amministrazione
 * trasparente) e chi ha accesso completo (amministratori).
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_export_errors_overview.php 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\ExportErrorsOverview;
use OpenPABootstrapItalia\Anac\ExportErrorTracker;

$PASSED = 0; $FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) { $PASSED++; echo "[PASS] $label\n"; return; }
    $FAILED++;
    echo "[FAIL] $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

$suffix = substr(md5(uniqid()), 0, 8);
$schemaA = 'art.test-a-' . $suffix;
$schemaB = 'art.test-b-' . $suffix;
$trackerA = new ExportErrorTracker($schemaA);
$trackerB = new ExportErrorTracker($schemaB);

// Conteggio: uno schema con un errore = 1, indipendentemente da quante righe cita il messaggio
$before = ExportErrorsOverview::count();
$trackerA->recordError('Riga 3: data non valida. Riga 9: data non valida.');
check('un errore in piu\' aumenta il conteggio di 1', $before + 1, ExportErrorsOverview::count());
$trackerB->recordError('Manca il codice fiscale dell\'ente');
check('due schemi con errore: +2', $before + 2, ExportErrorsOverview::count());
$trackerA->recordError('Nuovo messaggio');
check('un nuovo errore sullo stesso schema lo sovrascrive: conteggio invariato', $before + 2, ExportErrorsOverview::count());

// Elenco
$byId = [];
foreach (ExportErrorsOverview::fetchAll() as $item) {
    $byId[$item['schema']] = $item;
}
check('l\'elenco contiene lo schema A', true, isset($byId[$schemaA]));
check('messaggio dell\'ultimo errore', 'Nuovo messaggio', $byId[$schemaA]['message'] ?? null);
check('data dell\'ultimo tentativo', date('d/m/Y'), $byId[$schemaA]['date'] ?? null);
check('uno schema senza etichetta mostra l\'identificativo', $schemaA, $byId[$schemaA]['label'] ?? null);
check('uno schema non collegato a nessuna pagina non ha link', null, array_key_exists('pageUrl', $byId[$schemaA]) ? $byId[$schemaA]['pageUrl'] : 'assente');
check('lo stesso elenco ha tanti elementi quanti il conteggio', ExportErrorsOverview::count(), count(ExportErrorsOverview::fetchAll()));

$trackerA->clear();
check('clear() toglie lo schema dall\'elenco', false, array_key_exists($schemaA, array_column(ExportErrorsOverview::fetchAll(), null, 'schema')));
check('clear() riduce il conteggio', $before + 1, ExportErrorsOverview::count());
$trackerB->clear();
check('a fine prova il conteggio e\' quello iniziale', $before, ExportErrorsOverview::count());

// Chi puo' vederlo: logica pura sui nomi dei ruoli
$allowed = ['Editor Trasparenza', 'Editor Struttura Amministrazione trasparente'];
check('Editor Trasparenza vede il bottone', true, ExportErrorsOverview::hasAllowedRole(['Anonymous', 'Editor Trasparenza'], $allowed));
check('Editor Struttura vede il bottone', true, ExportErrorsOverview::hasAllowedRole(['Editor Struttura Amministrazione trasparente'], $allowed));
check('un altro editor non lo vede', false, ExportErrorsOverview::hasAllowedRole(['Editor', 'Anonymous'], $allowed));
check('nessun ruolo: non lo vede', false, ExportErrorsOverview::hasAllowedRole([], $allowed));
check('confronto esatto sul nome (non per prefisso)', false, ExportErrorsOverview::hasAllowedRole(['Editor Trasparenza Documenti su nodi dataset degli Schemi ANAC opzionali'], $allowed));
check('elenco dei ruoli ammessi vuoto: nessuno lo vede', false, ExportErrorsOverview::hasAllowedRole(['Editor Trasparenza'], []));

// Utenti reali: l'anonimo non lo vede, l'amministratore (accesso completo) si
$anonymous = eZUser::fetch(eZUser::anonymousId());
check('l\'utente anonimo non lo vede', false, ExportErrorsOverview::canView($anonymous));
check('nessun utente: non lo vede', false, ExportErrorsOverview::canView(null));
$admin = eZUser::fetch(14);
check('l\'amministratore (accesso completo) lo vede', true, ExportErrorsOverview::canView($admin));

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
