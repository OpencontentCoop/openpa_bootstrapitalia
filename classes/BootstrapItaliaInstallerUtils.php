<?php

use Opencontent\Easyontology\MapperRegistry;
use Opencontent\Easyontology\Map;
use Opencontent\Installer\AbstractStepInstaller;

class BootstrapItaliaInstallerUtils
{
    public static function setStaticOntologyMap()
    {
        self::setGovernmentServiceOntologyMap();
        self::setPlaceOntologyMap();
    }

    public static function setGovernmentServiceOntologyMap()
    {
        $classIdentifier = 'public_service';
        $contentClass = eZContentClass::fetchByIdentifier($classIdentifier);
        if ($contentClass instanceof eZContentClass) {
            $collection = MapperRegistry::fetchMapCollectionByClassIdentifier($classIdentifier);
            $map = new Map();
            $map->setSlug('GovernmentService');
            if (!$collection->hasMap($map)) {
                $collection->addMap($map);
                MapperRegistry::storeMapCollection($collection);

                $extraHandler = new EasyOntologyExtraParameter($contentClass);
                $extraHandler->storeParameters([
                    'class' => [
                        $classIdentifier => [
                            'enabled' => 1,
                            'easyontology' => 'GovernmentService',
                        ],
                    ],
                ]);
            }
        }
    }

    public static function setPlaceOntologyMap()
    {
        $classIdentifier = 'place';
        $contentClass = eZContentClass::fetchByIdentifier($classIdentifier);
        if ($contentClass instanceof eZContentClass) {
            $collection = MapperRegistry::fetchMapCollectionByClassIdentifier($classIdentifier);
            $map = new Map();
            $map->setSlug('Place');
            if (!$collection->hasMap($map)) {
                $collection->addMap($map);
                MapperRegistry::storeMapCollection($collection);

                $extraHandler = new EasyOntologyExtraParameter($contentClass);
                $extraHandler->storeParameters([
                    'class' => [
                        $classIdentifier => [
                            'enabled' => 1,
                            'easyontology' => 'Place',
                        ],
                    ],
                ]);
            }
        }
    }

    public static function resetClassLanguageMask()
    {
        /** @var eZContentClass[] $classList */
        $query = "SELECT id FROM ezcontentclass where version = 0";
        $idList = eZDB::instance()->arrayQuery($query);
        foreach ($idList as $item) {
            $class = eZContentClass::fetch((int)$item['id']);
            $nameList = new eZContentClassNameList();
            $nameList->initFromSerializedList($class->attribute('serialized_name_list'));
            $originalLanguageMask = $class->attribute('language_mask');
            $languageMask = null;
            foreach ($nameList->nameList() as $lang => $name) {
                if ($lang !== 'always-available') {
                    $class->setName($name, $lang);
                    $languageMask = $class->attribute('language_mask');
                }
            }
            if ($languageMask && $originalLanguageMask != $languageMask) {
                $class->setAttribute('language_mask', $languageMask);
                eZPersistentObject::storeObject($class);
            }
        }
    }

    public static function convertDocumentAuthorDatatype()
    {
        $class = eZContentClass::fetchByIdentifier('document');
        if ($class instanceof eZContentClass) {
            /** @var eZContentClassAttribute[] $attributes */
            $attributes = $class->dataMap();
            $attributeClass = $attributes['author'];

            if ($attributeClass->attribute('data_type_string') !== eZAuthorType::DATA_TYPE_STRING) {
                return;
            }

            $db = eZDB::instance();
            /** @var eZContentObjectAttribute[] $attributeObjects */
            $attributeObjects = eZContentObjectAttribute::fetchObjectList(
                eZContentObjectAttribute::definition(),
                null,
                ['contentclassattribute_id' => $attributeClass->attribute('id')]
            );

            $db->begin();
            $attributeClass->setAttribute('data_type_string', eZXMLTextType::DATA_TYPE_STRING);
            $attributeClass->store();
            foreach ($attributeObjects as $attributeObject) {
                if ($attributeObject->hasContent()) {
                    /** @var eZAuthor $content */
                    $content = $attributeObject->attribute('content');
                    $authorList = [];
                    foreach ($content->attribute('author_list') as $author) {
                        if (!eZUser::fetchByEmail($author['email'])) {
                            $authorList[] = '<li>' . $author['name'] . '</li>';
                        }
                    }
                    $authorAsEzXml = '';
                    if (count($authorList)) {
                        $authorAsEzXml = '<ul>' . implode('', $authorList) . '</ul>';
                    }
                    $attributeObject->setAttribute('data_text', SQLIContentUtils::getRichContent($authorAsEzXml));
                    $attributeObject->setAttribute(
                        'data_type_string',
                        eZXMLTextType::DATA_TYPE_STRING
                    );
                    $attributeObject->store();
                }
            }
            $db->commit();
        }
    }

    public static function addEventLinkInSetupHomepage()
    {
        $class = eZContentClass::fetchByIdentifier('edit_homepage');
        if ($class instanceof eZContentClass) {
            $dataMap = $class->dataMap();
            $attributeIdentifier = 'section_calendar';
            $targetClassIdentifier = 'event_link';
            if (isset($dataMap[$attributeIdentifier])
                && $dataMap[$attributeIdentifier]->attribute(
                    'data_type_string'
                ) == eZObjectRelationListType::DATA_TYPE_STRING) {
                $eventLink = eZContentClass::fetchByIdentifier($targetClassIdentifier);
                if ($eventLink instanceof eZContentClass) {
                    $xmlText = $dataMap[$attributeIdentifier]->attribute('data_text5');
                    if (trim($xmlText) !== '') {
                        $doc = eZObjectRelationListType::parseXML($xmlText);
                        $structure = (array)(new eZObjectRelationListType())->createClassContentStructure($doc);
                        if (!in_array($targetClassIdentifier, $structure['class_constraint_list'])) {
                            $structure['class_constraint_list'][] = $targetClassIdentifier;
                            $doc = eZObjectRelationListType::createClassDOMDocument($structure);
                            $docText = eZObjectRelationListType::domString($doc);
                            $dataMap[$attributeIdentifier]->setAttribute('data_text5', $docText);
                            $dataMap[$attributeIdentifier]->store();
                            $handler = eZExpiryHandler::instance();
                            $handler->setTimestamp('user-class-cache', time());
                            $handler->store();
                            ezpEvent::getInstance()->notify('content/class/cache', [$class->attribute('id')]);
                        }
                    }
                }
            }
        }
    }

    public static function clearTrasparenzaMenu()
    {
        $nodeId = OpenPAOperator::getTrasparenzaRootNodeId();
        if ($nodeId) {
            $parameters = [
                'root_node_id' => $nodeId,
                'scope' => 'side_menu',
                'user_hash' => false,
            ];
            $menuHandler = new OpenPATreeMenuHandler($parameters);
            OpenPAMenuTool::refreshMenu($menuHandler->cacheFileName());
            eZCache::clearTemplateBlockCache(null);
        }
    }

    public static function fixDocumentTypeTags()
    {
        $tagsToSynonyms = [
            'pdf' => 'PDF',
            'odt' => 'ODT',
        ];
        foreach ($tagsToSynonyms as $synonym => $main) {
            /** @var eZTagsObject $tag */
            $tag = eZTagsObject::fetchByKeyword($synonym)[0] ?? null;
            /** @var eZTagsObject $mainTag */
            $mainTag = eZTagsObject::fetchByKeyword($main)[0] ?? null;

            if (!$tag || !$mainTag) {
                continue;
            }

            if ($tag->attribute('main_tag_id') == $mainTag->attribute('id')) {
                continue;
            }

            $updateDepth = false;
            $updatePathString = false;

            $db = eZDB::instance();
            $db->begin();

            if ($tag->attribute('depth') != $mainTag->attribute('depth')) {
                $updateDepth = true;
            }

            if ($tag->attribute('parent_id') != $mainTag->attribute('parent_id')) {
                $oldParentTag = $tag->getParent(true);
                if ($oldParentTag instanceof eZTagsObject) {
                    $oldParentTag->updateModified();
                }

                $updatePathString = true;
            }

            $tag->moveChildrenBelowAnotherTag($mainTag);

            $synonyms = $tag->getSynonyms(true);
            foreach ($synonyms as $synonym) {
                $synonym->setAttribute('parent_id', $mainTag->attribute('parent_id'));
                $synonym->setAttribute('main_tag_id', $mainTag->attribute('id'));
                $synonym->store();
            }

            $tag->setAttribute('parent_id', $mainTag->attribute('parent_id'));
            $tag->setAttribute('main_tag_id', $mainTag->attribute('id'));
            $tag->store();

            if ($updatePathString) {
                $tag->updatePathString();
            }

            if ($updateDepth) {
                $tag->updateDepth();
            }

            $tag->updateModified();

            if (eZINI::instance('eztags.ini')->variable('SearchSettings', 'IndexSynonyms') !== 'enabled') {
                $tag->registerSearchObjects();
            }

            $db->commit();
        }
    }

    public static function renameTagMembroInComponente(AbstractStepInstaller $step)
    {
        $db = eZDB::instance();
        $tags = eZTagsObject::fetchByKeyword('Membro');
        $membroM = $tags[0] ?? null;
        $refreshList = [];
        if ($membroM instanceof eZTagsObject) {
            $componenteS = null;
            $synonyms = $membroM->getSynonyms();
            foreach ($synonyms as $synonym) {
                if ($synonym->attribute('keyword') == 'Componente') {
                    $componenteS = $synonym;
                }
            }

            $membroMId = (int)$membroM->attribute('id');
            $relatedList = $db->arrayQuery(
                'SELECT DISTINCT o.id FROM eztags_attribute_link l
                                   INNER JOIN ezcontentobject o ON l.object_id = o.id
                                   AND l.objectattribute_version = o.current_version
                                   AND o.status = 1
                                   WHERE l.keyword_id = ' . $membroMId
            );
            $refreshList = array_merge($refreshList, array_column($relatedList, 'id'));

            $updateMQuery = "UPDATE eztags_keyword 
                SET keyword = 'Componente' 
                WHERE keyword_id = $membroMId AND locale = 'ita-IT' AND keyword = 'Membro'";
            $step->getLogger()->info(' - Change Membro keyword');
            $db->arrayQuery($updateMQuery);

            if ($componenteS instanceof eZTagsObject) {
                $componenteSId = $componenteS->attribute('id');
                $relatedList = $db->arrayQuery(
                    'SELECT DISTINCT o.id FROM eztags_attribute_link l
                                   INNER JOIN ezcontentobject o ON l.object_id = o.id
                                   AND l.objectattribute_version = o.current_version
                                   AND o.status = 1
                                   WHERE l.keyword_id = ' . $componenteSId
                );
                $refreshList = array_merge($refreshList, array_column($relatedList, 'id'));
                $updateSQuery = "UPDATE eztags_keyword 
                    SET keyword = 'Membro' 
                    WHERE keyword_id = $componenteSId AND locale = 'ita-IT' AND keyword = 'Componente'";
                $step->getLogger()->info(' - Change Componente synonym');
                $db->arrayQuery($updateSQuery);
            }

            $step->getLogger()->info(sprintf(' - Refresh %s objects', count($refreshList)));
            foreach ($refreshList as $refresh) {
                $object = eZContentObject::fetch((int)$refresh);
                if ($object instanceof eZContentObject) {
                    $class = $object->contentClass();
                    $object->setName($class->contentObjectName($object));
                    $object->store();
                    eZSearch::getEngine()->addObject($object, true);
                    eZContentObject::clearCache();
                }
            }
            eZContentCacheManager::clearContentCache($refreshList);
        }
    }

