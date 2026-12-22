<?php
/**
 * `$openpa.content_trasparenza.last_update`: la data "Ultimo aggiornamento" di
 * una pagina di trasparenza, con oggetti veri e le operazioni vere dei redattori
 * (pubblicare, modificare, cancellare, nascondere, spostare).
 *
 * Regola sotto prova (ObjectHandlerServiceContentTrasparenza::getChildrenModified()):
 * - pagina foglia: si muove per ogni evento sotto di lei (modified_subnode di eZ);
 * - pagina con sottopagine: le sottopagine sono indipendenti, non la spostano;
 * - mai 0 se la pagina esiste.
 * Prima di ogni evento le date della pagina vengono riportate a un valore vecchio
 * noto ($OLD), cosi' "si e' mosso" significa "e' maggiore di $OLD".
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_trasparenza_last_update_service.php 2>&1); echo "$OUT"'
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
ini_set('memory_limit', '1024M');
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description' => 'last_update di content_trasparenza',
    'use-session' => false,
    'use-modules' => true,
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
function assert_eq($actual, $expected, string $label): void
{
    global $PASSED, $FAILED;
    if ($actual === $expected) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else { echo "\033[31m[FAIL]\033[0m $label (ottenuto " . var_export($actual, true) . ", atteso " . var_export($expected, true) . ")\n"; $FAILED++; }
}
function info(string $message): void
{
    echo "\033[33m[INFO]\033[0m $message\n";
}

$createdObjectIds = [];
register_shutdown_function(function () use (&$createdObjectIds) {
    if (empty($createdObjectIds)) return;
    echo "\nCleanup: rimuovo " . count($createdObjectIds) . " oggetti di test...\n";
    foreach (array_reverse($createdObjectIds) as $id) {
        if (eZContentObject::fetch($id) instanceof eZContentObject) {
            eZContentObjectOperations::remove($id);
        }
    }
    echo "Rimossi.\n";
});

$adminUser = eZUser::fetchByName('admin');
assert_true($adminUser instanceof eZUser, "Precondizione: utente 'admin' esiste");
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);
$ownerId = $adminUser->attribute('contentobject_id');
$section = eZSection::fetchByIdentifier('standard');
$sectionId = $section ? $section->attribute('id') : 1;
$db = eZDB::instance();

/** Crea e pubblica un oggetto sotto $parentNodeId, con il nome indicato. */
function makeObject(string $classIdentifier, string $name, int $parentNodeId): eZContentObject
{
    global $ownerId, $sectionId, $createdObjectIds;
    $class = eZContentClass::fetchByIdentifier($classIdentifier);
    $object = $class->instantiate($ownerId, $sectionId, false, 'ita-IT');
    eZNodeAssignment::create([
        'contentobject_id' => $object->attribute('id'),
        'contentobject_version' => 1,
        'parent_node' => $parentNodeId,
        'is_main' => 1,
        'sort_field' => eZContentObjectTreeNode::SORT_FIELD_PUBLISHED,
        'sort_order' => eZContentObjectTreeNode::SORT_ORDER_DESC,
    ])->store();
    foreach ($object->version(1)->contentObjectAttributes('ita-IT') as $attr) {
        $identifier = $attr->contentClassAttributeIdentifier();
        if ($identifier === 'name' || $identifier === 'title') {
            $attr->fromString($name);
            $attr->store();
        }
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $object->attribute('id'), 'version' => 1]);
    $createdObjectIds[] = (int)$object->attribute('id');

    return eZContentObject::fetch((int)$object->attribute('id'));
}

function mainNodeId(eZContentObject $object): int
{
    return (int)eZContentObject::fetch((int)$object->attribute('id'))->attribute('main_node_id');
}

/** Riporta a $ts le date della pagina (oggetto e nodo) e dei suoi figli diretti. */
function setOld(eZContentObject $page, int $ts, bool $children = true): void
{
    $db = eZDB::instance();
    $nodeId = mainNodeId($page);
    $db->query('UPDATE ezcontentobject_tree SET modified_subnode = ' . $ts . ' WHERE node_id = ' . $nodeId);
    $db->query('UPDATE ezcontentobject SET modified = ' . $ts . ' WHERE id = ' . (int)$page->attribute('id'));
    if ($children) {
        $db->query('UPDATE ezcontentobject SET modified = ' . $ts . ' WHERE id IN (SELECT contentobject_id FROM ezcontentobject_tree WHERE parent_node_id = ' . $nodeId . ')');
    }
}

