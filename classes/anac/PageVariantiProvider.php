<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Espone alla tabella live della pagina "Pianificazione e governo del territorio" (art.39) le varianti
 * urbanistiche (classe `urban_variant`), una riga per variante, con una colonna per ogni dato dello schema.
 * Stesso principio di PageArt31DocumentiProvider: il dato non passa dal CSV/JSON ma dai contenuti.
 *
 * Differenze rispetto all'export (Art39Serializer):
 * - la tabella mostra la variante anche se un documento collegato non ha un file: l'errore e' dell'export, non
 *   della pagina. I link dei documenti puntano alla loro scheda sul sito (non al file diretto);
 * - un documento non pubblico non e' mostrato (ne' nome ne' link);
 * - ordine: data di adozione decrescente, come l'export. Nessun filtro, solo ricerca testuale (DataTables).
 *
 * Registrata in LiveRenderingRegistry sotto lo schema art.39-varianti.
 */
class PageVariantiProvider
{
    /** id dell'ezselection => etichetta mostrata al cittadino (nell'export vale l'enum dello schema) */
    const MODALITA_LABEL = [
        1 => 'Trasmissione online (PEC)',
        2 => 'A mano e protocollata',
        3 => 'Altro',
    ];

    const PROPONENTE_LABEL = [
        1 => 'Privato cittadino',
        2 => 'Società',
        3 => 'Impresa',
    ];

    public function getRowsJson()
    {
        return $this->toSafeJson($this->getRows());
    }

    /**
     * @return array[] righe {titolo, url, tipoAtto, oggetto, numero, dataAdozione, dataAdozioneTs, adozione,
     *         avviso, modalita, termine, proposte[], motivazione, approvazione, atti[]} - i documenti sono
     *         {nome, url} oppure null
     */
    public function getRows()
    {
        $rows = [];
        $nodes = \eZContentObjectTreeNode::subTreeByNodeID([
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [Serializer\Art39Serializer::CLASS_VARIANT],
            'Limitation' => [],
            'IgnoreVisibility' => true,
            'AsObject' => true,
        ], 1);
        foreach ((array)$nodes as $node) {
            $object = $node->object();
            if (!$object instanceof \eZContentObject
                || (int)$node->attribute('node_id') !== (int)$object->attribute('main_node_id')
                || (int)$object->attribute('status') !== \eZContentObject::STATUS_PUBLISHED
                || !DatasetVisibility::isPublic($object)) {
                continue;
            }
            $rows[] = $this->buildRow($object, $node);
        }

        usort($rows, function ($a, $b) {
            return $b['dataAdozioneTs'] <=> $a['dataAdozioneTs'];
        });

        return $rows;
    }

    private function buildRow(\eZContentObject $object, \eZContentObjectTreeNode $node)
    {
        $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        $text = function ($identifier) use ($dataMap) {
            return isset($dataMap[$identifier]) ? trim((string)$dataMap[$identifier]->toString()) : '';
        };
        $timestamp = function ($identifier) use ($dataMap) {
            return isset($dataMap[$identifier]) ? (int)$dataMap[$identifier]->attribute('data_int') : 0;
        };
        $format = function ($ts) {
            return $ts > 0 ? date('d/m/Y', $ts) : '';
        };
        $selected = function ($identifier) use ($dataMap) {
            if (!isset($dataMap[$identifier])) {
                return 0;
            }
            $content = $dataMap[$identifier]->content();

            return is_array($content) && !empty($content) ? (int)reset($content) : 0;
        };
        $first = function ($identifier) use ($dataMap) {
            $objects = $this->publicRelated($dataMap, $identifier);

            return !empty($objects) ? $this->link($objects[0]) : null;
        };

        $proposte = [];
        foreach ($this->publicRelated($dataMap, 'proposals') as $proposal) {
            $pMap = $proposal->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
            $content = isset($pMap['proponent']) ? $pMap['proponent']->content() : [];
            $proponentId = is_array($content) && !empty($content) ? (int)reset($content) : 0;
            $document = $this->publicRelated($pMap, 'document');
            $proposte[] = [
                'nome' => trim((string)$proposal->attribute('name')),
                'url' => $this->pageUrl($proposal),
                'proponente' => isset(self::PROPONENTE_LABEL[$proponentId]) ? self::PROPONENTE_LABEL[$proponentId] : '',
                'oggetto' => isset($pMap['subject']) ? trim((string)$pMap['subject']->toString()) : '',
                'documento' => !empty($document) ? $this->link($document[0]) : null,
            ];
        }

        $atti = [];
        foreach ($this->publicRelated($dataMap, 'preparatory_acts') as $document) {
            $atti[] = $this->link($document);
        }

        $adozioneTs = $timestamp('adoption_date');

        return [
            'titolo' => trim((string)$object->attribute('name')),
            'url' => '/' . $node->attribute('url_alias'),
            'tipoAtto' => $text('act_type'),
            'oggetto' => $text('subject'),
            'numero' => $text('adoption_number'),
            'dataAdozione' => $format($adozioneTs),
            'dataAdozioneTs' => $adozioneTs,
            'adozione' => $first('adoption_document'),
            'avviso' => $first('notice_document'),
            'modalita' => isset(self::MODALITA_LABEL[$selected('submission_mode')]) ? self::MODALITA_LABEL[$selected('submission_mode')] : '',
            'termine' => $format($timestamp('submission_deadline')),
            'proposte' => $proposte,
            'motivazione' => $text('approval_reason'),
            'approvazione' => $first('approval_document'),
            'atti' => $atti,
        ];
    }

    /**
     * @return \eZContentObject[] oggetti collegati e pubblici, nell'ordine di priorita'
     */
    private function publicRelated(array $dataMap, $identifier)
    {
        if (!isset($dataMap[$identifier])) {
            return [];
        }
        $content = $dataMap[$identifier]->content();
        $objects = [];
        if (is_array($content) && isset($content['relation_list'])) {
            foreach ($content['relation_list'] as $relation) {
                $related = \eZContentObject::fetch((int)$relation['contentobject_id']);
                if ($related instanceof \eZContentObject && DatasetVisibility::isPublic($related)) {
                    $objects[] = $related;
                }
            }
        }

        return $objects;
    }

    private function link(\eZContentObject $object)
    {
        return ['nome' => trim((string)$object->attribute('name')), 'url' => $this->pageUrl($object)];
    }

    private function pageUrl(\eZContentObject $object)
    {
        $node = $object->attribute('main_node');

        return $node instanceof \eZContentObjectTreeNode ? '/' . $node->attribute('url_alias') : null;
    }

    private function toSafeJson(array $rows)
    {
        return json_encode(
            $rows,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
    }
}
