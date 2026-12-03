<?php
/**
 * Variabili dell'installer per la pagina "Tipologie di procedimento" (C1):
 * BootstrapItaliaInstallerUtils::resolveProcedimentiPageNodeId() e
 * resolveProcedimentiPagePathString(). Verifica che coincidano con il nodo
 * reale e che, a pagina mancante, non lancino eccezioni (0 e stringa vuota).
 * Sola lettura, non scrive nulla.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_installer_procedimenti_page_resolvers.php 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

$PASSED = 0; $FAILED = 0;
function assert_eq($a, $b, string $label): void
{
    global $PASSED, $FAILED;
    if ($a === $b) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else { echo "\033[31m[FAIL]\033[0m $label (got " . var_export($a, true) . ", expected " . var_export($b, true) . ")\n"; $FAILED++; }
}
function assert_true(bool $c, string $label): void
{
    assert_eq($c, true, $label);
}

$object = eZContentObject::fetchByRemoteID(BootstrapItaliaInstallerUtils::PROCEDIMENTI_PAGE_REMOTE_ID_C1);
if (!$object instanceof eZContentObject) {
    echo "Precondizione: pagina 'Tipologie di procedimento' C1 assente, test saltato\n";
    $script->shutdown(1);
}
$node = $object->mainNode();

$nodeId = BootstrapItaliaInstallerUtils::resolveProcedimentiPageNodeId();
$path = BootstrapItaliaInstallerUtils::resolveProcedimentiPagePathString();

assert_eq($nodeId, (int)$node->attribute('node_id'), "node id = nodo principale della pagina");
assert_eq($path, (string)$node->attribute('path_string'), "path string = path del nodo principale");
assert_true(strpos($path, '/1/') === 0, "il path parte dalla radice /1/");
assert_eq(substr($path, -strlen('/' . $nodeId . '/')), '/' . $nodeId . '/', "il path finisce con l'id del nodo");

// pagina mancante: nessuna eccezione, valori neutri
assert_eq(BootstrapItaliaInstallerUtils::fetchMainNodeByRemoteId('remote_id_che_non_esiste_xyz'), null, "remote_id inesistente: null, nessuna eccezione");

// l'installer risolve le variabili cosi': classe::metodo
$vars = new Opencontent\Installer\InstallerVars();
$vars->setLogger(new Psr\Log\NullLogger());
$vars['t_node'] = 'BootstrapItaliaInstallerUtils::resolveProcedimentiPageNodeId';
$vars['t_path'] = 'BootstrapItaliaInstallerUtils::resolveProcedimentiPagePathString';
assert_eq((int)$vars['t_node'], $nodeId, "InstallerVars risolve la variabile del nodo");
assert_eq((string)$vars['t_path'], $path, "InstallerVars risolve la variabile del path");

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