function lastUpdate(eZContentObject $page): int
{
    // Le date si cambiano anche con SQL diretto: si svuota la cache in memoria di eZ
    // (oggetti gia' letti) e si usa un handler nuovo, che memorizza i risultati.
    eZContentObject::clearCache();
    $instances = new ReflectionProperty('OpenPAObjectHandler', 'instances');
    $instances->setAccessible(true);
    $instances->setValue(null, []);
    $handler = OpenPAObjectHandler::instanceFromContentObject(eZContentObject::fetch((int)$page->attribute('id')));

    return (int)$handler->attribute('content_trasparenza')->attribute('last_update');
}

$OLD = time() - 100000;
$suffix = date('His') . '-' . substr(md5(uniqid()), 0, 6);
$home = 2;

// =====================================================================
// 1. Pagina foglia: ogni evento sotto di lei sposta la data
// =====================================================================
echo "\n== Pagina foglia ==\n";
$leaf = makeObject('pagina_trasparenza', "Test foglia $suffix", $home);
$leafNode = mainNodeId($leaf);
assert_true(lastUpdate($leaf) > 0, 'Pagina senza contenuti: la data non e\' mai 0');
setOld($leaf, $OLD);
assert_eq(lastUpdate($leaf), $OLD, 'Pagina senza figli e senza altre fonti: la data e\' quella della pagina');

setOld($leaf, $OLD);
$doc = makeObject('document', "Test doc $suffix", $leafNode);
assert_true(lastUpdate($leaf) > $OLD, 'Un nuovo figlio sposta la data');

setOld($leaf, $OLD);
$version = $doc->createNewVersion(false, true, 'ita-IT');
foreach ($version->contentObjectAttributes('ita-IT') as $attr) {
    if ($attr->contentClassAttributeIdentifier() === 'name') {
        $attr->fromString("Test doc modificato $suffix");
        $attr->store();
    }
}
eZOperationHandler::execute('content', 'publish', ['object_id' => $doc->attribute('id'), 'version' => $version->attribute('version')]);
assert_true(lastUpdate($leaf) > $OLD, 'La modifica di un figlio sposta la data');

setOld($leaf, $OLD);
$docNode = eZContentObjectTreeNode::fetch(mainNodeId($doc));
eZContentObjectTreeNode::hideSubTree($docNode);
assert_true(lastUpdate($leaf) > $OLD, 'Nascondere un figlio sposta la data');

setOld($leaf, $OLD);
eZContentObjectTreeNode::unhideSubTree(eZContentObjectTreeNode::fetch(mainNodeId($doc)));
assert_true(lastUpdate($leaf) > $OLD, 'Rendere di nuovo visibile un figlio sposta la data');

// Spostamento: fuori dalla pagina (nuovo padre) e di nuovo dentro
$other = makeObject('pagina_trasparenza', "Test altra foglia $suffix", $home);
setOld($leaf, $OLD);
setOld($other, $OLD);
eZContentObjectTreeNodeOperations::move(mainNodeId($doc), mainNodeId($other));
assert_true(lastUpdate($other) > $OLD, 'Spostare un contenuto dentro una pagina: la nuova pagina si muove');
$oldParentMoved = lastUpdate($leaf) > $OLD;
assert_true($oldParentMoved, 'Spostare un contenuto fuori da una pagina: la vecchia pagina si muove');
setOld($leaf, $OLD);
setOld($other, $OLD);
eZContentObjectTreeNodeOperations::move(mainNodeId($doc), $leafNode);
assert_true(lastUpdate($leaf) > $OLD, 'Riportare il contenuto nella pagina la sposta');
assert_true(lastUpdate($other) > $OLD, 'Riportare il contenuto fuori dalla vecchia pagina la sposta');

// Cancellazione (come fa il redattore: nodo e sottoalbero)
setOld($leaf, $OLD);
eZContentObjectTreeNode::removeSubtrees([mainNodeId($doc)], false);
assert_true(lastUpdate($leaf) > $OLD, 'Cancellare un figlio sposta la data');