    public static function appendToFooterLink(AbstractStepInstaller $step)
    {
        $remoteId = $step->getStep()['remote_id'];
        $object = eZContentObject::fetchByRemoteID($remoteId);
        if ($object instanceof eZContentObject) {
            $home = OpenPaFunctionCollection::fetchHome();
            $dataMap = $home->dataMap();
            $footerLinks = $dataMap['link_nel_footer'] ?? null;
            if ($footerLinks) {
                $currentItems = explode('-', $footerLinks->toString());
                $currentItems[] = $object->attribute('id');
                $footerLinks->fromString(implode('-', $currentItems));
                $footerLinks->store();
            }
        } else {
            $step->getLogger()->error("Object $remoteId not found");
        }
    }

    public static function appendToHeaderLink(AbstractStepInstaller $step)
    {
        $remoteId = $step->getStep()['remote_id'];
        $object = eZContentObject::fetchByRemoteID($remoteId);
        if ($object instanceof eZContentObject) {
            $home = OpenPaFunctionCollection::fetchHome();
            $dataMap = $home->dataMap();
            $headerLinks = $dataMap['link_nell_header'] ?? null;
            if ($headerLinks) {
                $currentItems = explode('-', $headerLinks->toString());
                $currentItems[] = $object->attribute('id');
                $currentItems = array_unique($currentItems);
                $headerLinks->fromString(implode('-', $currentItems));
                $headerLinks->store();
            }
        } else {
            $step->getLogger()->error("Object $remoteId not found");
        }
    }


    public static function addEditorsDatasetLocations(AbstractStepInstaller $step)
    {
        $editorsAmministrazione = eZContentObject::fetchByRemoteID('editors_amministrazione');
        $editorsDataset = eZContentObject::fetchByRemoteID('editors_dataset');
        if ($editorsAmministrazione instanceof eZContentObject && $editorsDataset instanceof eZContentObject) {
            $editorsDatasetNode = $editorsDataset->mainNode();
            if ($editorsDatasetNode->childrenCount(false) == 0) {
                $editorsAmministrazioneNode = $editorsAmministrazione->mainNode();
                /** @var eZContentObjectTreeNode[] $children */
                $children = $editorsAmministrazioneNode->children();
                foreach ($children as $child) {
                    $step->getLogger()->info(' - add location to user ' . $child->attribute('name'));
                    self::addAssignment(
                        $child->attribute('node_id'),
                        $child->attribute('contentobject_id'),
                        [$editorsDatasetNode->attribute('node_id')]
                    );
                }
            }
        }
    }

    /*
     * Crea collocazione senza considerare i permessi
     * @see eZContentOperationCollection::addAssignment
     */
    private static function addAssignment($nodeID, $objectID, $selectedNodeIDArray)
    {
        $userClassIDArray = eZUser::contentClassIDs();

        $object = eZContentObject::fetch($objectID);
        $class = $object->contentClass();

        $nodeAssignmentList = eZNodeAssignment::fetchForObject(
            $objectID,
            $object->attribute('current_version'),
            0,
            false
        );
        $assignedNodes = $object->assignedNodes();

        $parentNodeIDArray = [];

        foreach ($assignedNodes as $assignedNode) {
            $append = false;
            foreach ($nodeAssignmentList as $nodeAssignment) {
                if ($nodeAssignment['parent_node'] == $assignedNode->attribute('parent_node_id')) {
                    $append = true;
                    break;
                }
            }
            if ($append) {
                $parentNodeIDArray[] = $assignedNode->attribute('parent_node_id');
            }
        }

        $db = eZDB::instance();
        $db->begin();
        $locationAdded = false;
        $node = eZContentObjectTreeNode::fetch($nodeID);
        foreach ($selectedNodeIDArray as $selectedNodeID) {
            if (!in_array($selectedNodeID, $parentNodeIDArray)) {
                $parentNode = eZContentObjectTreeNode::fetch($selectedNodeID);
                $parentNodeObject = $parentNode->attribute('object');

                $insertedNode = $object->addLocation($selectedNodeID, true);

                // Now set is as published and fix main_node_id
                $insertedNode->setAttribute('contentobject_is_published', 1);
                $insertedNode->setAttribute('main_node_id', $node->attribute('main_node_id'));
                $insertedNode->setAttribute('contentobject_version', $node->attribute('contentobject_version'));
                // Make sure the url alias is set updated.
                $insertedNode->updateSubTreePath();
                $insertedNode->sync();

                $locationAdded = true;
            }
        }
        if ($locationAdded) {
            eZSearch::addNodeAssignment($nodeID, $objectID, $selectedNodeIDArray);
            if (in_array($object->attribute('contentclass_id'), $userClassIDArray)) {
                eZUser::purgeUserCacheByUserId($object->attribute('id'));
            }
        }
        $db->commit();
        eZContentCacheManager::clearContentCacheIfNeeded($objectID);
        if (!eZSearch::getEngine() instanceof eZSearchEngine) {
            eZContentOperationCollection::registerSearchObject($objectID);
        }
    }

    /**
     * @see https://gitlab.com/opencity-labs/sito-istituzionale/cms/-/work_items/331
     * steps:
     *     ...
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::migratePrivacyObjectStates'
     *         class: 'article'
     *         start_attribute: 'published'
     *         end_attribute: 'dead_line'
     *
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::migratePrivacyObjectStates'
     *         class: 'document'
     *         start_attribute: 'publication_start_time'
     *         end_attribute: 'expiration_time'
     * ...
     * @param AbstractStepInstaller $step
     * @return void
     * @throws Exception
     */
    public static function migratePrivacyObjectStates(AbstractStepInstaller $step)
    {
        $stepData = $step->getStep();
        $classIdentifier = $stepData['class'];
        $startDateIdentifier = $stepData['start_attribute'] ?? '?';
        $endDateIdentifier = $stepData['end_attribute'] ?? '?';

        if (!eZContentClass::classIDByIdentifier($classIdentifier)) {
            throw new Exception("Class $classIdentifier not found");
        }
        if (!eZContentObjectTreeNode::classAttributeIDByIdentifier("$classIdentifier/$startDateIdentifier")) {
            throw new Exception("Attribute $startDateIdentifier of class $classIdentifier not found");
        }
        if (!eZContentObjectTreeNode::classAttributeIDByIdentifier("$classIdentifier/$endDateIdentifier")) {
            throw new Exception("Attribute $endDateIdentifier of class $classIdentifier not found");
        }

        $currentDate = time();
        $privacyStates = OpenPABase::initStateGroup('privacy', ['public', 'private', 'scheduled', 'expired']);

        $step->getLogger()->info(' - Check ' . $classIdentifier . 's to mark them as expired');
        /** @var eZContentObjectTreeNode[] $makeExpired */
        $makeExpired = eZContentObjectTreeNode::subTreeByNodeID([
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [$classIdentifier],
            'AttributeFilter' => [
                'and',
                ["{$classIdentifier}/{$endDateIdentifier}", '<', $currentDate],
                ["{$classIdentifier}/{$endDateIdentifier}", '>', 0],
                ['state', "=", $privacyStates['privacy.private']->attribute('id')],
            ],
        ], 1);
        if (count($makeExpired)) {
            $step->getLogger()->info('   -> Mark ' . count($makeExpired) . ' ' . $classIdentifier . '(s) as expired');

            foreach ($makeExpired as $expired) {
                $step->getLogger()->debug('   - ' . $expired->attribute('name'));
                eZContentOperationCollection::updateObjectState($expired->attribute('contentobject_id'), [$privacyStates['privacy.expired']->attribute('id')]);
            }
        } else {
            $step->getLogger()->info('   -> no changes needed');
        }

        $step->getLogger()->info(' - Check ' . $classIdentifier . 's to mark them as scheduled');
        $makeScheduledWithEndDate = eZContentObjectTreeNode::subTreeByNodeID([
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [$classIdentifier],
            'AttributeFilter' => [
                'and',
                ["{$classIdentifier}/{$startDateIdentifier}", '>', $currentDate],
                ["{$classIdentifier}/{$startDateIdentifier}", '>', 0],
                ["{$classIdentifier}/{$endDateIdentifier}", '>', $currentDate],
                ["{$classIdentifier}/{$endDateIdentifier}", '>', 0],
                ['state', "=", $privacyStates['privacy.private']->attribute('id')],
            ],
        ], 1);
        $makeScheduledWithoutEndDate = eZContentObjectTreeNode::subTreeByNodeID([
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [$classIdentifier],
            'AttributeFilter' => [
                'and',
                ["{$classIdentifier}/{$startDateIdentifier}", '>', $currentDate],
                ["{$classIdentifier}/{$startDateIdentifier}", '>', 0],
                ["{$classIdentifier}/{$endDateIdentifier}", '=', 0],
                ['state', "=", $privacyStates['privacy.private']->attribute('id')],
            ],
        ], 1);
        /** @var eZContentObjectTreeNode[] $makeScheduled */
        $makeScheduled = array_merge($makeScheduledWithEndDate, $makeScheduledWithoutEndDate);
        if (count($makeScheduled)) {
            $step->getLogger()->info('   -> Mark ' . count($makeScheduled) . ' ' . $classIdentifier . '(s) as scheduled');
            foreach ($makeScheduled as $scheduled) {
                $step->getLogger()->debug('   - ' . $scheduled->attribute('name'));
                eZContentOperationCollection::updateObjectState($scheduled->attribute('contentobject_id'), [$privacyStates['privacy.scheduled']->attribute('id')]);
            }
        } else {
            $step->getLogger()->info('   -> no changes needed');
        }
    }

