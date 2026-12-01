<?php
/**
 * Provvedimenti art.23: un Documento NON pubblico resta in elenco (export e
 * tabella) solo se ha il booleano `private_after_publication_end_time` attivo
 * (andato privato per logica dell'albo, a fine pubblicazione). Un privato
 * senza il flag (reso privato a mano dal redattore) non va elencato; i
 * pubblici sono sempre elencati, con o senza flag.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art23_private_visibility.php 2>&1); echo "$OUT"'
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

$created = [];
register_shutdown_function(function () use (&$created) {
    foreach ($created as $id) { eZContentObjectOperations::remove($id); }
});

$admin = eZUser::fetchByName('admin');
eZUser::setCurrentlyLoggedInUser($admin, $admin->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);
$owner = $admin->attribute('contentobject_id');
$db = eZDB::instance();
$parent = (int)$db->arrayQuery("SELECT n.parent_node_id FROM ezcontentobject_tree n JOIN ezcontentobject o ON o.id = n.contentobject_id JOIN ezcontentclass c ON c.id = o.contentclass_id WHERE c.identifier = 'document' GROUP BY n.parent_node_id ORDER BY count(*) DESC LIMIT 1")[0]['parent_node_id'];

$serializer = new \OpenPABootstrapItalia\Anac\Serializer\Art23Serializer();
$tagMap = $serializer->resolveTagMap();
$organiTags = array_keys(array_filter($tagMap, function ($i) { return $i['group'] === 'organi'; }));
$tag = eZTagsObject::fetch((int)$organiTags[0]);
$states = OpenPABase::initStateGroup('privacy', ['public', 'private']);

$unique = 'zqxprivvis' . substr(md5(uniqid('', true)), 0, 6);
$class = eZContentClass::fetchByIdentifier('document');
// nome => [stato, flag]
$spec = [
    'A pubblico senza flag' => ['public', false],
    'B pubblico con flag' => ['public', true],
    'C privato con flag' => ['private', true],
    'D privato senza flag' => ['private', false],
];
$objects = [];
foreach ($spec as $name => $def) {
    $o = $class->instantiate($owner, 1, false, 'ita-IT');
    eZNodeAssignment::create(['contentobject_id' => $o->attribute('id'), 'contentobject_version' => 1, 'parent_node' => $parent, 'is_main' => 1, 'sort_field' => eZContentObjectTreeNode::SORT_FIELD_PUBLISHED, 'sort_order' => eZContentObjectTreeNode::SORT_ORDER_DESC])->store();
    foreach ($o->version(1)->contentObjectAttributes('ita-IT') as $a) {
        $id = $a->contentClassAttributeIdentifier();
        if ($id === 'name') { $a->fromString($name . ' ' . $unique); $a->store(); }
        if ($id === 'document_type') { $a->fromString($tag->attribute('id') . '|#' . $tag->attribute('keyword') . '|#' . $tag->attribute('parent_id') . '|#ita-IT'); $a->store(); }
        if ($id === 'private_after_publication_end_time') { $a->fromString($def[1] ? '1' : '0'); $a->store(); }
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $o->attribute('id'), 'version' => 1]);
    $created[] = (int)$o->attribute('id');
    $o = eZContentObject::fetch((int)$o->attribute('id'));
    $o->assignState($states['privacy.' . $def[0]]);
    $objects[] = $o;
}
$engine = eZSearch::getEngine();
foreach ($objects as $o) { $engine->addObject($o, false); }
$engine->commit();
sleep(2);

$found = function ($rows) use ($unique) {
    $names = [];
    foreach ($rows as $r) {
        $o = $r['object'];
        if ($o !== null && strpos($o->attribute('name'), $unique) !== false) { $names[] = substr($o->attribute('name'), 0, 1); }
    }
    sort($names);
    return $names;
};

$page = $serializer->searchPage('organi', ['q' => $unique, 'length' => 50]);
check('tabella: restano A, B, C (il privato senza flag D no)', ['A', 'B', 'C'], $found($page['rows']));
check('tabella: il conteggio filtrato e\' 3', 3, $page['filtered']);

$export = $serializer->fetchProvvedimentiPerExport();
$csv = $serializer->toCsvOrganiConAllegati($export);
check('export: i tre atti compaiono nel CSV', 3, substr_count($csv, $unique));
check('export: il privato senza flag non compare', false, strpos($csv, 'D privato senza flag') !== false);
check('export: il privato con flag compare (senza link)', true, strpos($csv, 'C privato con flag') !== false);

echo "\n$PASSED controlli ok, $FAILED falliti\n";
exit($FAILED === 0 ? 0 : 1);