// Cancellare l'ultimo figlio rimasto: la data non resta a 0 ne' nel passato
setOld($leaf, $OLD);
$only = makeObject('document', "Test ultimo $suffix", $leafNode);
setOld($leaf, $OLD);
eZContentObjectTreeNode::removeSubtrees([mainNodeId($only)], false);
assert_true(lastUpdate($leaf) > $OLD, 'Cancellare l\'ultimo figlio rimasto: la data si sposta e non e\' 0');

// =====================================================================
// 2. Sezione con sottopagine: le sottopagine sono indipendenti
// =====================================================================
echo "\n== Sezione con sottopagine ==\n";
$sec = makeObject('pagina_trasparenza', "Test sezione $suffix", $home);
$secNode = mainNodeId($sec);
$sub = makeObject('pagina_trasparenza', "Test sottopagina $suffix", $secNode);
$subNode = mainNodeId($sub);
$secDoc = makeObject('document', "Test doc sezione $suffix", $secNode);
setOld($sec, $OLD);
setOld($sub, $OLD);
assert_eq(lastUpdate($sec), $OLD, 'Sezione ferma: data = quella dei suoi contenuti propri');

$subDoc = makeObject('document', "Test doc sottopagina $suffix", $subNode);
assert_eq(lastUpdate($sec), $OLD, 'Pubblicare in una sottopagina NON sposta la sezione');
assert_true(lastUpdate($sub) > $OLD, 'Pubblicare in una sottopagina sposta la sottopagina');

setOld($sec, $OLD);
$secDoc2 = makeObject('document', "Test doc sezione 2 $suffix", $secNode);
assert_true(lastUpdate($sec) > $OLD, 'Pubblicare un contenuto direttamente nella sezione la sposta');

setOld($sec, $OLD);
$version = $secDoc->createNewVersion(false, true, 'ita-IT');
eZOperationHandler::execute('content', 'publish', ['object_id' => $secDoc->attribute('id'), 'version' => $version->attribute('version')]);
assert_true(lastUpdate($sec) > $OLD, 'Modificare un contenuto della sezione la sposta');

// Sezione con sottopagine: un figlio diretto che sparisce (cancellato, nascosto, spostato) sposta la data
$removable = makeObject('document', "Test figlio da togliere $suffix", $secNode);
setOld($sec, $OLD);
setOld($sub, $OLD);
eZContentObjectTreeNode::hideSubTree(eZContentObjectTreeNode::fetch(mainNodeId($removable)));
assert_true(lastUpdate($sec) > $OLD, 'Sezione con sottopagine: nascondere un figlio diretto sposta la data');
setOld($sec, $OLD);
setOld($sub, $OLD);
eZContentObjectTreeNode::unhideSubTree(eZContentObjectTreeNode::fetch(mainNodeId($removable)));
setOld($sec, $OLD);
setOld($sub, $OLD);
eZContentObjectTreeNodeOperations::move(mainNodeId($removable), $home);
assert_true(lastUpdate($sec) > $OLD, 'Sezione con sottopagine: spostare fuori un figlio diretto sposta la data');
$removable2 = makeObject('document', "Test figlio da cancellare $suffix", $secNode);
setOld($sec, $OLD);
setOld($sub, $OLD);
eZContentObjectTreeNode::removeSubtrees([mainNodeId($removable2)], false);
assert_true(lastUpdate($sec) > $OLD, 'Sezione con sottopagine: cancellare un figlio diretto sposta la data');
// ...ma un evento in una sottopagina, dopo, non deve fare scendere ne' muovere cio' che e' gia' stato visto
setOld($sec, $OLD);
setOld($sub, $OLD);
makeObject('document', "Test doc sottopagina bis $suffix", $subNode);
assert_eq(lastUpdate($sec), $OLD, 'Sezione con sottopagine: un evento nella sottopagina continua a non spostarla');

// Sezione con sole sottopagine: mostra la data della propria pagina
$only = makeObject('pagina_trasparenza', "Test solo sottopagine $suffix", $home);
$onlySub = makeObject('pagina_trasparenza', "Test sottopagina unica $suffix", mainNodeId($only));
setOld($only, $OLD);
setOld($onlySub, $OLD);
assert_eq(lastUpdate($only), $OLD, 'Sezione con sole sottopagine: la data della propria pagina');
makeObject('document', "Test doc nipote $suffix", mainNodeId($onlySub));
assert_eq(lastUpdate($only), $OLD, 'Sezione con sole sottopagine: un contenuto nella sottopagina non la sposta');

