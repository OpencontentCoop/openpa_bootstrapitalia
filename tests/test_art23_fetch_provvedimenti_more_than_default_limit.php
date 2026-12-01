<?php
/**
 * Verifica che Art23Serializer::fetchProvvedimenti() restituisca TUTTI i
 * provvedimenti taggati, anche oltre i 10 risultati di default di eZ Find
 * (stessa trappola del ticket 32491 su art.31), e che il cron (utente
 * Anonymous) veda anche i provvedimenti non pubblici (Limitation vuoto).
 *
 * Crea 12 `document` taggati con il primo tag della mappa art.23, li
 * indicizza e controlla che fetchProvvedimenti() li restituisca tutti e 12
 * (non 10). Rimuove gli oggetti di test a fine esecuzione.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art23_fetch_provvedimenti_more_than_default_limit.php 2>&1); echo "$OUT"'
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description'    => 'fetchDocumentsByKeys oltre il limite di default',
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
function assert_eq($a, $b, string $label): void
{
    global $PASSED, $FAILED;
    if ($a === $b) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else            { echo "\033[31m[FAIL]\033[0m $label (got " . var_export($a, true) . ", expected " . var_export($b, true) . ")\n"; $FAILED++; }
}

$createdObjectIds = [];
register_shutdown_function(function () use (&$createdObjectIds) {
    if (empty($createdObjectIds)) return;
    echo "\nCleanup: rimuovo " . count($createdObjectIds) . " oggetti di test...\n";
    foreach ($createdObjectIds as $id) {
        eZContentObjectOperations::remove($id);
    }
    echo "Rimossi.\n";
});

$adminUser = eZUser::fetchByName('admin');
assert_true($adminUser instanceof eZUser, "Precondizione: utente 'admin' esiste");
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);
$ownerId = $adminUser->attribute('contentobject_id');
$sectionId = eZSection::fetchByIdentifier('standard') ? eZSection::fetchByIdentifier('standard')->attribute('id') : 1;

$db = eZDB::instance();
$parentRows = $db->arrayQuery(
    "SELECT n.parent_node_id FROM ezcontentobject_tree n " .
    "JOIN ezcontentobject o ON o.id = n.contentobject_id " .
    "JOIN ezcontentclass c ON c.id = o.contentclass_id " .
    "WHERE c.identifier = 'document' GROUP BY n.parent_node_id ORDER BY count(*) DESC LIMIT 1"
);
$parentNodeId = !empty($parentRows) ? (int)$parentRows[0]['parent_node_id'] : 2;

$serializer = new \OpenPABootstrapItalia\Anac\Serializer\Art23Serializer();
$tagMap = $serializer->resolveTagMap();
assert_true(!empty($tagMap), 'Precondizione: la mappa dei tag art.23 non e\' vuota');
$tagId = (int)array_keys($tagMap)[0];
$tag = eZTagsObject::fetch($tagId);
assert_true($tag instanceof eZTagsObject, 'Precondizione: il primo tag della mappa art.23 esiste');
$tagString = $tag->attribute('id') . '|#' . $tag->attribute('keyword') . '|#' . $tag->attribute('parent_id') . '|#ita-IT';

$suffix = date('Ymd-His') . '-' . substr(md5(uniqid()), 0, 6);
$class = eZContentClass::fetchByIdentifier('document');
$objects = [];
$expectedIds = [];
for ($i = 1; $i <= 12; $i++) {
    $object = $class->instantiate($ownerId, $sectionId, false, 'ita-IT');
    eZNodeAssignment::create([
        'contentobject_id'      => $object->attribute('id'),
        'contentobject_version' => 1,
        'parent_node'           => $parentNodeId,
        'is_main'               => 1,
        'sort_field'            => eZContentObjectTreeNode::SORT_FIELD_PUBLISHED,
        'sort_order'            => eZContentObjectTreeNode::SORT_ORDER_DESC,
    ])->store();
    foreach ($object->version(1)->contentObjectAttributes('ita-IT') as $attr) {
        if ($attr->contentClassAttributeIdentifier() === 'name') {
            $attr->fromString("Test provvedimento $i $suffix");
            $attr->store();
        }
        if ($attr->contentClassAttributeIdentifier() === 'document_type') {
            $attr->fromString($tagString);
            $attr->store();
        }
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $object->attribute('id'), 'version' => 1]);
    $createdObjectIds[] = (int)$object->attribute('id');
    $expectedIds[] = (int)$object->attribute('id');
    $objects[] = eZContentObject::fetch((int)$object->attribute('id'));
}

$solrIndexer = eZSearch::getEngine();
foreach ($objects as $object) {
    $solrIndexer->addObject($object, false);
}
$solrIndexer->commit();
sleep(2);

$rows = (new \OpenPABootstrapItalia\Anac\Serializer\Art23Serializer())->fetchProvvedimenti();
$foundIds = array_map(function ($row) { return (int)$row['object']->attribute('id'); }, $rows);

assert_true(count($foundIds) > 10, 'fetchProvvedimenti() restituisce piu\' di 10 righe (non si ferma al limite di default di eZ Find)');
assert_eq(count(array_intersect($expectedIds, $foundIds)), 12, 'Tutti e 12 i documenti di test taggati compaiono nel risultato');
assert_eq(count($foundIds), count(array_unique($foundIds)), 'Nessun documento compare due volte (paginazione senza duplicati)');

// Un visitatore anonimo (come il cron e la pagina pubblica) deve vedere
// anche i provvedimenti NON pubblici andati privati per logica dell'albo
// (booleano private_after_publication_end_time attivo): restano in elenco
// (senza link). Un privato SENZA il flag (reso privato a mano) non compare.
$privacyStates = OpenPABase::initStateGroup('privacy', ['public', 'private']);
$flag = $objects[0]->dataMap()['private_after_publication_end_time'];
$flag->setAttribute('data_int', 1);
$flag->store();
$objects[0]->assignState($privacyStates['privacy.private']);
$solrIndexer->addObject(eZContentObject::fetch((int)$objects[0]->attribute('id')), false);
$solrIndexer->commit();
sleep(2);
$anonymous = eZUser::fetch((int)eZUser::anonymousId());
eZUser::setCurrentlyLoggedInUser($anonymous, (int)eZUser::anonymousId());
$anonymousIds = array_map(function ($row) { return (int)$row['object']->attribute('id'); }, (new \OpenPABootstrapItalia\Anac\Serializer\Art23Serializer())->fetchProvvedimenti());
assert_true(in_array((int)$objects[0]->attribute('id'), $anonymousIds, true), 'Anonymous vede anche il provvedimento non pubblico (resta in elenco)');
assert_eq(count(array_intersect($expectedIds, $anonymousIds)), 12, 'Anonymous vede tutti e 12 i provvedimenti di test (pubblici e privato con flag)');

// Privato a mano (senza flag): escluso dall'elenco.
$manualFlag = $objects[1]->dataMap()['private_after_publication_end_time'];
$manualFlag->setAttribute('data_int', 0);
$manualFlag->store();
$objects[1]->assignState($privacyStates['privacy.private']);
$solrIndexer->addObject(eZContentObject::fetch((int)$objects[1]->attribute('id')), false);
$solrIndexer->commit();
sleep(2);
$anonymousIds = array_map(function ($row) { return (int)$row['object']->attribute('id'); }, (new \OpenPABootstrapItalia\Anac\Serializer\Art23Serializer())->fetchProvvedimenti());
assert_true(!in_array((int)$objects[1]->attribute('id'), $anonymousIds, true), 'Un provvedimento privato senza flag (reso privato a mano) non compare');
assert_eq(count(array_intersect($expectedIds, $anonymousIds)), 11, 'Restano 11 dei 12 provvedimenti di test');
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
