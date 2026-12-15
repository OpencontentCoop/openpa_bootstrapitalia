<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Righe della tabella pubblica "Tipologie di procedimento" (art.35), senza passare dai file dell'export.
 *
 * Fonte: i `administrative_procedure` figli della pagina agganciata a `art.35-proc`. Legge solo i campi
 * che si vedono in tabella: a differenza di Art35Serializer::fetchProcedimenti() non controlla i recapiti,
 * gli orari o il potere sostitutivo, quindi un dato incompleto che blocca l'export non rende vuota o
 * rotta la pagina pubblica (l'errore dell'export lo vedono gli utenti loggati nel banner).
 *
 * Ogni procedimento ha la sua pagina di dettaglio (come le partecipazioni societarie): la denominazione e' un link.
 * Registrata in LiveRenderingRegistry sotto lo schema art.35-proc.
 */
class PageProcedimentiProvider
{
    /**
     * @return string JSON di righe, una colonna per ogni campo del procedimento (url, tipologia, denominazione, descrizione, riferimenti,
     *         unita, ufficio, ufficioCompetente, ufficioIstanze, accesso, termine, dichiarazione, silenzio, tutela, servizio,
     *         servizioUrl, pagamenti, pagamentiUrl, titolare, attivazione),
     *         una per procedimento visibile all'utente, in ordine di denominazione
     */
    public function getProcedimentiRowsJson()
    {
        $bindings = \SchemaPubblicazioneLookup::fetchAllBindings();
        $page = isset($bindings[Serializer\Art35Serializer::SCHEMA_IDENTIFIER_PROC]) ? $bindings[Serializer\Art35Serializer::SCHEMA_IDENTIFIER_PROC] : null;
        $rows = [];
        if ($page instanceof \eZContentObject) {
            // permessi dell'utente corrente: il visitatore vede solo cio' che e' pubblico
            $nodes = \eZContentObjectTreeNode::subTreeByNodeID([
                'Depth' => 1,
                'DepthOperator' => 'eq',
                'ClassFilterType' => 'include',
                'ClassFilterArray' => [Serializer\Art35Serializer::CLASS_IDENTIFIER],
                'SortBy' => [['name', true]],
                'AsObject' => true,
            ], (int)$page->attribute('main_node_id'));
            foreach ((array)$nodes as $node) {
                $object = $node->attribute('object');
                if ($object instanceof \eZContentObject) {
                    $rows[] = $this->buildRow($object);
                }
            }
        }

        return json_encode($rows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }

    private function buildRow(\eZContentObject $object)
    {
        $dataMap = $object->fetchDataMap();
        $text = function ($identifier) use ($dataMap) {
            return isset($dataMap[$identifier]) ? Serializer\Art35Serializer::plainText($dataMap[$identifier]) : '';
        };
        $name = function ($identifier) use ($dataMap) {
            $related = $this->firstRelated(isset($dataMap[$identifier]) ? $dataMap[$identifier] : null);

            return $related instanceof \eZContentObject ? trim((string)$related->attribute('name')) : '';
        };
        // casella: sempre un valore (spuntata = Si', altrimenti No)
        $yesNo = function ($identifier) use ($dataMap) {
            $checked = isset($dataMap[$identifier]) && (int)$dataMap[$identifier]->attribute('data_int') === 1;

            return \ezpI18n::tr('bootstrapitalia/anac_export', $checked ? 'Yes' : 'No');
        };

        $servizioObject = $this->firstRelated(isset($dataMap['related_public_service']) ? $dataMap['related_public_service'] : null);
        $servizio = $text('service_activation_time');
        $servizioUrl = '';
        if ($servizioObject instanceof \eZContentObject) {
            $serviceNode = $servizioObject->attribute('main_node');
            if ($serviceNode instanceof \eZContentObjectTreeNode) {
                $servizio = trim((string)$servizioObject->attribute('name'));
                $servizioUrl = '/' . ltrim($serviceNode->attribute('url_alias'), '/');
            }
        }

        // un indirizzo esterno diventa link solo se e' http(s): mai javascript: o altri schemi scritti da un redattore
        $pagamenti = isset($dataMap['online_payments']) ? trim((string)$dataMap['online_payments']->content()) : '';
        $node = $object->attribute('main_node');

        return [
            'url' => $node instanceof \eZContentObjectTreeNode ? '/' . ltrim($node->attribute('url_alias'), '/') : '',
            'tipologia' => $text('procedure_type'),
            'denominazione' => $text('title'),
            'descrizione' => $text('description'),
            'riferimenti' => $text('legal_references'),
            'unita' => $name('organizational_unit'),
            'ufficio' => $name('responsible_office'),
            'ufficioCompetente' => $name('competent_office'),
            'ufficioIstanze' => $name('application_office'),
            'accesso' => $text('information_access'),
            'termine' => $text('completion_term'),
            'dichiarazione' => $yesNo('substitute_declaration'),
            'silenzio' => $yesNo('tacit_consent'),
            'tutela' => $text('legal_remedies'),
            'servizio' => $servizio,
            'servizioUrl' => $servizioUrl,
            'pagamenti' => $pagamenti,
            'pagamentiUrl' => preg_match('#^https?://#i', $pagamenti) ? $pagamenti : '',
            'titolare' => $name('substitute_power_holder'),
            'attivazione' => $text('substitute_power_activation'),
        ];
    }

    /** @return \eZContentObject|null il primo oggetto di un campo relazione */
    private function firstRelated($attribute)
    {
        if (!$attribute instanceof \eZContentObjectAttribute) {
            return null;
        }
        $ids = OfficeDirectory::relatedObjectIds($attribute);
        if (empty($ids)) {
            return null;
        }
        $object = \eZContentObject::fetch((int)$ids[0]);

        return $object instanceof \eZContentObject ? $object : null;
    }
}