    /**
     * Imposta un attributo booleano a true su tutti i contenuti con un dato stato privacy,
     * poi cambia il loro stato privacy.
     * steps:
     *     ...
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::setBooleanAttributeAndChangeState'
     *         class: 'place'
     *         boolean_attribute: 'excluded_from_listing'
     *         from_state: 'privacy.private'
     *         to_state: 'privacy.public'
     *     ...
     * @param AbstractStepInstaller $step
     * @return void
     * @throws Exception
     */
    public static function setBooleanAttributeAndChangeState(AbstractStepInstaller $step)
    {
        $stepData = $step->getStep();
        $classIdentifier = $stepData['class'];
        $booleanAttributeIdentifier = $stepData['boolean_attribute'];
        $fromState = $stepData['from_state'];
        $toState = $stepData['to_state'];

        if (!eZContentClass::classIDByIdentifier($classIdentifier)) {
            throw new Exception("Class $classIdentifier not found");
        }
        $class = eZContentClass::fetchByIdentifier($classIdentifier);
        if (!$class || !$class->fetchAttributeByIdentifier($booleanAttributeIdentifier)) {
            throw new Exception("Attribute $booleanAttributeIdentifier of class $classIdentifier not found");
        }

        [$fromStateGroup, $fromStateIdentifier] = explode('.', $fromState, 2);
        [$toStateGroup, $toStateIdentifier] = explode('.', $toState, 2);
        $stateIdentifiers = array_unique([$fromStateIdentifier, $toStateIdentifier]);
        $states = OpenPABase::initStateGroup($fromStateGroup, $stateIdentifiers);

        if (!isset($states[$fromState])) {
            throw new Exception("State $fromState not found");
        }
        if (!isset($states[$toState])) {
            throw new Exception("State $toState not found");
        }

        $step->getLogger()->info(" - Cerco $classIdentifier con stato $fromState");
        /** @var eZContentObjectTreeNode[] $nodes */
        $nodes = eZContentObjectTreeNode::subTreeByNodeID([
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [$classIdentifier],
            'AttributeFilter' => [
                ['state', '=', $states[$fromState]->attribute('id')],
            ],
        ], 1);

        if (!count($nodes)) {
            $step->getLogger()->info('   -> nessuna modifica necessaria');
            return;
        }

        $step->getLogger()->info('   -> ' . count($nodes) . " $classIdentifier da migrare");
        foreach ($nodes as $node) {
            $step->getLogger()->debug('   - ' . $node->attribute('name'));
            $object = $node->attribute('object');
            $dataMap = $object->dataMap();
            if (isset($dataMap[$booleanAttributeIdentifier])) {
                $attr = $dataMap[$booleanAttributeIdentifier];
                $attr->fromString('1');
                $attr->store();
            }
            eZContentOperationCollection::updateObjectState(
                $node->attribute('contentobject_id'),
                [$states[$toState]->attribute('id')]
            );
            eZContentOperationCollection::registerSearchObject($node->attribute('contentobject_id'));
        }
    }

    /**
     * steps:
     *     ...
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::throwException'
     *         message: 'Debug!'
     *     ...
     * @param AbstractStepInstaller $step
     * @return mixed
     * @throws Exception
     */
    public static function throwException(AbstractStepInstaller $step)
    {
        $message = $step->getStep()['message'] ?? '';
        throw new Exception($message);
    }

    /**
     * ClassRepository::clearCache() svuota solo la cache su disco/DFS, non
     * l'array statico self::$classes popolato in memoria durante lo stesso
     * processo: se una classe viene modificata e poi usata per creare
     * contenuti nello stesso run dell'installer, ClassRepository puo'
     * restituire ancora la versione stale della classe, causando un fatal
     * error nella pipeline di pubblicazione.
     *
     * steps:
     *     ...
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::resetOpendataClassCache'
     *     ...
     */
    public static function resetOpendataClassCache()
    {
        $repository = new \Opencontent\Opendata\Api\ClassRepository();
        foreach (eZContentClass::fetchList(eZContentClass::VERSION_STATUS_DEFINED, true) as $class) {
            $repository->clearCache($class->attribute('identifier'));
        }

        $reflection = new ReflectionClass(\Opencontent\Opendata\Api\ClassRepository::class);
        foreach (['classes', 'identifierHash'] as $propertyName) {
            if ($reflection->hasProperty($propertyName)) {
                $property = $reflection->getProperty($propertyName);
                $property->setAccessible(true);
                $property->setValue(null, $propertyName === 'classes' ? [] : null);
            }
        }

        eZContentClass::expireCache();
    }

    /**
     * `patch_content` (Opencontent\Installer\PatchContent) scrive sempre
     * sulla lingua primaria dell'oggetto: il parametro `language` che
     * `updateAndPublishObject()` accetterebbe non viene mai passato da quello
     * step, quindi non c'e' modo di patchare una traduzione diversa
     * dall'italiano con `patch_content`. Qui si reimplementa lo stesso
     * meccanismo (nuova versione, conversione attributo, publish) ma
     * passando davvero la lingua a `createNewVersion()` - le altre lingue
     * gia' presenti sull'oggetto restano intatte nella nuova versione, solo
     * quella indicata viene aggiornata.
     *
     * steps:
     *     ...
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::patchContentAttributeForLanguage'
     *         remote_id: 'ae441f5d2f78bf88f0b3e39a36743bdd'
     *         language: 'ger-DE'
     *         attributes:
     *             guida_alla_compilazione: '<p>...</p>'
     *     ...
     * @param AbstractStepInstaller $step
     * @throws Exception
     */
    public static function patchContentAttributeForLanguage(AbstractStepInstaller $step)
    {
        $stepData = $step->getStep();
        $remoteId = $stepData['remote_id'];
        $languageCode = $stepData['language'];
        $attributes = $stepData['attributes'];

        $object = eZContentObject::fetchByRemoteID($remoteId);
        if (!$object instanceof eZContentObject) {
            $step->getLogger()->error("Object $remoteId not found");

            return;
        }

        $newVersion = $object->createNewVersion(false, true, $languageCode);
        if (!$newVersion instanceof eZContentObjectVersion) {
            throw new Exception("Unable to create a new version for object {$object->attribute('id')}");
        }
        $newVersion->setAttribute('modified', time());
        $newVersion->store();

        $fakePublicationProcess = new \Opencontent\Opendata\Api\PublicationProcess(null);
        foreach ($newVersion->contentObjectAttributes($languageCode) as $attribute) {
            $identifier = $attribute->attribute('contentclass_attribute_identifier');
            if (!array_key_exists($identifier, $attributes)) {
                continue;
            }
            $converter = \Opencontent\Opendata\Api\AttributeConverterLoader::load(
                $object->attribute('class_identifier'),
                $identifier,
                $attribute->attribute('data_type_string')
            );
            $dataString = $converter->set($attributes[$identifier], $fakePublicationProcess);
            $attribute->fromString($dataString);
            $attribute->store();
        }

        $result = eZOperationHandler::execute('content', 'publish', [
            'object_id' => $newVersion->attribute('contentobject_id'),
            'version' => $newVersion->attribute('version'),
        ]);

        if ($result['status'] != eZModuleOperationInfo::STATUS_CONTINUE) {
            throw new Exception('Publish failed with status ' . var_export($result['status'], true));
        }
    }

