<?php
/**
 * PageProcedimentiProvider: righe della tabella pubblica "Tipologie di procedimento" (art.35).
 * Crea un procedimento di prova sotto la pagina (e un ufficio), lo legge dal fornitore e lo rimuove.
 * Verifica anche che un testo con HTML/apici esca sempre come JSON sicuro (JSON_HEX_*), mai come markup.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_page_procedimenti_provider.php 2>&1); echo "$OUT"'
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
    if ($expected === $actual) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; return; }
    echo "\033[31m[FAIL]\033[0m $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n"; $FAILED++;
}

$created = [];
register_shutdown_function(function () use (&$created) {
    foreach (array_reverse($created) as $id) { eZContentObjectOperations::remove($id); }
    echo "\nCleanup: rimossi " . count($created) . " oggetti di prova\n";
});

$adminUser = eZUser::fetchByName('admin');
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);
$ownerId = (int)$adminUser->attribute('contentobject_id');
$sectionId = eZSection::fetchByIdentifier('standard') ? (int)eZSection::fetchByIdentifier('standard')->attribute('id') : 1;

$pageObject = eZContentObject::fetchByRemoteID(BootstrapItaliaInstallerUtils::PROCEDIMENTI_PAGE_REMOTE_ID_C1);
if (!$pageObject instanceof eZContentObject || !eZContentClass::fetchByIdentifier('administrative_procedure')) {
    echo "Precondizione: pagina Tipologie di procedimento (C1) o classe administrative_procedure assenti, test saltato\n";
    $script->shutdown(1);
}
$pageNodeId = (int)$pageObject->attribute('main_node_id');

function make($classIdentifier, array $attributes, $parentNodeId)
{
    global $ownerId, $sectionId, $created;
    $class = eZContentClass::fetchByIdentifier($classIdentifier);
    $object = $class->instantiate($ownerId, $sectionId, false, 'ita-IT');
    eZNodeAssignment::create([
        'contentobject_id' => $object->attribute('id'), 'contentobject_version' => 1, 'parent_node' => $parentNodeId, 'is_main' => 1,
        'sort_field' => eZContentObjectTreeNode::SORT_FIELD_PUBLISHED, 'sort_order' => eZContentObjectTreeNode::SORT_ORDER_DESC,
    ])->store();
    foreach ($object->version(1)->contentObjectAttributes('ita-IT') as $attr) {
        $id = $attr->contentClassAttributeIdentifier();
        if (array_key_exists($id, $attributes)) { $attr->fromString((string)$attributes[$id]); $attr->store(); }
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $object->attribute('id'), 'version' => 1]);
    $created[] = (int)$object->attribute('id');
    return eZContentObject::fetch((int)$object->attribute('id'));
}
$orgParent = (int)eZDB::instance()->arrayQuery("SELECT n.parent_node_id FROM ezcontentobject_tree n JOIN ezcontentobject o ON o.id = n.contentobject_id JOIN ezcontentclass c ON c.id = o.contentclass_id WHERE c.identifier = 'organization' LIMIT 1")[0]['parent_node_id'];

$suffix = substr(md5(uniqid('', true)), 0, 6);
$xml = function ($text) {
    return '<?xml version="1.0" encoding="utf-8"?><section xmlns:image="http://ez.no/namespaces/ezpublish3/image/" xmlns:xhtml="http://ez.no/namespaces/ezpublish3/xhtml/" xmlns:custom="http://ez.no/namespaces/ezpublish3/custom/"><paragraph>' . $text . '</paragraph></section>';
};
$office = make('organization', ['legal_name' => "Ufficio tabella $suffix"], $orgParent);
$unit = make('organization', ['legal_name' => "Unita prova $suffix"], $orgParent);
$title = "ZZ <b>\"procedimento\"</b> d'ufficio & co $suffix";
make('administrative_procedure', [
    'title' => $title, 'procedure_type' => 'Tipologia <script>x</script>', 'description' => $xml('Descrizione con <emphasize>enfasi</emphasize>'),
    'responsible_office' => $office->attribute('id'), 'completion_term' => '45 giorni', 'service_activation_time' => 'Dal 2028',
    'legal_references' => 'Art. 5 <b>legge</b>', 'organizational_unit' => $unit->attribute('id'), 'information_access' => 'Sportello', 'legal_remedies' => 'TAR',
    'substitute_declaration' => '1', 'tacit_consent' => '0', 'online_payments' => 'javascript:alert(1)',
], $pageNodeId);

$json = (new \OpenPABootstrapItalia\Anac\PageProcedimentiProvider())->getProcedimentiRowsJson();
check('il JSON non contiene < o > grezzi', false, strpos($json, '<') !== false || strpos($json, '>') !== false);
$rows = json_decode($json, true);
$mine = array_values(array_filter($rows, function ($r) use ($suffix) { return strpos($r['denominazione'], $suffix) !== false; }));
check('il procedimento di prova e\' nelle righe', 1, count($mine));
$r = $mine[0];
check('denominazione: testo, non markup (HTML e apici restano caratteri)', $title, $r['denominazione']);
check('tipologia: testo con tag come testo', 'Tipologia <script>x</script>', $r['tipologia']);
check('descrizione: testo semplice da ezxmltext', 'Descrizione con enfasi', $r['descrizione']);
check('ufficio e termine', ["Ufficio tabella $suffix", '45 giorni'], [$r['ufficio'], $r['termine']]);
check('servizio: solo tempi di attivazione, nessun link', ['Dal 2028', ''], [$r['servizio'], $r['servizioUrl']]);
check('url: pagina di dettaglio del procedimento (percorso relativo)', true, strpos($r['url'], '/') === 0 && strpos($r['url'], 'Tipologie-di-procedimento') !== false);
check('riferimenti e unita: testo', ['Art. 5 <b>legge</b>', "Unita prova $suffix"], [$r['riferimenti'], $r['unita']]);
check('accesso e tutela', ['Sportello', 'TAR'], [$r['accesso'], $r['tutela']]);
check('caselle: Si/No (spuntata, non spuntata)', [true, true], [in_array($r['dichiarazione'], ['Sì', 'Yes'], true), in_array($r['silenzio'], ['No'], true)]);
check('pagamenti: javascript: resta testo, mai link', ['javascript:alert(1)', ''], [$r['pagamenti'], $r['pagamentiUrl']]);
check('uffici non valorizzati: vuoti', ['', '', ''], [$r['ufficioCompetente'], $r['ufficioIstanze'], $r['titolare']]);
check('chiavi della riga: una per ogni campo', ['url', 'tipologia', 'denominazione', 'descrizione', 'riferimenti', 'unita', 'ufficio', 'ufficioCompetente', 'ufficioIstanze', 'accesso', 'termine', 'dichiarazione', 'silenzio', 'tutela', 'servizio', 'servizioUrl', 'pagamenti', 'pagamentiUrl', 'titolare', 'attivazione'], array_keys($r));

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
