<?php
/**
 * Helper condivisi dai test art.13 che creano contenuti veri (organization,
 * online_contact_point) e li rimuovono a fine test. Si include DOPO
 * l'avvio dello script eZ. Tag usati: remote_id della tassonomia standard.
 */

const ART13_TAG_UFFICIO = 'ffa0db96c3ef447ae77164593a07b499';
const ART13_TAG_ENTE = '759d37d35bb0e87bfeb6648ac1d98af2';

$GLOBALS['art13_created'] = [];
register_shutdown_function(function () {
    $ids = array_reverse($GLOBALS['art13_created']);
    if (empty($ids)) {
        return;
    }
    echo "\nCleanup: rimuovo " . count($ids) . " oggetti di test...\n";
    foreach ($ids as $id) {
        eZContentObjectOperations::remove($id);
    }
});

function art13_tagId($remoteId)
{
    $tag = eZTagsObject::fetchByRemoteID($remoteId);
    if (!$tag instanceof eZTagsObject) {
        throw new RuntimeException("Tag $remoteId non trovato: sito senza tassonomia standard?");
    }

    return (int)$tag->attribute('id');
}

function art13_login()
{
    $adminUser = eZUser::fetchByName('admin');
    eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);

    return [
        'owner' => (int)$adminUser->attribute('contentobject_id'),
        'section' => eZSection::fetchByIdentifier('standard') ? (int)eZSection::fetchByIdentifier('standard')->attribute('id') : 1,
        'orgParent' => art13_parentNodeFor('organization', 2),
        'contactParent' => art13_parentNodeFor('online_contact_point', art13_parentNodeFor('organization', 2)),
    ];
}

function art13_parentNodeFor($classIdentifier, $fallback)
{
    $rows = eZDB::instance()->arrayQuery(
        "SELECT DISTINCT n.parent_node_id FROM ezcontentobject_tree n " .
        "JOIN ezcontentobject o ON o.id = n.contentobject_id " .
        "JOIN ezcontentclass c ON c.id = o.contentclass_id " .
        "WHERE c.identifier = '" . eZDB::instance()->escapeString($classIdentifier) . "' LIMIT 1"
    );

    return !empty($rows) ? (int)$rows[0]['parent_node_id'] : (int)$fallback;
}

function art13_publish(eZContentObject $object)
{
    eZOperationHandler::execute('content', 'publish', ['object_id' => $object->attribute('id'), 'version' => 1]);
    $GLOBALS['art13_created'][] = (int)$object->attribute('id');

    return eZContentObject::fetch((int)$object->attribute('id'));
}

function art13_assign(eZContentObject $object, $parentNodeId)
{
    eZNodeAssignment::create([
        'contentobject_id' => $object->attribute('id'),
        'contentobject_version' => 1,
        'parent_node' => $parentNodeId,
        'is_main' => 1,
        'sort_field' => eZContentObjectTreeNode::SORT_FIELD_PUBLISHED,
        'sort_order' => eZContentObjectTreeNode::SORT_ORDER_DESC,
    ])->store();
}

function art13_createContactPoint($name, $telefono, array $ctx)
{
    $object = eZContentClass::fetchByIdentifier('online_contact_point')->instantiate($ctx['owner'], $ctx['section'], false, 'ita-IT');
    art13_assign($object, $ctx['contactParent']);
    foreach ($object->version(1)->contentObjectAttributes('ita-IT') as $attr) {
        if ($attr->contentClassAttributeIdentifier() === 'name') {
            $attr->fromString($name);
            $attr->store();
        }
        if ($attr->contentClassAttributeIdentifier() === 'contact') {
            $attr->fromString('Telefono|' . $telefono);
            $attr->store();
        }
    }

    return art13_publish($object);
}

/**
 * @param int[] $holdEmployment id degli oggetti padre (hold_employment)
 */
function art13_createOrganization($legalName, $typeTagId, array $holdEmployment, $contactPointId, array $ctx)
{
    $object = eZContentClass::fetchByIdentifier('organization')->instantiate($ctx['owner'], $ctx['section'], false, 'ita-IT');
    art13_assign($object, $ctx['orgParent']);

    $tag = eZTagsObject::fetch($typeTagId);
    $tagString = $tag->attribute('id') . '|#' . $tag->attribute('keyword') . '|#' . $tag->attribute('parent_id') . '|#eng-GB';

    foreach ($object->version(1)->contentObjectAttributes('ita-IT') as $attr) {
        $identifier = $attr->contentClassAttributeIdentifier();
        if ($identifier === 'legal_name') {
            $attr->fromString($legalName);
            $attr->store();
        } elseif ($identifier === 'type') {
            $attr->fromString($tagString);
            $attr->store();
        } elseif ($identifier === 'hold_employment' && !empty($holdEmployment)) {
            $attr->fromString(implode('-', $holdEmployment));
            $attr->store();
        } elseif ($identifier === 'has_online_contact_point' && $contactPointId !== null) {
            $attr->fromString((string)$contactPointId);
            $attr->store();
        }
    }

    return art13_publish($object);
}

function art13_index(array $objects)
{
    $engine = eZSearch::getEngine();
    foreach ($objects as $object) {
        $engine->addObject(eZContentObject::fetch($object->attribute('id')), false);
    }
    $engine->commit();
    sleep(2);
}

function art13_check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) {
        echo "\033[32m[PASS]\033[0m $label\n";
        $PASSED++;
        return;
    }
    $FAILED++;
    echo "\033[31m[FAIL]\033[0m $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}
