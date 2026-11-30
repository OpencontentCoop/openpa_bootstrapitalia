<?php
/**
 * Verifica OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects()
 * (lettura completa a blocchi, senza il limite di 10 risultati di default di
 * eZ Find - ticket Freshdesk #32491).
 *
 * Crea 25 `document` taggati (tag "Relazione sul funzionamento..." dell'art.31)
 * e controlla, con diverse dimensioni di blocco:
 * 1. blocco da 10 (3 blocchi, ultimo parziale): tutti e 25, senza duplicati;
 * 2. blocco da 25 (confine esatto: un solo blocco pieno): tutti e 25;
 * 3. blocco da 1000 (un solo blocco, non pieno): tutti e 25;
 * 4. blocco da 1 (25 blocchi): tutti e 25, senza duplicati;
 * 5. query senza risultati: array vuoto, nessun errore;
 * 6. `limit 3` scritto nella query viene ignorato (non tronca il risultato).
 * Rimuove gli oggetti di test a fine esecuzione.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_solr_query_reader.php 2>&1); echo "$OUT"'
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description'    => 'SolrQueryReader test',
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
assert_true($tag instanceof eZTagsObject, 'Precondizione: tag di test trovato per remote_id');
$tagId = (int)$tag->attribute('id');
$tagString = $tagId . '|#' . $tag->attribute('keyword') . '|#' . $tag->attribute('parent_id') . '|#ita-IT';

$suffix = date('Ymd-His') . '-' . substr(md5(uniqid()), 0, 6);
$class = eZContentClass::fetchByIdentifier('document');
$objects = [];
$expectedIds = [];
for ($i = 1; $i <= 25; $i++) {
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
            $attr->fromString("Spike reader $i $suffix");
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

$query = 'classes [document] and raw[subattr_document_type___tag_ids____si] in [' . $tagId . ']';
$ids = function (array $found): array {
    return array_map(function ($o) { return (int)$o->attribute('id'); }, $found);
};

foreach ([10 => 'blocco da 10 (3 blocchi, ultimo parziale)', 25 => 'blocco da 25 (confine esatto)', 1000 => 'blocco da 1000 (un solo blocco non pieno)', 1 => 'blocco da 1 (25 blocchi)'] as $pageSize => $label) {
    $found = $ids(\OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects($query, $pageSize));
    assert_eq(count(array_intersect($expectedIds, $found)), 25, "$label: tutti e 25 i documenti di test presenti");
    assert_eq(count($found), count(array_unique($found)), "$label: nessun duplicato");
}

$foundDefault = $ids(\OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects($query));
assert_eq(count(array_intersect($expectedIds, $foundDefault)), 25, 'dimensione di default: tutti e 25 presenti');

$empty = \OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects('classes [document] and raw[subattr_document_type___tag_ids____si] in [999999999]');
assert_eq($empty, [], 'query senza risultati: array vuoto');

$withLimit = $ids(\OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects($query . ' limit 3', 10));
assert_eq(count(array_intersect($expectedIds, $withLimit)), 25, '`limit 3` scritto nella query viene ignorato: tutti e 25 presenti');

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
