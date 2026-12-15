<?php
/**
 * Art35Serializer::fetchProcedimenti(): lettura dai contenuti reali (uffici, recapiti, luogo e orari,
 * servizio online) e passaggio da CSV e JSON validato contro lo schema ANAC.
 *
 * Crea contenuti di prova (punto di contatto, orari, luogo, uffici, procedimenti) sotto la pagina
 * "Tipologie di procedimento" e li rimuove a fine esecuzione.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art35_fetch_procedimenti.php 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\Serializer\Art35Serializer;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;
use OpenPABootstrapItalia\Anac\EmptyExportException;

$PASSED = 0; $FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; return; }
    echo "\033[31m[FAIL]\033[0m $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n"; $FAILED++;
}

$created = [];
register_shutdown_function(function () use (&$created) {
    foreach (array_reverse($created) as $id) {
        eZContentObjectOperations::remove($id);
    }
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

function nodeFor($classIdentifier)
{
    $rows = eZDB::instance()->arrayQuery(
        "SELECT n.parent_node_id FROM ezcontentobject_tree n JOIN ezcontentobject o ON o.id = n.contentobject_id " .
        "JOIN ezcontentclass c ON c.id = o.contentclass_id WHERE c.identifier = '" . eZDB::instance()->escapeString($classIdentifier) . "' LIMIT 1"
    );
    return !empty($rows) ? (int)$rows[0]['parent_node_id'] : 2;
}
function make($classIdentifier, array $attributes, $parentNodeId = null)
{
    global $ownerId, $sectionId, $created;
    $class = eZContentClass::fetchByIdentifier($classIdentifier);
    $object = $class->instantiate($ownerId, $sectionId, false, 'ita-IT');
    eZNodeAssignment::create([
        'contentobject_id' => $object->attribute('id'), 'contentobject_version' => 1,
        'parent_node' => $parentNodeId ?: nodeFor($classIdentifier), 'is_main' => 1,
        'sort_field' => eZContentObjectTreeNode::SORT_FIELD_PUBLISHED, 'sort_order' => eZContentObjectTreeNode::SORT_ORDER_DESC,
    ])->store();
    foreach ($object->version(1)->contentObjectAttributes('ita-IT') as $attr) {
        $id = $attr->contentClassAttributeIdentifier();
        if (array_key_exists($id, $attributes)) {
            $attr->fromString((string)$attributes[$id]);
            $attr->store();
        }
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $object->attribute('id'), 'version' => 1]);
    $created[] = (int)$object->attribute('id');
    return eZContentObject::fetch((int)$object->attribute('id'));
}

$suffix = substr(md5(uniqid('', true)), 0, 6);
$contact = make('online_contact_point', ['name' => "Contatti prova $suffix", 'contact' => 'Telefono|0612341234|&E-mail|ufficio@example.test|&PEC|ufficio@pec.example.test|']);
$contactIncompleto = make('online_contact_point', ['name' => "Contatti incompleti $suffix", 'contact' => 'Telefono|0612341234|']);
$hours = make('opening_hours_specification', ['name' => "Orari prova $suffix", 'opening_hours' => '9:00-12:00||15:00-17:00||||&|||||8:30-13:00 /']);
$hoursBad = make('opening_hours_specification', ['name' => "Orari rotti $suffix", 'opening_hours' => 'su appuntamento||||||']);
$place = make('place', ['name' => "Sede prova $suffix", 'has_address' => '1|#46.0|#11.0|#Via Roma 1, Trento', 'opening_hours_specification' => $hours->attribute('id')]);
$placeBad = make('place', ['name' => "Sede orari rotti $suffix", 'has_address' => '1|#46.0|#11.0|#Via Verdi 2, Trento', 'opening_hours_specification' => $hoursBad->attribute('id')]);
$officeResp = make('organization', ['legal_name' => "Ufficio responsabile prova $suffix", 'has_online_contact_point' => $contact->attribute('id')]);
$officeResp2 = make('organization', ['legal_name' => "Altro ufficio prova $suffix", 'has_online_contact_point' => $contact->attribute('id')]);
$officeNoContact = make('organization', ['legal_name' => "Ufficio senza recapiti $suffix", 'has_online_contact_point' => $contactIncompleto->attribute('id')]);
$officeIstanze = make('organization', ['legal_name' => "Ufficio istanze prova $suffix", 'has_online_contact_point' => $contact->attribute('id'), 'has_spatial_coverage' => $place->attribute('id')]);
$officeIstanzeBad = make('organization', ['legal_name' => "Ufficio istanze orari rotti $suffix", 'has_online_contact_point' => $contact->attribute('id'), 'has_spatial_coverage' => $placeBad->attribute('id')]);

// ezxmltext: fromString() vuole l'XML interno di eZ, non testo semplice
$xml = function ($text) {
    return '<?xml version="1.0" encoding="utf-8"?><section xmlns:image="http://ez.no/namespaces/ezpublish3/image/" xmlns:xhtml="http://ez.no/namespaces/ezpublish3/xhtml/" xmlns:custom="http://ez.no/namespaces/ezpublish3/custom/"><paragraph>' . $text . '</paragraph></section>';
};
$procBase = ['procedure_type' => 'Tipologia prova', 'description' => $xml('Descrizione prova'), 'legal_references' => 'Art. 1 legge prova', 'information_access' => 'PEC',
    'completion_term' => '30 giorni', 'substitute_declaration' => '1', 'tacit_consent' => '0', 'legal_remedies' => 'Ricorso al TAR',
    'service_activation_time' => 'Entro il 2027', 'online_payments' => 'https://www.example.test/pagamenti'];
$procD = make('administrative_procedure', ['title' => "AA procedimento d'ufficio $suffix", 'responsible_office' => $officeResp->attribute('id')] + $procBase, $pageNodeId);
$procI = make('administrative_procedure', ['title' => "BB procedimento su istanza $suffix", 'responsible_office' => $officeResp->attribute('id'), 'application_office' => $officeIstanze->attribute('id')] + $procBase, $pageNodeId);

$serializer = new Art35Serializer();
$mine = function (array $all) use ($suffix) {
    return array_values(array_filter($all, function ($p) use ($suffix) { return strpos($p['denominazione'], $suffix) !== false; }));
};

// Il serializer legge TUTTI i procedimenti della pagina: se ce ne sono di altri gia' presenti e non pubblicabili
// il test non e' in grado di isolarsi. In locale la pagina parte vuota.
$all = $serializer->fetchProcedimenti($pageNodeId);
$procs = $mine($all);
check('legge i due procedimenti di prova', 2, count($procs));
check('ordinati per denominazione', true, strpos($procs[0]['denominazione'], 'AA ') === 0 && strpos($procs[1]['denominazione'], 'BB ') === 0);

$d = $procs[0]; $i = $procs[1];
check('ufficio responsabile: denominazione e recapiti dal punto di contatto', ["Ufficio responsabile prova $suffix", '0612341234', 'ufficio@example.test', 'ufficio@pec.example.test'],
    [$d['ufficioResponsabile']['denominazione'], $d['ufficioResponsabile']['contatti']['recapitoTelefonico'], $d['ufficioResponsabile']['contatti']['postaElettronicaOrdinaria'], $d['ufficioResponsabile']['contatti']['postaElettronicaCertificata']]);
check('contatti senza chiavi interne (id, denominazione)', ['recapitoTelefonico', 'postaElettronicaOrdinaria', 'postaElettronicaCertificata'], array_keys($d['ufficioResponsabile']['contatti']));
check('si/no: casella spuntata = SI, non spuntata = NO', ['SI', 'NO'], [$d['dichiarazioneSostitutiva'], $d['silenzioAssenso']]);
check('servizio online: solo tempi di attivazione', ['tempiAttivazione' => 'Entro il 2027'], $d['servizioOnline']);
check('procedimento d\'ufficio: senza istanze, competente, sostitutivo', [null, null, null], [$d['infoInoltroIstanze'], $d['ufficioCompetente'], $d['potereSostitutivo']]);
check('procedimento su istanza: ufficio, indirizzo, modulistica assoluta', ["Ufficio istanze prova $suffix", 'Via Roma 1, Trento', true],
    [$i['infoInoltroIstanze']['denominazione'], $i['infoInoltroIstanze']['indirizzo'], strpos($i['infoInoltroIstanze']['modulistica'], 'https://') === 0]);
check('orari: tre fasce (lunedi 9-12, mercoledi 15-17, sabato 8:30-13)', [['Lunedi', '09:00', '12:00'], ['Mercoledi', '15:00', '17:00'], ['Sabato', '08:30', '13:00']],
    array_map(function ($f) { return [$f['giorni'], $f['oraInizio'], $f['oraFine']]; }, $i['infoInoltroIstanze']['orariApertura']));

// CSV e JSON (solo i due procedimenti di prova, validazione contro lo schema reale)
check('csv uff-istanze: una riga per fascia', 3, count(explode("\n", rtrim($serializer->toCsvUffIstanze($procs), "\n"))) - 1);
$json = json_decode($serializer->toJson('03/12/2026', '03/12/2026', $procs, ['codiceFiscale' => '12345678901', 'denominazione' => 'Ente di prova']), true);
check('json valido contro lo schema ANAC', 2, count($json['procedimenti']));

// errori
$tryOne = function ($mutate) use ($pageNodeId, $serializer, $suffix) {
    global $created;
    $before = count($created);
    $obj = $mutate();
    try {
        $serializer->fetchProcedimenti($pageNodeId);
        $result = null;
    } catch (InvalidAnacSchemaException $e) {
        $result = $e->getMessage();
    }
    eZContentObjectOperations::remove((int)$obj->attribute('id'));
    array_pop($created);
    return $result;
};
$msg = $tryOne(function () use ($procBase, $officeResp, $officeResp2, $pageNodeId, $suffix) {
    return make('administrative_procedure', ['title' => "ZZ due uffici $suffix", 'responsible_office' => $officeResp->attribute('id') . '-' . $officeResp2->attribute('id')] + $procBase, $pageNodeId);
});
check('due uffici nello stesso campo: errore che nomina procedimento e campo', true, $msg !== null && strpos($msg, "ZZ due uffici") !== false && strpos($msg, "'Ufficio responsabile'") !== false);
$msg = $tryOne(function () use ($procBase, $officeNoContact, $pageNodeId, $suffix) {
    return make('administrative_procedure', ['title' => "ZZ senza recapiti $suffix", 'responsible_office' => $officeNoContact->attribute('id')] + $procBase, $pageNodeId);
});
check('ufficio senza recapiti completi: errore', true, $msg !== null && strpos($msg, 'recapiti non completi') !== false);
$msg = $tryOne(function () use ($procBase, $officeResp, $officeIstanzeBad, $pageNodeId, $suffix) {
    return make('administrative_procedure', ['title' => "ZZ orari rotti $suffix", 'responsible_office' => $officeResp->attribute('id'), 'application_office' => $officeIstanzeBad->attribute('id')] + $procBase, $pageNodeId);
});
check('orari non interpretabili: errore che nomina procedimento e ufficio', true, $msg !== null && strpos($msg, 'ZZ orari rotti') !== false && strpos($msg, 'orario non interpretabile') !== false);

// un procedimento privato non si pubblica
$states = OpenPABase::initStateGroup('privacy', ['public', 'private']);
$procD->assignState($states['privacy.private']);
$visible = $mine($serializer->fetchProcedimenti($pageNodeId));
check('procedimento reso privato: escluso', 1, count($visible));

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