// Modificare la sezione stessa
setOld($only, $OLD);
$version = $only->createNewVersion(false, true, 'ita-IT');
eZOperationHandler::execute('content', 'publish', ['object_id' => $only->attribute('id'), 'version' => $version->attribute('version')]);
assert_true(lastUpdate($only) > $OLD, 'Modificare la pagina stessa sposta la data');

// =====================================================================
// 2b. Tabella dichiarativa (campo `fields`) con contenuti presi da un'altra parte del sito
// =====================================================================
echo "\n== Tabella dichiarativa (fields) ==\n";
$table = makeObject('pagina_trasparenza', "Test tabella $suffix", $home);
$marker = "ZZ-prova-tabella-$suffix";
foreach ($table->version(1)->contentObjectAttributes('ita-IT') as $attr) {
    if ($attr->contentClassAttributeIdentifier() === 'fields') {
        $attr->fromString("parent:2|filters:name = '$marker'|document|name|9");
        $attr->store();
    }
}
$tableVersion = $table->createNewVersion(false, true, 'ita-IT');
foreach ($tableVersion->contentObjectAttributes('ita-IT') as $attr) {
    if ($attr->contentClassAttributeIdentifier() === 'fields') {
        $attr->fromString("parent:2|filters:name = '$marker'|document|name|9");
        $attr->store();
    }
}
eZOperationHandler::execute('content', 'publish', ['object_id' => $table->attribute('id'), 'version' => $tableVersion->attribute('version')]);
$solrEngine = eZSearch::getEngine();
setOld($table, $OLD);
$other = makeObject('document', "Altro documento $suffix", $home);
$solrEngine->addObject(eZContentObject::fetch((int)$other->attribute('id')), false);
$solrEngine->commit();
assert_eq(lastUpdate($table), $OLD, 'Tabella dichiarativa: un documento che la tabella non mostra non sposta la data');
$shown = makeObject('document', $marker, $home);
$solrEngine->addObject(eZContentObject::fetch((int)$shown->attribute('id')), false);
$solrEngine->commit();
assert_true(lastUpdate($table) > $OLD, 'Tabella dichiarativa: un contenuto preso da un\'altra parte del sito sposta la data');

// =====================================================================
// 3. Pagina senza data di sottoalbero (nuova, modified_subnode = 0)
// =====================================================================
echo "\n== Casi limite ==\n";
$fresh = makeObject('pagina_trasparenza', "Test nuova $suffix", $home);
$db->query('UPDATE ezcontentobject_tree SET modified_subnode = 0 WHERE node_id = ' . mainNodeId($fresh));
$db->query('UPDATE ezcontentobject SET modified = ' . ($OLD + 5) . ' WHERE id = ' . (int)$fresh->attribute('id'));
assert_eq(lastUpdate($fresh), $OLD + 5, 'modified_subnode = 0: si usa la data di modifica della pagina');

// Un oggetto che non e' una pagina di trasparenza non ha la data
$notPage = makeObject('document', "Test non pagina $suffix", $home);
assert_eq(lastUpdate($notPage), 0, 'Un contenuto che non e\' una pagina di trasparenza: 0');

// Costo: indipendente dal numero di figli (la pagina piu' grande di questo sito)
$biggest = $db->arrayQuery(
    "SELECT t.node_id, count(c.node_id) n FROM ezcontentobject_tree t JOIN ezcontentobject o ON o.id = t.contentobject_id " .
    "JOIN ezcontentclass cl ON cl.id = o.contentclass_id AND cl.version = 0 AND cl.identifier = 'pagina_trasparenza' " .
    "JOIN ezcontentobject_tree c ON c.parent_node_id = t.node_id GROUP BY t.node_id ORDER BY n DESC LIMIT 1"
);
if (!empty($biggest)) {
    $bigObject = eZContentObjectTreeNode::fetch((int)$biggest[0]['node_id'])->attribute('object');
    lastUpdate($bigObject); // scalda cache e autoload
    $start = microtime(true);
    for ($i = 0; $i < 10; $i++) {
        lastUpdate($bigObject);
    }
    $ms = (microtime(true) - $start) * 100;
    info(sprintf('Pagina con %d figli: last_update in media %.1f ms', $biggest[0]['n'], $ms));
    assert_true($ms < 100, 'La lettura della data su una pagina con molti figli resta sotto i 100 ms');
}

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown();
exit($FAILED === 0 ? 0 : 1);
