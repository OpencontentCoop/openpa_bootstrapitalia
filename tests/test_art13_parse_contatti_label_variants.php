<?php
/**
 * Ticket 32492: un online_contact_point con etichetta "E-mail" (invece di
 * "Email") veniva scartato da parseContattiMatrix(), quindi l'email mancava
 * in export e nella tabella live. Verifica le varianti di etichetta.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art13_parse_contatti_label_variants.php 2>&1); echo "$OUT"'
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description'    => 'parseContattiMatrix label variants test',
    'use-session'    => false,
    'use-modules'    => true,
    'use-extensions' => true,
]);
$script->startup();
$script->initialize();

$PASSED = 0;
$FAILED = 0;
function assert_eq($a, $b, string $label): void
{
    global $PASSED, $FAILED;
    if ($a === $b) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else            { echo "\033[31m[FAIL]\033[0m $label (got " . var_export($a, true) . ", expected " . var_export($b, true) . ")\n"; $FAILED++; }
}

$createdObjectIds = [];
register_shutdown_function(function () use (&$createdObjectIds) {
    foreach ($createdObjectIds as $id) {
        eZContentObjectOperations::remove($id);
    }
});

$adminUser = eZUser::fetchByName('admin');
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);
$ownerId = $adminUser->attribute('contentobject_id');
$sectionId = eZSection::fetchByIdentifier('standard') ? eZSection::fetchByIdentifier('standard')->attribute('id') : 1;

$db = eZDB::instance();
$rows = $db->arrayQuery(
    "SELECT DISTINCT n.parent_node_id FROM ezcontentobject_tree n " .
    "JOIN ezcontentobject o ON o.id = n.contentobject_id " .
    "JOIN ezcontentclass c ON c.id = o.contentclass_id " .
    "WHERE c.identifier = 'online_contact_point' LIMIT 1"
);
$parentNodeId = !empty($rows) ? (int)$rows[0]['parent_node_id'] : 2;

function createContact(string $name, string $matrix, int $ownerId, int $sectionId, int $parentNodeId, array &$created): eZContentObject
{
    $class = eZContentClass::fetchByIdentifier('online_contact_point');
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
        if ($attr->contentClassAttributeIdentifier() === 'name') { $attr->fromString($name); $attr->store(); }
        if ($attr->contentClassAttributeIdentifier() === 'contact') { $attr->fromString($matrix); $attr->store(); }
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $object->attribute('id'), 'version' => 1]);
    $created[] = (int)$object->attribute('id');
    return eZContentObject::fetch((int)$object->attribute('id'));
}

$serializer = new \OpenPABootstrapItalia\Anac\Serializer\Art13Serializer();
$method = new ReflectionMethod($serializer, 'parseContattiMatrix');
$method->setAccessible(true);

$suffix = uniqid();
// La matrice ha 3 colonne (tipo/valore/contatto): ogni riga deve averne 3,
// altrimenti le celle salvate si disallineano.
$cases = [
    'E-mail'   => ['Telefono|0471 317600|&E-mail|appalti@example.test|&PEC|pec@example.test|', '0471 317600', 'appalti@example.test', 'pec@example.test'],
    'Email'    => ['Telefono|0471 317600|&Email|a@example.test|', '0471 317600', 'a@example.test', null],
    'e-mail minuscolo con spazi' => ['Tel.|0471 317600|&e-mail |b@example.test|', '0471 317600', 'b@example.test', null],
    'Posta elettronica' => ['Telefono|0471 317600|&Posta elettronica|c@example.test|', '0471 317600', 'c@example.test', null],
    'Posta elettronica certificata' => ['Telefono|0471 317600|&Posta elettronica certificata|d@example.test|', '0471 317600', null, 'd@example.test'],
];
foreach ($cases as $label => [$matrix, $tel, $mail, $pec]) {
    $object = createContact("Contatto test $suffix $label", $matrix, $ownerId, $sectionId, $parentNodeId, $createdObjectIds);
    $result = $method->invoke($serializer, $object);
    assert_eq($result['recapitoTelefonico'] ?? null, $tel, "$label: telefono");
    assert_eq($result['postaElettronicaOrdinaria'] ?? null, $mail, "$label: email ordinaria");
    assert_eq($result['postaElettronicaCertificata'] ?? null, $pec, "$label: pec");
}

echo "\nPassed: $PASSED, Failed: $FAILED\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
