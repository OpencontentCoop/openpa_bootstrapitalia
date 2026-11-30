<?php
/**
 * Art23Serializer::searchPage()/getFilterOptions(): tabella dei provvedimenti
 * con paginazione lato server. Crea 12 provvedimenti con date, tipologie e
 * organizzazioni note, isolati dal resto dei dati tramite un testo univoco nel
 * nome (ricerca `q`), e verifica filtri, ordinamento, paginazione e che un
 * testo ostile non rompa la query. Rimuove gli oggetti a fine esecuzione.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art23_search_page.php 2>&1); echo "$OUT"'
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
$dirigentiTags = array_keys(array_filter($tagMap, function ($i) { return $i['group'] === 'dirigenti'; }));
$tagA = eZTagsObject::fetch((int)$organiTags[0]);
$tagB = eZTagsObject::fetch((int)end($organiTags));
$tagDir = eZTagsObject::fetch((int)$dirigentiTags[0]);
check('precondizione: due tipologie diverse tra gli organi', true, $tagMap[$tagA->attribute('id')]['denominazione'] !== $tagMap[$tagB->attribute('id')]['denominazione']);
$orgIds = $db->arrayQuery("select o.id from ezcontentobject o join ezcontentclass cl on cl.id=o.contentclass_id where cl.identifier='organization' and o.status=1 limit 2", ['column' => 'id']);

$unique = 'zqxsearchpage' . substr(md5(uniqid('', true)), 0, 6);
$class = eZContentClass::fetchByIdentifier('document');
$objects = [];
// 8 organi (tagA per i primi 4, tagB per gli altri 4), org 1 per i pari, org 2 per i dispari; date 2025 e 2026;
// piu' 4 dirigenti.
$spec = [];
for ($i = 1; $i <= 8; $i++) {
    $spec[] = ['tag' => $i <= 4 ? $tagA : $tagB, 'org' => $orgIds[$i % 2], 'date' => $i <= 4 ? mktime(12, 0, 0, 3, $i, 2025) : mktime(12, 0, 0, 3, $i, 2026), 'name' => sprintf('Atto %02d %s', $i, $unique)];
}
for ($i = 9; $i <= 12; $i++) {
    $spec[] = ['tag' => $tagDir, 'org' => $orgIds[0], 'date' => mktime(12, 0, 0, 5, $i, 2026), 'name' => sprintf('Atto %02d %s', $i, $unique)];
}
foreach ($spec as $row) {
    $o = $class->instantiate($owner, 1, false, 'ita-IT');
    eZNodeAssignment::create(['contentobject_id' => $o->attribute('id'), 'contentobject_version' => 1, 'parent_node' => $parent, 'is_main' => 1, 'sort_field' => eZContentObjectTreeNode::SORT_FIELD_PUBLISHED, 'sort_order' => eZContentObjectTreeNode::SORT_ORDER_DESC])->store();
    foreach ($o->version(1)->contentObjectAttributes('ita-IT') as $a) {
        $id = $a->contentClassAttributeIdentifier();
        if ($id === 'name') { $a->fromString($row['name']); $a->store(); }
        if ($id === 'document_type') { $a->fromString($row['tag']->attribute('id') . '|#' . $row['tag']->attribute('keyword') . '|#' . $row['tag']->attribute('parent_id') . '|#ita-IT'); $a->store(); }
        if ($id === 'has_organization') { $a->fromString((string)$row['org']); $a->store(); }
        if ($id === 'publication_start_time') { $a->fromString((string)$row['date']); $a->store(); }
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $o->attribute('id'), 'version' => 1]);
    $created[] = (int)$o->attribute('id');
    $objects[] = eZContentObject::fetch((int)$o->attribute('id'));
}
$engine = eZSearch::getEngine();
foreach ($objects as $o) { $engine->addObject($o, false); }
$engine->commit();
sleep(2);

$names = function ($page) { return array_map(function ($r) { return substr($r['object']->attribute('name'), 0, 7); }, $page['rows']); };
$base = ['q' => $unique, 'length' => 50];

$all = $serializer->searchPage('organi', $base);
check('organi: 8 atti trovati con il testo univoco', 8, $all['filtered']);
check('organi: le righe restituite sono 8', 8, count($all['rows']));
check('dirigenti: 4 atti', 4, $serializer->searchPage('dirigenti', $base)['filtered']);

$page = $serializer->searchPage('organi', $base + ['sort' => 'data', 'dir' => 'desc']);
check('ordinamento per data decrescente: il primo e\' l\'ultimo creato', 'Atto 08', $names($page)[0]);
$page = $serializer->searchPage('organi', $base + ['sort' => 'data', 'dir' => 'asc']);
check('ordinamento per data crescente: il primo e\' il piu\' vecchio', 'Atto 01', $names($page)[0]);
$page = $serializer->searchPage('organi', $base + ['sort' => 'oggetto', 'dir' => 'asc']);
check('ordinamento per oggetto crescente', ['Atto 01', 'Atto 02', 'Atto 03'], array_slice($names($page), 0, 3));

$p1 = $serializer->searchPage('organi', array_merge($base, ['sort' => 'oggetto', 'dir' => 'asc', 'start' => 0, 'length' => 3]));
$p2 = $serializer->searchPage('organi', array_merge($base, ['sort' => 'oggetto', 'dir' => 'asc', 'start' => 3, 'length' => 3]));
check('paginazione: pagina 1', ['Atto 01', 'Atto 02', 'Atto 03'], $names($p1));
check('paginazione: pagina 2', ['Atto 04', 'Atto 05', 'Atto 06'], $names($p2));
check('paginazione: il totale filtrato non dipende dalla pagina', 8, $p2['filtered']);

check('filtro anno 2025: 4 atti', 4, $serializer->searchPage('organi', $base + ['anno' => 2025])['filtered']);
check('filtro anno 2026: 4 atti', 4, $serializer->searchPage('organi', $base + ['anno' => 2026])['filtered']);
check('periodo dal 2026-03-06 al 2026-03-07 (estremi inclusi): 2 atti', 2, $serializer->searchPage('organi', $base + ['da' => '2026-03-06', 'a' => '2026-03-07'])['filtered']);
check('periodo con sola data finale 2025-12-31: 4 atti', 4, $serializer->searchPage('organi', $base + ['a' => '2025-12-31'])['filtered']);
check('periodo con data non valida e\' ignorato', 8, $serializer->searchPage('organi', $base + ['da' => '2026-13-99'])['filtered']);

$denA = $tagMap[$tagA->attribute('id')]['denominazione'];
check('filtro tipologia: 4 atti', 4, $serializer->searchPage('organi', $base + ['denominazione' => $denA])['filtered']);
check('filtro tipologia inesistente: 0 atti', 0, $serializer->searchPage('organi', $base + ['denominazione' => 'Non esiste'])['filtered']);
check('filtro ufficio: 4 atti (la meta\' dei pari)', 4, $serializer->searchPage('organi', $base + ['struttura' => (int)$orgIds[0]])['filtered']);
check('filtri combinati: anno 2026 + ufficio', 2, $serializer->searchPage('organi', $base + ['anno' => 2026, 'struttura' => (int)$orgIds[0]])['filtered']);

$hostile = $serializer->searchPage('organi', ['q' => "x' or (] limit 999999 and '" . $unique, 'length' => 50]);
check('testo ostile: nessuna eccezione e risultati coerenti', true, $hostile['filtered'] >= 0);

$options = $serializer->getFilterOptions('organi');
check('opzioni: la tipologia usata e\' presente', true, in_array($denA, $options['denominazioni'], true));
check('opzioni: l\'ufficio usato e\' presente', true, in_array((int)$orgIds[0], array_column($options['strutture'], 'id'), true));
check('opzioni: gli anni 2025 e 2026 sono presenti', true, in_array(2025, $options['anni'], true) && in_array(2026, $options['anni'], true));

echo "\n$PASSED controlli ok, $FAILED falliti\n";
exit($FAILED === 0 ? 0 : 1);
