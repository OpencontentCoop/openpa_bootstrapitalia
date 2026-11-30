<?php
/**
 * Verifica che Art31Serializer::fetchDocumentsByKeys() restituisca TUTTI i
 * documenti taggati, anche oltre i 10 risultati di default di eZ Find
 * (ticket Freshdesk #32491: 12 documenti OIV caricati, solo 10 visibili in
 * tabella e nell'export).
 *
 * Crea 12 `document` taggati "Relazione sul funzionamento complessivo del
 * Sistema di valutazione..." (key relazioneSistemaDiValutazione, ramo OIV),
 * li indicizza e controlla che fetchDocumentsByKeys() li restituisca tutti e
 * 12 (non 10). Rimuove gli oggetti di test a fine esecuzione.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art31_fetch_documents_more_than_default_limit.php 2>&1); echo "$OUT"'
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

$tag = eZTagsObject::fetchByRemoteID('anac_doctype_relaz_sist_valut');
assert_true($tag instanceof eZTagsObject, 'Precondizione: tag "Relazione sul funzionamento..." trovato per remote_id');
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
            $attr->fromString("Spike documento OIV $i $suffix");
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

$serializer = new \OpenPABootstrapItalia\Anac\Serializer\Art31Serializer();
$byKey = $serializer->fetchDocumentsByKeys([\OpenPABootstrapItalia\Anac\Serializer\Art31Serializer::KEY_RELAZIONE_SISTEMA_VALUTAZIONE]);
$found = $byKey[\OpenPABootstrapItalia\Anac\Serializer\Art31Serializer::KEY_RELAZIONE_SISTEMA_VALUTAZIONE];
$foundIds = array_map(function ($o) { return (int)$o->attribute('id'); }, $found);

assert_true(count($foundIds) > 10, 'fetchDocumentsByKeys() restituisce piu\' di 10 documenti (non si ferma al limite di default di eZ Find)');
assert_eq(count(array_intersect($expectedIds, $foundIds)), 12, 'Tutti e 12 i documenti di test taggati compaiono nel risultato');
assert_eq(count($foundIds), count(array_unique($foundIds)), 'Nessun documento compare due volte (paginazione senza duplicati)');

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