    /**
     * Risolve il codice ISTAT del comune trentino da usare nel campo `spatial`
     * (datatype `openpacomuniitaliani`) a partire da `SiteSettings.SiteName`.
     *
     * Restituisce il CODICE ISTAT (non il nome): il converter del datatype
     * prova prima i codici e solo dopo i nomi, quindi con il codice non c'e'
     * ambiguita' sugli omonimi di comuni di altre province (nella tabella ce
     * ne sono alcuni). La ricerca per nome e' ristretta alla provincia di Trento.
     *
     * Gestisce il prefisso ente ("Comune di ...") e i nomi bilingui nel
     * formato "Nome italiano - Nome ladino".
     *
     * Se nessun candidato produce un comune univoco in provincia di Trento,
     * ripiega sul comune di Trento: il fallback viene scritto nel log
     * `cct_opendata_spatial_fallback.log` (e su STDERR da CLI) per poter
     * individuare i tenant da correggere.
     *
     * Non sostituisce `resolveComuneSpatialName()`, usata dai moduli ANAC su
     * tenant di tutta Italia con fallback diverso.
     *
     * steps:
     *     variables:
     *         -   name: comune_codice
     *             value: 'BootstrapItaliaInstallerUtils::resolveTrentinoComuneCode'
     *
     * @return string
     * @throws Exception se non e' possibile risolvere nemmeno il fallback
     */
    public static function resolveTrentinoComuneCode()
    {
        $province = 'TN';
        $siteaccess = eZSiteAccess::current();
        $siteaccessName = str_replace('_backend', '_frontend', $siteaccess['name']);
        $siteName = trim((string)eZSiteAccess::getIni($siteaccessName)->variable('SiteSettings', 'SiteName'));

        foreach (self::getComuneNameCandidates($siteName) as $candidate) {
            $codes = self::filterComuneCodesByProvince(
                OpenPAComuniItaliani::getCodesFromNames([$candidate]),
                $province
            );
            if (count($codes) === 1) {
                return $codes[0];
            }
        }

        $fallbackName = 'Trento';
        $fallbackCodes = self::filterComuneCodesByProvince(
            OpenPAComuniItaliani::getCodesFromNames([$fallbackName]),
            $province
        );
        if (count($fallbackCodes) !== 1) {
            throw new Exception(
                "Impossibile risolvere un comune trentino da SiteName '$siteName' e nemmeno il fallback '$fallbackName'"
            );
        }

        $message = "Comune non risolto da SiteSettings.SiteName ('$siteName'), uso '$fallbackName' come fallback per il campo spatial";
        eZDebug::writeWarning($message, __METHOD__);
        eZLog::write($message, 'cct_opendata_spatial_fallback.log');
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "[cct-opendata] $message\n");
        }

        return $fallbackCodes[0];
    }

    /**
     * Varianti del nome da provare, dalla piu' completa alla piu' ridotta:
     * nome intero, senza prefisso ente, e per entrambi la sola parte prima
     * di un separatore " - " o " / " (nomi bilingui).
     *
     * @param string $siteName
     * @return string[]
     */
    private static function getComuneNameCandidates($siteName)
    {
        $stripped = trim((string)preg_replace(
            '/^(Comune|Citt[aà]\s+Metropolitana|Provincia)\s+di\s+/iu',
            '',
            $siteName
        ));

        $names = [];
        foreach ([$siteName, $stripped] as $name) {
            $names[] = $name;
            $parts = preg_split('/\s+[-–\/]\s+/u', $name);
            $names[] = trim((string)$parts[0]);
        }

        return array_values(array_filter(array_unique($names), 'strlen'));
    }

    /**
     * Tiene solo i codici ISTAT dei comuni della provincia indicata (sigla).
     *
     * @param string[] $codes
     * @param string $province sigla, es. 'TN'
     * @return string[]
     */
    private static function filterComuneCodesByProvince(array $codes, $province)
    {
        if (empty($codes)) {
            return [];
        }

        $filtered = [];
        foreach (OpenPAComuniItaliani::fetchByCodes($codes) as $comune) {
            if (strtoupper((string)$comune->attribute('sigla')) === $province) {
                $filtered[] = (string)$comune->attribute('pro_com_t');
            }
        }

        return array_values(array_unique($filtered));
    }

    /**
     * Cerca tra i contenuti di classe `organization` quello il cui nome
     * coincide (senza distinzione tra maiuscole e minuscole) con
     * `SiteSettings.SiteName` e ne restituisce il remote_id, da usare come
     * titolare (`rights_holder`) dei dataset.
     *
     * Se esiste esattamente un'organization con quel nome restituisce il suo
     * remote_id. Se non ne esiste nessuna, o ce n'e' piu' di una (ambiguo),
     * restituisce `$fallbackRemoteId` ('site-link'): il contenuto di classe
     * `link` creato dal modulo con il nome e l'URL del sito, gia' usato come
     * titolare dai dataset ANAC. Il ripiego viene scritto nel log
     * `cct_opendata_rights_holder_fallback.log` (e su STDERR da CLI).
     *
     * Per i nomi bilingui "Nome italiano - Nome ladino" prova anche la sola
     * parte prima del separatore.
     *
     * steps:
     *     variables:
     *         -   name: titolare_remote_id
     *             value: 'BootstrapItaliaInstallerUtils::resolveSiteOrganizationRemoteId'
     *
     * @return string
     */
    public static function resolveSiteOrganizationRemoteId()
    {
        $fallbackRemoteId = 'site-link';
        $siteaccess = eZSiteAccess::current();
        $siteaccessName = str_replace('_backend', '_frontend', $siteaccess['name']);
        $siteName = trim((string)eZSiteAccess::getIni($siteaccessName)->variable('SiteSettings', 'SiteName'));

        $names = [$siteName];
        $parts = preg_split('/\s+[-–\/]\s+/u', $siteName);
        $names[] = trim((string)$parts[0]);
        $names = array_values(array_filter(array_unique($names), 'strlen'));

        $reason = "nessuna organization con nome '$siteName'";
        $classId = eZContentClass::classIDByIdentifier('organization');
        if (empty($names)) {
            $reason = 'SiteName vuoto';
        } elseif (!$classId) {
            $reason = 'classe organization non trovata';
        } else {
            $db = eZDB::instance();
            foreach ($names as $name) {
                $rows = $db->arrayQuery(
                    'SELECT remote_id FROM ezcontentobject'
                    . ' WHERE contentclass_id = ' . (int)$classId
                    . ' AND status = ' . eZContentObject::STATUS_PUBLISHED
                    . " AND LOWER(TRIM(name)) = LOWER('" . $db->escapeString($name) . "')"
                );
                if (count($rows) === 1) {
                    return (string)$rows[0]['remote_id'];
                }
                if (count($rows) > 1) {
                    $reason = "piu' organization con lo stesso nome ('$name')";
                    break;
                }
            }
        }

        $message = "Titolare non risolto da SiteSettings.SiteName ('$siteName'): $reason, uso '$fallbackRemoteId'";
        eZDebug::writeNotice($message, __METHOD__);
        eZLog::write($message, 'cct_opendata_rights_holder_fallback.log');
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "[cct-opendata] $message\n");
        }

        return $fallbackRemoteId;
    }


    /**
     * Risolve il nome del comune da usare nel campo `spatial` (datatype
     * `openpacomuniitaliani`) al posto del valore fisso 'Roma' (vedi
     * backlog_anac_dataset_spatial_roma). Parte da `SiteSettings.SiteName`
     * - lo stesso valore gia' usato da `IntestazioneProvider::getAmministrazione()`
     * per il campo ANAC `denominazione`, affidabile su ogni tenant reale (a
     * differenza di `Homepage::spatial`, non sempre compilato sui siti live).
     *
     * Prova prima il nome intero cosi' com'e' contro la tabella comuni
     * (`OpenPAComuniItaliani::getCodesFromNames()`, la stessa risoluzione
     * usata da `OpenPAComuniItalianiAttributeConverter::set()` in fase di
     * publish) - necessario perche' alcuni comuni si chiamano davvero
     * "Citta' di X" (es. Citta' di Castello), quindi non si puo' stripare
     * alla cieca un prefisso "Citta' di ". Solo se il nome intero non
     * matcha un comune, prova a togliere i prefissi di tipo ente ("Comune
     * di ", "Citta' Metropolitana di ", "Provincia di ") e riprova.
     *
     * Priorita' alla homepage: se `Homepage.spatial` (copertura geografica
     * dell'ente, datatype `openpacomuniitaliani`) contiene un solo comune
     * valido, si restituisce il suo CODICE ISTAT senza guardare il nome. Con
     * piu' codici (non esprimibili in una sola variabile) o con il campo vuoto
     * si procede come sotto.
     *
     * Omonimi: pochi nomi esistono in piu' province (es. Calliano, Castro,
     * Livo, Peglio, Samone, San Teodoro). Se il nome trova piu' di un comune,
     * la provincia si ricava dal `SiteSettings.SiteURL` (i domini dei comuni
     * sono nella forma `comune.<nome>.<sigla>.it`, es. `comune.calliano.tn.it`):
     * se filtrando per quella sigla resta un solo comune, si restituisce il suo
     * CODICE ISTAT (il converter del datatype prova prima i codici, quindi
     * non c'e' piu' ambiguita'). Se la sigla manca (es. dominio di servizio o
     * `comune.xxx.it`) o non basta, si restituisce il nome come prima (il
     * converter risolve tutti gli omonimi) e il caso viene scritto nel log
     * `anac_spatial_ambiguous.log`.
     *
     * Se nessun tentativo trova un comune valido, fallback a 'Roma' (stesso
     * valore gia' usato dagli altri moduli ANAC) invece di bloccare
     * l'installazione.
     *
     * steps:
     *     variables:
     *         -   name: comune_nome
     *             value: 'BootstrapItaliaInstallerUtils::resolveComuneSpatialName'
     *
     * @return string nome del comune o, se disambiguato, codice ISTAT
     */
    public static function resolveComuneSpatialName()
    {
        $homepageCode = self::getHomepageSpatialCode();
        if ($homepageCode !== null) {
            return $homepageCode;
        }

        $siteaccess = eZSiteAccess::current();
        $siteaccessName = str_replace('_backend', '_frontend', $siteaccess['name']);
        $siteIni = eZSiteAccess::getIni($siteaccessName);
        $siteName = trim((string)$siteIni->variable('SiteSettings', 'SiteName'));
        $siteUrl = trim((string)$siteIni->variable('SiteSettings', 'SiteURL'));

        $stripped = trim((string)preg_replace(
            '/^(Comune|Citt[aà]\s+Metropolitana|Provincia)\s+di\s+/iu',
            '',
            $siteName
        ));

        foreach ([$siteName, $stripped] as $candidate) {
            if ($candidate === '') {
                continue;
            }
            $codes = OpenPAComuniItaliani::getCodesFromNames([$candidate]);
            if (count($codes) === 1) {
                return $candidate;
            }
            if (count($codes) > 1) {
                return self::disambiguateComuneBySiteUrl($candidate, $codes, $siteUrl);
            }
        }

        eZDebug::writeWarning(
            "Impossibile risolvere un comune da SiteSettings.SiteName ('$siteName'), uso 'Roma' come fallback per il campo spatial",
            __METHOD__
        );

        return 'Roma';
    }

    /**
     * Codice ISTAT del comune indicato in `Homepage.spatial`, se il campo
     * contiene esattamente un comune valido; altrimenti null (campo vuoto o
     * assente, piu' codici, codice non valido, homepage non ancora presente).
     * Non blocca mai l'installazione: ogni errore di lettura vale "nessun valore".
     *
     * Pensata per poter essere usata anche per COMPILARE la homepage stessa
     * (`spatial: $comune_nome`) senza effetti collaterali:
     * - legge l'oggetto dal DB, senza passare dalle cache in memoria (la
     *   homepage restituita da `fetchHome()` e' cacheata: se uno step
     *   dell'installer la aggiorna, si leggerebbe il valore precedente);
     * - ignora il codice di Roma: e' anche il valore di ripiego, quindi una
     *   homepage compilata dal ripiego non deve vincere sulle esecuzioni
     *   successive (con un ente che e' davvero Roma si arriva comunque a
     *   'Roma' dal nome);
     * - piu' codici (es. un valore prodotto dagli omonimi) vengono ignorati,
     *   quindi si ricalcola e la homepage si corregge da sola.
     *
     * @return string|null
     */
    private static function getHomepageSpatialCode()
    {
        try {
            $home = OpenPaFunctionCollection::fetchHome();
            if (!$home instanceof eZContentObjectTreeNode) {
                return null;
            }
            $objectId = (int)$home->attribute('contentobject_id');
            eZContentObject::clearCache($objectId);
            $object = eZContentObject::fetch($objectId);
            if (!$object instanceof eZContentObject) {
                return null;
            }
            $dataMap = $object->dataMap();
            $attribute = $dataMap['spatial'] ?? null;
            if (!$attribute) {
                return null;
            }
            $codes = array_values(array_filter(
                explode('#', trim((string)$attribute->attribute('data_text'))),
                'strlen'
            ));
        } catch (Throwable $e) {
            eZDebug::writeWarning('Impossibile leggere Homepage.spatial: ' . $e->getMessage(), __METHOD__);

            return null;
        }

        if (count($codes) !== 1) {
            return null;
        }
        $valid = OpenPAComuniItaliani::getCodesFromCodes($codes);
        if (count($valid) !== 1) {
            return null;
        }
        $roma = OpenPAComuniItaliani::getCodesFromNames(['Roma']);
        if (in_array((string)$valid[0], array_map('strval', $roma), true)) {
            return null;
        }

        return (string)$valid[0];
    }

    /**
     * Sceglie tra piu' comuni omonimi usando la provincia ricavata dal SiteURL.
     * Se la sigla manca o non basta restituisce il nome (comportamento
     * precedente: il converter prende tutti gli omonimi) e lascia traccia in
     * `anac_spatial_ambiguous.log`.
     *
     * @param string $name nome del comune che corrisponde a piu' codici
     * @param string[] $codes codici ISTAT degli omonimi
     * @param string $siteUrl valore di SiteSettings.SiteURL
     * @return string codice ISTAT se disambiguato, altrimenti $name
     */
    private static function disambiguateComuneBySiteUrl($name, array $codes, $siteUrl)
    {
        $sigla = self::getProvinceSiglaFromSiteUrl($siteUrl);
        if ($sigla !== null) {
            $filtered = self::filterComuneCodesByProvince($codes, $sigla);
            if (count($filtered) === 1) {
                return $filtered[0];
            }
        }

        $message = sprintf(
            "Comune omonimo '%s' (codici %s) non disambiguabile dal SiteURL '%s' (sigla: %s), uso il nome",
            $name,
            implode(',', $codes),
            $siteUrl,
            $sigla !== null ? $sigla : 'nessuna'
        );
        eZDebug::writeWarning($message, __METHOD__);
        eZLog::write($message, 'anac_spatial_ambiguous.log');

        return $name;
    }

    /**
     * Sigla di provincia (maiuscola) in coda al dominio, es.
     * `www.comune.calliano.tn.it` -> 'TN'. E' solo un candidato: chi la usa la
     * verifica contro la tabella dei comuni. Null se il dominio non e' nella
     * forma `<...>.<due lettere>.it`.
     *
     * @param string $siteUrl
     * @return string|null
     */
    public static function getProvinceSiglaFromSiteUrl($siteUrl)
    {
        $host = strtolower(trim((string)$siteUrl));
        $host = (string)preg_replace('#^https?://#', '', $host);
        $host = (string)preg_replace('#[/:].*$#', '', $host);

        return preg_match('/\.([a-z]{2})\.it$/', $host, $match) ? strtoupper($match[1]) : null;
    }

    /**
     * Vero se `$currentValue` (codici ISTAT separati da '#') e' l'insieme di
     * piu' comuni omonimi e `$resolvedCode` (un solo codice) e' uno di loro:
     * e' il valore che la callable produceva prima di disambiguare per
     * provincia, quindi si puo' sostituire senza toccare scelte manuali.
     *
     * @param string $currentValue
     * @param string $resolvedCode
     * @return bool
     */
    private static function isHomonymsValueContaining($currentValue, $resolvedCode)
    {
        if ($resolvedCode === '' || strpos($resolvedCode, '#') !== false) {
            return false;
        }
        $currentCodes = array_values(array_filter(explode('#', $currentValue), 'strlen'));
        if (count($currentCodes) < 2 || !in_array($resolvedCode, $currentCodes, true)) {
            return false;
        }

        $comuni = OpenPAComuniItaliani::fetchByCodes($currentCodes);
        if (count($comuni) !== count($currentCodes)) {
            return false;
        }
        $normalizedNames = [];
        foreach ($comuni as $comune) {
            $normalizedNames[(string)$comune->attribute('name_normalized')] = true;
        }

        return count($normalizedNames) === 1;
    }

    /**
     * Ripubblica i dataset ANAC ad adesione volontaria il cui campo
     * `spatial` e' ancora il valore di default 'Roma', oppure contiene i
     * codici di piu' comuni omonimi (es. Calliano AT + Calliano TN, prodotto
     * dalla versione precedente di `resolveComuneSpatialName()`) tra cui c'e'
     * quello ora risolto, sostituendolo con
     * quello risolto da `resolveComuneSpatialName()`. Serve a correggere i
     * dataset gia' creati su ambienti dove il modulo e' stato installato
     * prima di questo fix - un fresh install ottiene gia' il valore giusto
     * dal content step (`spatial: $comune_nome`), quindi qui si fa
     * esplicitamente no-op se `spatial` e' gia' diverso da 'Roma' e non e'
     * l'insieme degli omonimi (un redattore potrebbe averlo gia' cambiato a
     * mano).
     *
     * Il datatype `openpacomuniitaliani` salva in `data_text` dei CODICI
     * ISTAT (non il nome), quindi il confronto/scrittura qui va fatto a
     * livello di codice - non si puo' usare `toString()`/`fromString()`
     * del datatype (lavorano solo su codici, nessun fallback per nome:
     * vedi `OpenPAComuniItalianiType::fromString()`), bisogna risolvere i
     * nomi a mano con `OpenPAComuniItaliani::getCodesFromNames()`, stessa
     * logica di `OpenPAComuniItalianiAttributeConverter::set()`.
     *
     * steps:
     *     ...
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::fixAnacDatasetSpatialDefault'
     *         remote_ids:
     *             - iban_pagamenti_informatici_c1
     *             - iban_pagamenti_informatici_c2
     *             - scadenzario_obblighi_amministrativi
     *     ...
     * @param AbstractStepInstaller $step
     */
    public static function fixAnacDatasetSpatialDefault(AbstractStepInstaller $step)
    {
        $remoteIds = $step->getStep()['remote_ids'] ?? [];

        $romaValue = implode('#', OpenPAComuniItaliani::getCodesFromNames(['Roma']));
        if ($romaValue === '') {
            $step->getLogger()->error("Impossibile risolvere il codice comune di 'Roma', skip");

            return;
        }

        $comuneNome = null;
        $comuneValue = null;

        foreach ($remoteIds as $remoteId) {
            $object = eZContentObject::fetchByRemoteID($remoteId);
            if (!$object instanceof eZContentObject) {
                continue;
            }

            $dataMap = $object->dataMap();
            $attribute = $dataMap['spatial'] ?? null;
            if (!$attribute) {
                continue;
            }
            $currentValue = trim((string)$attribute->attribute('data_text'));
            $isRoma = $currentValue === $romaValue;
            // piu' codici: puo' essere l'insieme degli omonimi (verificato dopo aver risolto il comune)
            $maybeHomonyms = !$isRoma && strpos($currentValue, '#') !== false;
            if (!$isRoma && !$maybeHomonyms) {
                continue;
            }

            if ($comuneNome === null) {
                $comuneNome = self::resolveComuneSpatialName();
                // $comuneNome e' un nome oppure, se disambiguato, un codice ISTAT
                $comuneCodes = OpenPAComuniItaliani::getCodesFromCodes([$comuneNome]);
                if (empty($comuneCodes)) {
                    $comuneCodes = OpenPAComuniItaliani::getCodesFromNames([$comuneNome]);
                }
                $comuneValue = implode('#', $comuneCodes);
            }
            if ($comuneValue === '' || $comuneValue === $romaValue) {
                continue;
            }
            if ($maybeHomonyms && !self::isHomonymsValueContaining($currentValue, $comuneValue)) {
                continue;
            }

            $step->getLogger()->info(" - Patch spatial su $remoteId -> $comuneNome");

            $newVersion = $object->createNewVersion(false, true);
            if (!$newVersion instanceof eZContentObjectVersion) {
                throw new Exception("Unable to create a new version for object {$object->attribute('id')}");
            }
            $newVersion->setAttribute('modified', time());
            $newVersion->store();

            foreach ($newVersion->contentObjectAttributes() as $newAttribute) {
                if ($newAttribute->attribute('contentclass_attribute_identifier') === 'spatial') {
                    $newAttribute->setAttribute('data_text', $comuneValue);
                    $newAttribute->store();
                }
            }

            $result = eZOperationHandler::execute('content', 'publish', [
                'object_id' => $newVersion->attribute('contentobject_id'),
                'version' => $newVersion->attribute('version'),
            ]);

            if ($result['status'] != eZModuleOperationInfo::STATUS_CONTINUE) {
                throw new Exception('Publish failed with status ' . var_export($result['status'], true));
            }
        }
    }

    /**
     * Vero se inizio e fine del periodo di riferimento sono valorizzati e cadono nello stesso giorno: e' il
     * segno del vecchio default della classe `dataset` (data di distribuzione), non un periodo scelto da un
     * redattore. Un periodo vero (giorni diversi) o un campo vuoto non vanno toccati.
     */
    public static function shouldClearDefaultPeriod(?int $start, ?int $end): bool
    {
        if (empty($start) || empty($end)) {
            return false;
        }

        return date('Y-m-d', $start) === date('Y-m-d', $end);
    }

    /**
     * Vero se una data salvata vale 0 (01/01/1970): non e' mai una data valida, un campo data vuoto e' NULL.
     *
     * @param int|string|null $raw
     */
    public static function isZeroDate($raw): bool
    {
        return $raw !== null && $raw !== '' && (int)$raw === 0;
    }

    /**
     * Restituisce la definizione del dataset con apiEnabled a true (booleano); il resto resta identico.
     */
    public static function enableDatasetApi(array $definition): array
    {
        $definition['apiEnabled'] = true;

        return $definition;
    }

    /**
     * Sostituisce il nome generico "item" con quello indicato (etichetta del pulsante "Aggiungi ..."); un nome
     * gia' diverso da "item" e' una scelta dell'ente e non si tocca.
     */
    public static function setDatasetItemName(array $definition, string $itemName): array
    {
        if (($definition['itemName'] ?? 'item') === 'item' && $itemName !== '') {
            $definition['itemName'] = $itemName;
        }

        return $definition;
    }

    /**
     * Imposta la descrizione dei campi della definizione csv_resource (testo di aiuto al redattore),
     * sostituendo quella presente: i testi sono quelli della piattaforma.
     *
     * @param array $descriptions [identificatore del campo => descrizione]
     */
    public static function setDatasetFieldDescriptions(array $definition, array $descriptions): array
    {
        foreach ($definition['fields'] ?? [] as $index => $field) {
            $identifier = $field['identifier'] ?? null;
            if ($identifier !== null
                && trim((string)($descriptions[$identifier] ?? '')) !== '') {
                $definition['fields'][$index]['description'] = $descriptions[$identifier];
            }
        }

        return $definition;
    }

    /**
     * Patch mirata dei dataset ANAC distribuiti con valori di default errati (nessun reset, nessun
     * `update: true`: i contenuti sono stati popolati dai redattori):
     * - svuota "Inizio/Fine del periodo di riferimento" se coincidono nello stesso giorno (default della
     *   classe, poi corretto); `issued` e il resto non cambiano;
     * - abilita apiEnabled (inserimento righe dal sito) nella definizione csv_resource;
     * - imposta la descrizione dei campi, sostituendo l'esistente (setDatasetFieldDescriptions).
     * Ripubblica solo se c'e' qualcosa da cambiare. La copertura geografica la sistema
     * fixAnacDatasetSpatialDefault.
     *
     * steps:
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::fixAnacDatasetLegacyDefaults'
     *         remote_ids:
     *             - dati_sui_pagamenti
     *             - corte_dei_conti
     *         item_names:   # opzionale: nome dell'elemento per lingua, solo dove vale ancora "item"
     *             dati_sui_pagamenti: {ita-IT: Pagamento, ger-DE: Zahlung}
     *         field_descriptions:   # opzionale: descrizione dei campi per dataset e lingua (sostituisce l'esistente)
     *             dati_sui_pagamenti: {ita-IT: {anno: '...'}, ger-DE: {anno: '...'}}
     */
    public static function fixAnacDatasetLegacyDefaults(AbstractStepInstaller $step)
    {
        $remoteIds = $step->getStep()['remote_ids'] ?? [];
        $itemNames = $step->getStep()['item_names'] ?? [];
        $fieldDescriptions = $step->getStep()['field_descriptions'] ?? [];

        foreach ($remoteIds as $remoteId) {
            $object = eZContentObject::fetchByRemoteID($remoteId);
            if (!$object instanceof eZContentObject) {
                continue;
            }

            // attributi da cambiare: [identifier, language] => ...
            $clearLanguages = [];
            $apiAttributes = [];
            $periods = [];
            $allAttributes = [];
            foreach ($object->availableLanguages() as $languageCode) {
                $allAttributes = array_merge(
                    $allAttributes,
                    $object->contentObjectAttributes(true, $object->attribute('current_version'), $languageCode, false)
                );
            }
            foreach ($allAttributes as $attribute) {
                $identifier = $attribute->attribute('contentclass_attribute_identifier');
                $language = $attribute->attribute('language_code');
                if ($identifier === 'start_date' || $identifier === 'end_date') {
                    $raw = $attribute->attribute('data_int');
                    $periods[$language][$identifier] = $raw === null ? null : (int)$raw;
                    if (self::isZeroDate($raw)) {
                        // 0 = 01/01/1970, mai una data valida: un campo vuoto e' NULL
                        $clearLanguages[$language] = true;
                    }
                } elseif ($identifier === 'csv_resource') {
                    $definition = json_decode((string)$attribute->attribute('data_text'), true);
                    $newName = $itemNames[$remoteId][$language] ?? '';
                    $newDescriptions = $fieldDescriptions[$remoteId][$language] ?? [];
                    if (is_array($definition)
                        && (($definition['apiEnabled'] ?? false) !== true
                            || self::setDatasetItemName($definition, $newName) !== $definition
                            || self::setDatasetFieldDescriptions($definition, $newDescriptions) !== $definition)) {
                        $apiAttributes[$language] = true;
                    }
                }
            }
            foreach ($periods as $language => $period) {
                if (self::shouldClearDefaultPeriod($period['start_date'] ?? null, $period['end_date'] ?? null)) {
                    $clearLanguages[$language] = true;
                }
            }

            $languagesToPatch = array_keys($clearLanguages + $apiAttributes);
            if (empty($languagesToPatch)) {
                continue;
            }

            // una nuova versione per lingua: createNewVersion senza lingua tocca solo quella iniziale
            foreach ($languagesToPatch as $languageCode) {
                $step->getLogger()->info(" - Patch periodo/apiEnabled/descrizioni su $remoteId ($languageCode)");

                $object = eZContentObject::fetchByRemoteID($remoteId);
                $newVersion = $object->createNewVersionIn($languageCode, $languageCode, false, true);
                if (!$newVersion instanceof eZContentObjectVersion) {
                    throw new Exception("Unable to create a new version for object {$object->attribute('id')}");
                }
                $newVersion->setAttribute('modified', time());
                $newVersion->store();

                foreach ($newVersion->contentObjectAttributes($languageCode) as $newAttribute) {
                    $identifier = $newAttribute->attribute('contentclass_attribute_identifier');
                    if (($identifier === 'start_date' || $identifier === 'end_date') && isset($clearLanguages[$languageCode])) {
                        $newAttribute->setAttribute('data_int', null);
                        $newAttribute->store();
                    } elseif ($identifier === 'csv_resource' && isset($apiAttributes[$languageCode])) {
                        $definition = json_decode((string)$newAttribute->attribute('data_text'), true);
                        if (is_array($definition)) {
                            $definition = self::enableDatasetApi($definition);
                            $definition = self::setDatasetItemName($definition, $itemNames[$remoteId][$languageCode] ?? '');
                            $definition = self::setDatasetFieldDescriptions($definition, $fieldDescriptions[$remoteId][$languageCode] ?? []);
                            $newAttribute->setAttribute('data_text', json_encode($definition));
                            $newAttribute->store();
                        }
                    }
                }

                $result = eZOperationHandler::execute('content', 'publish', [
                    'object_id' => $newVersion->attribute('contentobject_id'),
                    'version' => $newVersion->attribute('version'),
                ]);

                if ($result['status'] != eZModuleOperationInfo::STATUS_CONTINUE) {
                    throw new Exception('Publish failed with status ' . var_export($result['status'], true));
                }
            }
        }
    }

    /**
     * Converte un campo di un dataset gia' installato (es. "importo" nato come testo) nel tipo "amount" o
     * "percentage", righe comprese, con la logica di occustomfind (OpendataDatasetFieldConversion, la stessa dello
     * script bin/php/convert_dataset_field_type.php; legge anche il formato inglese "1000.00" e "1,550.33").
     *
     * Converte solo se e' sicuro e lo scrive nel log dell'installer, senza mai bloccare l'installazione:
     * - nessuna riga rifiutata e nessuna che cambi significato rispetto all'export ANAC storico (es. "1.000"): si
     *   converte (backup in var/<vardir>/dataset_conversion_backup, reindicizzazione, verifica finale);
     * - altrimenti il dataset resta com'e' e il log dice quante righe, con il comando per il report a mano.
     * Idempotente: se il campo e' gia' del tipo giusto non fa nulla.
     *
     * steps:
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::convertDatasetFieldType'
     *         remote_ids:
     *             - dati_sui_pagamenti
     *         field: importo
     *         field_type: amount   # amount | percentage
     */
    public static function convertDatasetFieldType(AbstractStepInstaller $step)
    {
        $stepData = $step->getStep();
        $remoteIds = $stepData['remote_ids'] ?? [];
        $field = (string)($stepData['field'] ?? '');
        $fieldType = (string)($stepData['field_type'] ?? '');
        $logger = $step->getLogger();

        if (!class_exists('OpendataDatasetFieldConversion')) {
            $logger->warning("convertDatasetFieldType: occustomfind non e' aggiornato (manca OpendataDatasetFieldConversion), saltato");

            return;
        }

        foreach ($remoteIds as $remoteId) {
            $object = eZContentObject::fetchByRemoteID($remoteId);
            if (!$object instanceof eZContentObject) {
                continue;
            }
            $objectId = (int)$object->attribute('id');
            $label = "dataset $remoteId (oggetto $objectId), campo $field -> $fieldType";

            try {
                $attributes = OpendataDatasetFieldConversion::findAttributes($object);
                $problem = OpendataDatasetFieldConversion::checkDefinitions($attributes, $field, $fieldType);
                if ($problem !== null) {
                    $logger->warning("Conversione saltata, $label: $problem");
                    continue;
                }

                $repository = OpendataDatasetFieldConversion::repositoryIdentifier(reset($attributes), $objectId);
                $rows = OpendataDatasetFieldConversion::loadRows($repository);
                $analysis = OpendataDatasetFieldConverter::analyze($rows, $field, $fieldType, [
                    'accept_english_decimals' => true,
                ]);
                $summary = $analysis['summary'];

                if (OpendataDatasetFieldConversion::isAlreadyTyped($attributes, $field, $fieldType)
                    && empty(OpendataDatasetFieldConverter::updates($analysis))) {
                    $logger->info("Conversione non necessaria, $label: gia' fatta");
                    continue;
                }

                $manual = "php extension/occustomfind/bin/php/convert_dataset_field_type.php -s<siteaccess> --object=$objectId"
                    . " --field=$field --type=$fieldType --accept-english-decimals --report=/tmp/$remoteId-$field.csv";
                if (!$analysis['can_apply']) {
                    $logger->warning(
                        "Conversione NON eseguita, $label: {$summary['rejected']} righe su {$summary['total']} non"
                        . " convertibili, il dataset resta com'e'. Correggerle e rilanciare l'installer, oppure"
                        . " vedere il dettaglio con: $manual"
                    );
                    continue;
                }
                if ($summary['meaning_changed'] > 0) {
                    $logger->warning(
                        "Conversione NON eseguita, $label: {$summary['meaning_changed']} righe cambierebbero valore"
                        . " rispetto all'export ANAC storico (es. \"1.000\"), da controllare a mano: $manual"
                    );
                    continue;
                }

                $result = OpendataDatasetFieldConversion::apply(
                    $objectId,
                    $attributes,
                    $repository,
                    $field,
                    $fieldType,
                    $rows,
                    $analysis
                );
                if ($result['verified']) {
                    $logger->info(
                        "Conversione eseguita, $label: {$result['updated']} righe riscritte"
                        . " ({$summary['english']} lette dal formato inglese), {$result['indexed']} reindicizzate,"
                        . " backup in {$result['backup_file']}"
                    );
                } else {
                    $logger->error(
                        "Conversione eseguita ma verifica finale NON superata, $label: da riscrivere {$result['left']},"
                        . " rifiutate {$result['rejected']}, indicizzate {$result['indexed']} su {$result['total']}."
                        . " Per annullare: --restore={$result['backup_file']}"
                    );
                }
            } catch (Throwable $e) {
                $logger->error("Conversione fallita, $label: " . $e->getMessage());
            }
        }
    }

    /**
     * Nasconde un contenuto esistente (stato privacy.private) e redirige il
     * suo path pubblico naturale verso un altro nodo, con un redirect 301
     * nativo eZ (eZURLAliasML::storePath(), action 'eznode:', $aliasRedirects
     * = true) - usato per ritirare pagine sostituite da una pagina unificata
     * senza rompere link esterni gia' indicizzati che puntavano al vecchio
     * path (es. motori di ricerca, altri siti che linkano la vecchia pagina).
     *
     * Il path da redirigere e' quello GIA' assegnato al nodo al momento in
     * cui questo step gira - catturato PRIMA di cambiare stato, cosi' non
     * dipende da come l'alias verrebbe (ri)calcolato dopo (in pratica lo
     * stato privacy non tocca l'alias esistente, ma e' piu' sicuro leggerlo
     * prima di qualunque mutazione).
     *
     * Rischio noto e accettato (vedi spec): se in futuro questo contenuto
     * venisse ripubblicato/modificato manualmente, eZ potrebbe rigenerare un
     * alias naturale e sovrascrivere silenziosamente questo redirect - nel
     * caso peggiore si torna ad "accesso negato" (stato privato), mai al
     * contenuto riesposto.
     *
     * steps:
     *     ...
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::hideContentWithRedirect'
     *         remote_id: 280fb2af7960538a94d877f404f67a61
     *         redirect_to_remote_id: d6e4140acc20a01a7dda910b1a27e714
     *     ...
     *
     * @param AbstractStepInstaller $step
     * @throws Exception se remote_id o redirect_to_remote_id non risolvono a un oggetto/nodo
     */
    public static function hideContentWithRedirect(AbstractStepInstaller $step)
    {
        $stepData = $step->getStep();
        $remoteId = $stepData['remote_id'];
        $redirectToRemoteId = $stepData['redirect_to_remote_id'];

        $object = eZContentObject::fetchByRemoteID($remoteId);
        if (!$object instanceof eZContentObject) {
            throw new Exception("hideContentWithRedirect: oggetto con remote_id '$remoteId' non trovato");
        }
        $node = $object->attribute('main_node');
        if (!$node instanceof eZContentObjectTreeNode) {
            throw new Exception("hideContentWithRedirect: main_node non trovato per remote_id '$remoteId'");
        }

        // Guardia aggiunta dopo la review finale whole-branch: removeByAction()
        // sotto fa un DELETE secco delle righe alias di QUESTO nodo
        // (ezurlalias_ml WHERE action = 'eznode:<source>') - le righe dei
        // nodi figli non vengono toccate, ma il loro campo 'parent' continua
        // a puntare a un id di riga che non esiste piu'. A runtime,
        // eZURLAliasML::fetchPathByActionList() non trova piu' il segmento
        // di path del genitore e l'url del figlio smette di risolvere
        // (verificato nel kernel: pathWithNames() ricade su
        // 'content/view/full/<id>', loggando un errore) - un 404 silenzioso
        // per qualunque contenuto pubblicato sotto la pagina legacy, esattamente
        // l'opposto di quello per cui questo metodo esiste (non rompere link
        // esterni gia' indicizzati). childrenCount(false) ignora le policy
        // dell'utente corrente (conta tutti i figli, anche quelli nascosti) -
        // l'installer gira con un utente admin, ma il parametro esplicito non
        // deve dipendere da quale utente lo esegue.
        if ($node->childrenCount(false) > 0) {
            $privacyStates = OpenPABase::initStateGroup('privacy', ['private']);
            $privateStateId = (int)$privacyStates['privacy.private']->attribute('id');
            $currentStateIdArray = array_map('intval', (array)$object->attribute('state_id_array'));
            if (!in_array($privateStateId, $currentStateIdArray, true)) {
                eZContentOperationCollection::updateObjectState($object->attribute('id'), [$privateStateId]);
                eZContentOperationCollection::registerSearchObject($object->attribute('id'));
            }
            $step->getLogger()->error(
                " - '{$object->attribute('name')}' ha figli nell'albero (childrenCount=" . $node->childrenCount(false) . "):"
                . " impostato privato MA redirect NON creato per non rompere gli url dei figli - verificare manualmente"
            );

            return;
        }

        // Idempotenza: NON basta controllare lo stato privacy. Un oggetto
        // puo' essere gia' privacy.private per un motivo del tutto
        // scollegato da questo step (stato ereditato, modifica manuale,
        // ecc.) PRIMA che questo step giri mai - in quel caso fermarsi solo
        // perche' "gia' privato" lascerebbe la pagina nascosta ma MAI
        // redirezionata, rompendo silenziosamente i link esterni gia'
        // indicizzati (il motivo stesso per cui questo metodo esiste).
        //
        // Va quindi verificata un'evidenza specifica del nodo sorgente, non
        // ricostruita a posteriori: l'unico modo in cui il nodo perde il
        // proprio alias "naturale" (action 'eznode:<source>', vedi
        // removeByAction sotto) e' che questo stesso metodo l'abbia gia'
        // eseguito con successo in passato - nient'altro in questo flusso
        // tocca quell'alias. E' quindi un segnale affidabile e specifico per
        // QUESTO nodo (a differenza, ad esempio, del provare a ricostruire
        // $currentPath per confrontarlo con un redirect esistente: il path
        // "generato al volo" da eZ quando l'alias naturale manca non e'
        // garantito identico al testo originale - verificato empiricamente,
        // produce un path diverso tipo '<node_id>' invece del nome, quindi
        // inutilizzabile come chiave di confronto stabile tra esecuzioni).
        //
        // Rischio residuo accettato: se qualcos'altro, al di fuori di questo
        // metodo, rimuovesse l'alias naturale del nodo sorgente SENZA mai
        // aver creato il redirect (scenario non previsto in questo flusso),
        // e l'oggetto risultasse anche privato per altri motivi, il guard
        // salterebbe erroneamente la creazione del redirect - stesso ordine
        // di grandezza del rischio gia' documentato sopra per la
        // rigenerazione manuale dell'alias.
        //
        // IMPORTANTE: questo controllo va fatto PRIMA di risolvere
        // redirect_to_remote_id (sotto) - su una vera riesecuzione a vuoto
        // (sorgente gia' privata e gia' redirezionata) il target potrebbe
        // nel frattempo non esistere piu' (rimosso, remote_id cambiato,
        // ecc.): un no-op genuino non deve dipendere dal target e non deve
        // lanciare eccezioni solo perche' il target non risolve piu' -
        // trovato in review, la versione precedente di questo fix risolveva
        // il target PRIMA del guard (serviva solo per includere
        // $targetNodeId nel messaggio di log del no-op), trasformando una
        // riesecuzione sicura in un errore fatale.
        $sourceHasNaturalAlias = !empty(eZURLAliasML::fetchByAction('eznode', $node->attribute('node_id')));

        $privacyStates = OpenPABase::initStateGroup('privacy', ['private']);
        $privateStateId = (int)$privacyStates['privacy.private']->attribute('id');
        // Nota: 'state_id_array' e' keyed by group_id (non da state id), coi
        // valori assegnati come STRINGHE (driver DB) - un confronto stretto
        // in_array(..., true) contro un (int) non avrebbe mai potuto
        // matchare. Normalizzato con array_map('intval', ...) - bug scoperto
        // durante lo sviluppo scrivendo il test.
        $currentStateIdArray = array_map('intval', (array)$object->attribute('state_id_array'));
        $alreadyPrivate = in_array($privateStateId, $currentStateIdArray, true);

        if ($alreadyPrivate && !$sourceHasNaturalAlias) {
            $step->getLogger()->info(" - '{$object->attribute('name')}' e' gia' privato con redirect attivo: nessuna modifica");

            return;
        }

        // Risolto solo da qui in poi: non serve al guard sopra (vedi nota),
        // e una riesecuzione a vuoto non deve dipendere dalla sua esistenza.
        $targetObject = eZContentObject::fetchByRemoteID($redirectToRemoteId);
        if (!$targetObject instanceof eZContentObject) {
            throw new Exception("hideContentWithRedirect: oggetto con remote_id '$redirectToRemoteId' (redirect_to_remote_id) non trovato");
        }
        $targetNodeId = (int)$targetObject->attribute('main_node_id');

        // Catturato PRIMA di cambiare stato/rimuovere l'alias: a questo
        // punto del flusso $sourceHasNaturalAlias e' per forza true (altrimenti
        // si sarebbe gia' usciti sopra), quindi questo e' ancora l'alias
        // naturale genuino - il path pubblico su cui un link esterno gia'
        // esistente punta oggi.
        $currentPath = trim($node->attribute('url_alias'), '/');

        // Riga canonica (is_original=1, is_alias=0) dell'alias GIA' esistente
        // del nodo target: serve come $linkID per storePath() sotto. Senza
        // questo, passando action='eznode:<target>' con linkID=false,
        // storePath() interpreta la chiamata come "il nodo con questa
        // action si e' spostato qui" e STORICIZZA silenziosamente l'alias
        // REALE del target (lo trasforma in redirect verso il nostro path)
        // - verificato empiricamente: comportamento distruttivo, scoperto
        // durante lo sviluppo di questo metodo. Passando invece l'id di
        // questa riga come linkID, storePath() crea una entry is_alias=1
        // indipendente che a runtime (eZURLAliasML::translate()) risolve
        // sempre l'action verso la riga is_original=1 corrente, con un
        // redirect 301 - senza mai toccare l'alias reale del target.
        $targetAliasRows = eZURLAliasML::fetchByAction('eznode', $targetNodeId);
        if (empty($targetAliasRows)) {
            throw new Exception("hideContentWithRedirect: nessun url alias esistente per il nodo target $targetNodeId (redirect_to_remote_id '$redirectToRemoteId')");
        }
        $targetAliasId = (int)reset($targetAliasRows)->attribute('id');

        $step->getLogger()->info(" - Nascondo '{$object->attribute('name')}' (stato privato) e redirigo '$currentPath' -> nodo $targetNodeId");

        eZContentOperationCollection::updateObjectState($object->attribute('id'), [$privateStateId]);
        eZContentOperationCollection::registerSearchObject($object->attribute('id'));

        // $currentPath e' ancora occupato dall'alias "naturale" del nodo
        // sorgente (is_original=1, action 'eznode:<source>'): storePath()
        // rifiuta di sovrascrivere un'entry is_original=1 con una action
        // diversa (restituisce LINK_ALREADY_TAKEN, loggato ma senza
        // lanciare eccezioni) a meno di autoAdjustName=true, che pero'
        // rinominerebbe il nuovo path invece di riusare quello originale.
        // Va quindi liberato esplicitamente prima - stesso meccanismo
        // usato dal kernel stesso quando un nodo viene rimosso
        // definitivamente dall'albero (eZContentObjectTreeNode::removeNode(),
        // kernel/classes/ezcontentobjecttreenode.php).
        eZURLAliasML::removeByAction('eznode', $node->attribute('node_id'));

        // linkID=$targetAliasId (non false, vedi sopra): crea un vero
        // redirect 301 (is_alias=1, alias_redirects=1) sul path originale,
        // verso l'action del target - risolta dinamicamente a runtime,
        // senza toccare l'alias reale del target.
        // cleanupElements=true (default, a differenza di ExportPublisher che
        // lo forza a false per i nomi file con punti): $currentPath e' un
        // normale path di pagina, gia' pulito, nessun punto da preservare.
        eZURLAliasML::storePath($currentPath, 'eznode:' . $targetNodeId, false, $targetAliasId, true, false, true, false, true, true);
    }

    /**
     * remote_id della pagina "Tipologie di procedimento" del profilo C1
     * (Amministrazione trasparente > Attivita' e procedimenti).
     */
    const PROCEDIMENTI_PAGE_REMOTE_ID_C1 = 'a8ba76963914fcf6f41adfc6fc979232';

    /**
     * Id del nodo della pagina "Tipologie di procedimento" (C1), per la
     * limitazione `Node` di una policy (ruolo "Editor Procedimenti Amministrativi",
     * modulo trasparenza-additional-anac-schemes).
     *
     * Serve al posto di `node_id_from_remote_id()` perche' l'installer valuta le
     * variabili all'avvio, senza gestire gli errori: quella funzione lancia
     * un'eccezione se la pagina non esiste e fermerebbe l'intero modulo. Qui,
     * a pagina mancante, si restituisce 0 (nessun nodo) e `content_exists()`
     * decide se eseguire gli step.
     *
     * steps:
     *     variables:
     *         -   name: procedimenti_page_node
     *             value: 'BootstrapItaliaInstallerUtils::resolveProcedimentiPageNodeId'
     *
     * @return int
     */
    public static function resolveProcedimentiPageNodeId()
    {
        $node = self::fetchMainNodeByRemoteId(self::PROCEDIMENTI_PAGE_REMOTE_ID_C1);

        return $node instanceof eZContentObjectTreeNode ? (int)$node->attribute('node_id') : 0;
    }

    /**
     * Percorso del nodo della pagina "Tipologie di procedimento" (C1), per la
     * limitazione `Subtree` di una policy (es. "/1/2/1432/1442/1502/"). Stessa
     * logica di resolveProcedimentiPageNodeId(): a pagina mancante, stringa vuota.
     *
     * steps:
     *     variables:
     *         -   name: procedimenti_page_path_string
     *             value: 'BootstrapItaliaInstallerUtils::resolveProcedimentiPagePathString'
     *
     * @return string
     */
    public static function resolveProcedimentiPagePathString()
    {
        $node = self::fetchMainNodeByRemoteId(self::PROCEDIMENTI_PAGE_REMOTE_ID_C1);

        return $node instanceof eZContentObjectTreeNode ? (string)$node->attribute('path_string') : '';
    }

    /**
     * @param string $remoteId
     * @return eZContentObjectTreeNode|null
     */
    public static function fetchMainNodeByRemoteId($remoteId)
    {
        $object = eZContentObject::fetchByRemoteID((string)$remoteId);
        if (!$object instanceof eZContentObject) {
            return null;
        }
        $node = $object->mainNode();

        return $node instanceof eZContentObjectTreeNode ? $node : null;
    }

    const PIANIFICAZIONE_PAGE_REMOTE_ID_C1 = '47b6cf9a122fde963b54f1c79a3d033b';

    /**
     * Node id della pagina C1 "Pianificazione e governo del territorio" (art.39), per la limitazione `Node`
     * di una policy. A pagina mancante si restituisce 0 (nessun nodo): `content_exists()` decide se eseguire gli step.
     *
     * steps:
     *     variables:
     *         -   name: pianificazione_page_node
     *             value: 'BootstrapItaliaInstallerUtils::resolvePianificazionePageNodeId'
     *
     * @return int
     */
    public static function resolvePianificazionePageNodeId()
    {
        $node = self::fetchMainNodeByRemoteId(self::PIANIFICAZIONE_PAGE_REMOTE_ID_C1);

        return $node instanceof eZContentObjectTreeNode ? (int)$node->attribute('node_id') : 0;
    }

    /**
     * Percorso del nodo della pagina "Pianificazione e governo del territorio" (C1), per la limitazione `Subtree`
     * di una policy. Stessa logica di resolvePianificazionePageNodeId(): a pagina mancante, stringa vuota.
     *
     * @return string
     */
    public static function resolvePianificazionePagePathString()
    {
        $node = self::fetchMainNodeByRemoteId(self::PIANIFICAZIONE_PAGE_REMOTE_ID_C1);

        return $node instanceof eZContentObjectTreeNode ? (string)$node->attribute('path_string') : '';
    }

    /**
     * Righe di `$seed` non ancora presenti in `$existing`, confrontate per `link` (senza spazi e senza distinguere
     * maiuscole): rilanciare il modulo non crea duplicati e una riga cambiata dal redattore (stesso link) non viene
     * riscritta. Una riga senza link non e' mai considerata presente. Righe uguali nel seed contano una volta.
     *
     * @param array[] $existing righe gia' nel dataset
     * @param array[] $seed righe da garantire
     * @return array[] righe del seed da inserire, nell'ordine del seed
     */
    public static function missingRows(array $existing, array $seed): array
    {
        $normalize = function ($row) {
            return mb_strtolower(trim((string)($row['link'] ?? '')), 'UTF-8');
        };

        $known = [];
        foreach ($existing as $row) {
            $link = $normalize($row);
            if ($link !== '') {
                $known[$link] = true;
            }
        }

        $missing = [];
        foreach ($seed as $row) {
            $link = $normalize($row);
            if ($link === '' || !isset($known[$link])) {
                $missing[] = $row;
            }
            if ($link !== '') {
                $known[$link] = true;
            }
        }

        return $missing;
    }

    /**
     * Inserisce nel dataset (attributo `csv_resource`) le righe iniziali che mancano, per esempio i due riferimenti
     * normativi validi per tutti i Comuni (cms#484). Le righe si inseriscono con lo stesso storage dei pulsanti
     * "Aggiungi ..." (database e indice Solr). Idempotente: vedi missingRows(). Dataset assente: avviso e si prosegue.
     * Non rilegge e non riscrive le righe gia' presenti.
     *
     * steps:
     *     -   type: php_callable
     *         identifier: 'BootstrapItaliaInstallerUtils::seedDatasetRows'
     *         remote_id: riferimenti_normativi
     *         rows:
     *             -   {riferimento: '...', link: 'https://...'}
     */
    public static function seedDatasetRows(AbstractStepInstaller $step)
    {
        $stepData = $step->getStep();
        $remoteId = $stepData['remote_id'] ?? '';
        $seed = $stepData['rows'] ?? [];
        $logger = $step->getLogger();

        $object = eZContentObject::fetchByRemoteID($remoteId);
        if (!$object instanceof eZContentObject) {
            $logger->warning(" - seedDatasetRows: dataset $remoteId non trovato, nessuna riga inserita");

            return;
        }
        $dataMap = $object->dataMap();
        if (!isset($dataMap['csv_resource'])) {
            $logger->warning(" - seedDatasetRows: il contenuto $remoteId non ha l'attributo csv_resource, nessuna riga inserita");

            return;
        }
        $attribute = $dataMap['csv_resource'];

        $existing = [];
        $repository = 'dataset-csv_resource-' . (int)$object->attribute('id');
        $offset = 0;
        $limit = 500;
        do {
            $list = OcOpendataDataset::fetchObjectList(
                OcOpendataDataset::definition(),
                null,
                ['repository' => $repository],
                ['created_at' => 'asc', 'guid' => 'asc'],
                ['offset' => $offset, 'length' => $limit]
            );
            foreach ($list as $row) {
                $existing[] = (array)json_decode($row->attribute('data'), true);
            }
            $offset += $limit;
        } while (count($list) == $limit);

        $missing = self::missingRows($existing, $seed);
        if (empty($missing)) {
            $logger->info(" - seedDatasetRows: $remoteId ha gia' tutte le righe iniziali");

            return;
        }

        /** @var OpendataDatasetDefinition $definition */
        $definition = $attribute->content();
        // L'installer e' un'operazione di sistema: non dipende dai permessi dell'utente che lo lancia.
        $definition->setCanEdit(true);
        foreach ($missing as $row) {
            $definition->createDataset(new OpendataDataset($row, $attribute, $definition));
            $logger->info(" - seedDatasetRows: $remoteId, aggiunta la riga '" . ($row['riferimento'] ?? $row['link'] ?? '') . "'");
        }
        eZContentCacheManager::clearContentCacheIfNeeded($object->attribute('id'));
    }

    /**
     * Classi del gruppo "Amministrazione trasparente" che fanno parte del modello
     * standard (C1 e relativi moduli): non sono "custom" e non vanno nel ruolo
     * "Editor Trasparenza Trentino".
     */
    const TRASPARENZA_MODEL_CLASSES = [
        'trasparenza', 'pagina_trasparenza', 'nota_trasparenza', 'document', 'public_person',
        'folder', 'file', 'link', 'dataset', 'bando', 'dataset_lotto', 'lotto',
        'partecipazione_societaria', 'administrative_procedure', 'urban_proposal', 'urban_variant',
    ];

    const TRASPARENZA_TRENTINO_ROLE = 'Editor Trasparenza Trentino';

    /**
     * Classi del vecchio albero di Amministrazione trasparente (script di migrazione del Consorzio):
     * sono custom anche se non stanno nel gruppo di classi "Amministrazione trasparente".
     * Contano solo quelle che esistono davvero sul sito.
     */
    const TRASPARENZA_LEGACY_CLASSES = [
        'concorso', 'ente_controllato', 'tasso_assenza', 'regolamento', 'procedimento',
        'deliberazione', 'determinazione', 'sovvenzione_contributo', 'disciplinare',
        'conferimento_incarico', 'decreto_sindacale', 'ordinanza', 'consulenza', 'piano_progetto',
        'bilancio_di_previsione', 'bilancio_di_settore', 'rendiconto',
        // presenti nel gruppo sui siti del Consorzio (es. Bedollo) e fuori dallo script originale
        'dipendente', 'organo_politico', 'politico', 'gruppo_consiliare', 'organigramma', 'albo_elenco', 'modulo',
    ];

    /**
     * Policy del ruolo "Editor Trasparenza Trentino": sulle sole classi custom, eliminare e
     * nascondere (pubblico/privato) nel sottoalbero di Amministrazione trasparente.
     * Logica pura, nessuna dipendenza da eZ Publish.
     *
     * @param int[] $classIds id delle classi custom
     * @param string $subtreePath path_string della radice di Amministrazione trasparente
     * @param int[] $privacyStateIds id degli stati privacy pubblico e privato
     * @return array[] policy nel formato di eZRole::appendPolicy (vuoto se non ci sono classi)
     */
    public static function buildTrasparenzaTrentinoPolicies(array $classIds, $subtreePath, array $privacyStateIds)
    {
        $classIds = array_values(array_unique(array_map('intval', $classIds)));
        $privacyStateIds = array_values(array_unique(array_map('intval', $privacyStateIds)));
        sort($classIds);
        if (empty($classIds) || (string)$subtreePath === '' || count($privacyStateIds) !== 2) {
            return [];
        }

        return [
            [
                'ModuleName' => 'content',
                'FunctionName' => 'remove',
                'Limitation' => [
                    'Class' => $classIds,
                    'Subtree' => [$subtreePath],
                ],
            ],
            [
                'ModuleName' => 'state',
                'FunctionName' => 'assign',
                'Limitation' => [
                    'Class' => $classIds,
                    'User_Subtree' => [$subtreePath],
                    'StateGroup_privacy' => $privacyStateIds,
                    'NewState' => $privacyStateIds,
                ],
            ],
        ];
    }

    /**
     * Classi custom: quelle del gruppo "Amministrazione trasparente" fuori dal modello standard.
     *
     * @return array identifier => id
     */
    public static function detectTrasparenzaCustomClasses()
    {
        $result = [];
        $group = eZContentClassGroup::fetchByName('Amministrazione trasparente');
        if ($group instanceof eZContentClassGroup) {
            $classList = eZContentClassClassGroup::fetchClassListByGroups(
                eZContentClass::VERSION_STATUS_DEFINED,
                // id scalare: con un array il kernel lo annida in un altro array e la ricerca sbaglia
                (int)$group->attribute('id')
            );
            foreach ($classList as $class) {
                if ($class instanceof eZContentClass) {
                    $result[$class->attribute('identifier')] = (int)$class->attribute('id');
                }
            }
        }
        foreach (self::TRASPARENZA_LEGACY_CLASSES as $identifier) {
            $id = (int)eZContentClass::classIDByIdentifier($identifier);
            if ($id > 0) {
                $result[$identifier] = $id;
            }
        }
        foreach (self::TRASPARENZA_MODEL_CLASSES as $identifier) {
            unset($result[$identifier]);
        }
        ksort($result);

        return $result;
    }

    /**
     * Riscrive le policy del ruolo "Editor Trasparenza Trentino" (e solo di quello) in base alle
     * classi custom del sito. Idempotente; senza classi custom il ruolo resta senza policy.
     * Non assegna il ruolo a nessuno: l'assegnazione la fa lo step "role" dell'installer.
     *
     * @return array le classi custom trovate (identifier => id)
     */
    public static function syncEditorTrasparenzaTrentino(AbstractStepInstaller $step = null, $dryRun = false)
    {
        $logger = $step ? $step->getLogger() : null;
        $log = function ($message) use ($logger) {
            if ($logger) {
                $logger->info($message);
            } else {
                eZCLI::instance()->output($message);
            }
        };

        $role = eZRole::fetchByName(self::TRASPARENZA_TRENTINO_ROLE);
        if (!$role instanceof eZRole) {
            if ($dryRun) {
                $log('Role ' . self::TRASPARENZA_TRENTINO_ROLE . ' does not exist (would be created)');
            } else {
                $role = eZRole::create(self::TRASPARENZA_TRENTINO_ROLE);
                $role->store();
            }
        }

        $classes = self::detectTrasparenzaCustomClasses();
        $policies = [];
        $root = eZContentObject::fetchByRemoteID('5399ef12f98766b90f1804e5d52afd75');
        $rootNode = $root instanceof eZContentObject ? $root->mainNode() : null;
        $stateGroup = eZContentObjectStateGroup::fetchByIdentifier('privacy');
        $stateIds = [];
        if ($stateGroup instanceof eZContentObjectStateGroup) {
            foreach (['public', 'private'] as $stateIdentifier) {
                $state = $stateGroup->stateByIdentifier($stateIdentifier);
                if ($state instanceof eZContentObjectState) {
                    $stateIds[] = (int)$state->attribute('id');
                }
            }
        }
        if ($rootNode instanceof eZContentObjectTreeNode) {
            $policies = self::buildTrasparenzaTrentinoPolicies($classes, $rootNode->attribute('path_string'), $stateIds);
        } elseif (!empty($classes)) {
            $log('Amministrazione trasparente root not found: no policy written');
        }

        $log(self::TRASPARENZA_TRENTINO_ROLE . ': ' . count($classes) . ' custom classes (' . implode(', ', array_keys($classes)) . '), ' . count($policies) . ' policies');
        if (!$dryRun && $role instanceof eZRole) {
            $role->removePolicies();
            foreach ($policies as $policy) {
                $role->appendPolicy($policy['ModuleName'], $policy['FunctionName'], $policy['Limitation']);
            }
        }

        return $classes;
    }
}
