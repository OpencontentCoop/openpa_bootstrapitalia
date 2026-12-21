<?php

use Opencontent\OpenApi\OperationFactory\GetOperationFactory;
use Opencontent\OpenApi\EndpointFactory;
use erasys\OpenApi\Spec\v3 as OA;
use Opencontent\OpenApi\OperationFactory\CacheAwareInterface;

class ServiceCategoryOperationFactory extends GetOperationFactory implements CacheAwareInterface
{
    private $allServiceObject = null;

    public function setResponseHeaders(EndpointFactory $endpointFactory, ezpRestMvcResult $result): void
    {
        if ($this->allServiceObject instanceof eZContentObject) {
            $nodeID = $this->allServiceObject->mainNodeID();
            header("Cache-Control: public, must-revalidate, max-age=10, s-maxage=259200"); //@todo make configurable
            header("X-Cache-Tags: node-{$nodeID}");
            header("Vary: Accept-Language");
        }
    }

    public function hasResponseHeaders(EndpointFactory $endpointFactory, ezpRestMvcResult $result): bool
    {
        return $this->allServiceObject instanceof eZContentObject;
    }

    public function handleCurrentRequest(EndpointFactory $endpointFactory)
    {
        $path = $endpointFactory->getBaseUri() . $endpointFactory->getPath();

        $result = new \ezpRestMvcResult();
        $result->variables = [
            'items' => [],
            'self' => $path,
            'next' => null,
            'prev' => null,
            'count' => 0,
        ];
        $this->allServiceObject = eZContentObject::fetchByRemoteID('all-services');
        if ($this->allServiceObject instanceof eZContentObject) {
            $tagMenu = (array)OpenPAMenuTool::getTreeMenu([
                'root_node_id' => $this->allServiceObject->mainNodeID(),
                'scope' => 'side_menu',
                'hide_empty_tag' => true,
                'hide_empty_tag_callback',
                ['OpenPABootstrapItaliaOperators', 'tagTreeHasContents'],
            ]);
            $locale = $this->getCurrentRequestLanguage();
            foreach ($tagMenu['children'] as $item) {
                $result->variables['items'][] = $this->serializeCategory($item['item'], $locale);
            }
            $result->variables['count'] = count($result->variables['items']);
        }

        return $result;
    }

    /**
     * Nome e descrizione sono letti nella lingua della richiesta (Accept-Language),
     * come negli altri endpoint, senza cambiare siteaccess.
     * La descrizione e' null se non esiste per quella lingua.
     */
    private function serializeCategory(array $menuItem, string $locale): array
    {
        $name = $menuItem['name'];
        $description = null;

        $tag = eZTagsObject::fetchByRemoteID($menuItem['remote_id']);
        if ($tag instanceof eZTagsObject) {
            $name = $tag->getKeyword($locale) ?: $name;
            $tagDescription = eZTagsDescription::fetchObject(
                eZTagsDescription::definition(),
                null,
                [
                    'keyword_id' => $tag->attribute('id'),
                    'locale' => $locale,
                ]
            );
            if ($tagDescription instanceof eZTagsDescription) {
                $text = trim((string)$tagDescription->attribute('description_text'));
                $description = $text !== '' ? $text : null;
            }
        }

        return [
            'name' => $name,
            'description' => $description,
        ];
    }

    /**
     * @return OA\Response[]
     */
    protected function generateResponseList()
    {
        $resultSchema = new OA\Schema();
        $resultSchema->type = 'object';
        $resultSchema->properties = [
            'items' => $this->generateSchemaProperty(
                [
                    'type' => 'array',
                    'items' => new OA\Reference('#/components/schemas/' . $this->getSchemaFactories()[0]->getName()),
                ]
            ),
            'self' => $this->generateSchemaProperty(['type' => 'string', 'title' => 'Current result page']),
            'prev' => $this->generateSchemaProperty(
                ['type' => 'string', 'title' => 'Previous result page', 'nullable' => true]
            ),
            'next' => $this->generateSchemaProperty(
                ['type' => 'string', 'title' => 'Next result page', 'nullable' => true]
            ),
            'count' => $this->generateSchemaProperty(
                ['type' => 'integer', 'format' => 'int32', 'description' => 'Total number of items available.']
            ),
        ];

        return [
            '200' => new OA\Response('Successful response', [
                'application/json' => new OA\MediaType([
                    'schema' => $resultSchema,
                ]),
            ], $this->generateResponseHeaders()),
            '500' => new OA\Response('Internal error', null, $this->generateResponseHeaders(true)),
        ];
    }

    protected function generateOperationAdditionalProperties()
    {
        $properties = parent::generateOperationAdditionalProperties();
        $properties['parameters'] = [
            $this->generateHeaderLanguageParameter(),
        ];

        return $properties;
    }

}