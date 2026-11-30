<?php

/** @var eZModule $module */
$module = $Params['Module'];
$tpl = eZTemplate::factory();
$action = $Params['Action'];
$parameter = (int)$Params['Parameter'];

$states = $stateId = false;
try {
    $states = OpenPABase::initStateGroup('privacy', ['public', 'private']);
} catch (Exception $e) {
    eZDebug::writeError($e->getMessage(), __METHOD__);
}
if ($states) {
    if ($action === 'make-private') {
        $stateId = $states['privacy.private']->attribute('id');
    }
    if ($action === 'make-public') {
        $stateId = $states['privacy.public']->attribute('id');
    }
}
$object = eZContentObject::fetch($parameter);
if ($object instanceof eZContentObject && $stateId) {
    if (eZOperationHandler::operationIsAvailable('content_updateobjectstate')) {
        $operationResult = eZOperationHandler::execute(
            'content', 'updateobjectstate',
            [
                'object_id' => $parameter,
                'state_id_list' => [$stateId],
            ]
        );
    } else {
        eZContentOperationCollection::updateObjectState($parameter, [$stateId]);
    }
    eZContentCacheManager::clearContentCache($parameter);
    // Le pagine che incorporano questo contenuto in un blocco (es. un dataset
    // mostrato in una pagina di trasparenza) hanno una propria cache, che
    // altrimenti continuerebbe a mostrare lo stato precedente.
    try {
        $embeddingRows = eZDB::instance()->arrayQuery(
            'SELECT DISTINCT b.node_id FROM ezm_pool p JOIN ezm_block b ON b.id = p.block_id WHERE p.object_id = ' . (int)$parameter
        );
        foreach ((array)$embeddingRows as $embeddingRow) {
            $embeddingNode = eZContentObjectTreeNode::fetch((int)$embeddingRow['node_id']);
            if ($embeddingNode instanceof eZContentObjectTreeNode) {
                eZContentCacheManager::clearContentCache((int)$embeddingNode->attribute('contentobject_id'));
            }
        }
    } catch (Exception $e) {
        eZDebug::writeError($e->getMessage(), __FILE__);
    }
    // Ritorno opzionale a un'altra pagina del sito (es. la pagina che incorpora
    // un dataset): solo url_alias interni, senza schema, host o "//", mai URL
    // esterni. Altrimenti si resta sul comportamento di sempre.
    $http = eZHTTPTool::instance();
    $redirect = $http->hasGetVariable('redirect') ? trim((string)$http->getVariable('redirect'), '/') : '';
    if ($redirect !== '' && preg_match('#^[A-Za-z0-9._~%\-]+(/[A-Za-z0-9._~%\-]+)*$#', $redirect)) {
        $module->redirectTo($redirect);
    } else {
        $module->redirectTo($object->mainNode()->attribute('url_alias'));
    }
} else {
    return $module->handleError(eZError::KERNEL_NOT_AVAILABLE, 'kernel');
}




