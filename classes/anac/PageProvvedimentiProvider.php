<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Espone a template/view i provvedimenti di Art23Serializer (classe
 * `document`, filtrati per tag document_type) senza passare dal formato
 * CSV/JSON - stesso principio di PageArt31DocumentiProvider.
 *
 * Registrata in LiveRenderingRegistry sotto gli schemi art.23-org/
 * art.23-altra-tipologia.
 */
class PageProvvedimentiProvider
{
    private $serializer;

    public function __construct(Serializer\Art23Serializer $serializer = null)
    {
        $this->serializer = $serializer ?: new Serializer\Art23Serializer();
    }

    /**
     * Risposta per DataTables in modalita' lato server (una pagina di righe):
     * stesse righe appiattite di getOrganiRowsJson()/getDirigentiRowsJson(),
     * ma solo per la pagina richiesta e con filtri/ordinamento/ricerca
     * eseguiti da Solr - vedi Art23Serializer::searchPage().
     *
     * @param string $group 'organi' | 'dirigenti'
     * @param array $request parametri della richiesta (GET): draw, start,
     *        length, order[0][column]/[dir], search[value], denominazione,
     *        struttura, anno, da, a
     * @return string JSON {draw, recordsTotal, recordsFiltered, data}
     */
    public function getTablePageJson($group, array $request)
    {
        $order = isset($request['order'][0]) ? (array)$request['order'][0] : [];
        // Colonne ordinabili: 0 = Data, 3 = Oggetto (le altre non hanno un
        // campo Solr su cui ordinare in modo coerente con cio' che si vede).
        $sort = (isset($order['column']) && (int)$order['column'] === 3) ? 'oggetto' : 'data';

        $page = $this->serializer->searchPage($group, [
            'denominazione' => isset($request['denominazione']) ? (string)$request['denominazione'] : '',
            'struttura' => isset($request['struttura']) ? (int)$request['struttura'] : 0,
            'anno' => isset($request['anno']) ? (int)$request['anno'] : 0,
            'da' => isset($request['da']) ? (string)$request['da'] : null,
            'a' => isset($request['a']) ? (string)$request['a'] : null,
            'q' => isset($request['search']['value']) ? (string)$request['search']['value'] : '',
            'sort' => $sort,
            'dir' => isset($order['dir']) ? (string)$order['dir'] : 'desc',
            'start' => isset($request['start']) ? (int)$request['start'] : 0,
            'length' => isset($request['length']) ? (int)$request['length'] : 10,
        ]);

        return json_encode([
            'draw' => isset($request['draw']) ? (int)$request['draw'] : 0,
            'recordsTotal' => $page['total'],
            'recordsFiltered' => $page['filtered'],
            'data' => $this->flattenRows($page['rows']),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param string $group 'organi' | 'dirigenti'
     * @return string JSON {denominazioni: [], strutture: [{id, nome}], anni: []},
     *         sicuro per l'incorporamento in pagina
     */
    public function getFilterOptionsJson($group)
    {
        // Stessi flag di rowsJson(): il valore finisce in un blocco <script> come JSON.
        return json_encode(
            $this->serializer->getFilterOptions($group),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
    }

    public function getOrganiRowsJson()
    {
        return $this->rowsJson($this->serializer->getOrgani());
    }

    public function getDirigentiRowsJson()
    {
        return $this->rowsJson($this->serializer->getDirigenti());
    }

    /**
     * @return array righe {denominazione, data, numero, oggetto,
     *         strutturaResponsabile, organizzazioni, anno, url} - MAI
     *         provvedimento/allegati (confermato: "in tabella non li
     *         visualizziamo", solo nell'export).
     *
     * data/numero/strutturaResponsabile delegati a Art23Serializer (stessa
     * catena di fallback usata da CSV/JSON) invece di essere ricalcolati qui
     * - una copia duplicata era gia' divergente da quella del serializer
     * (numero null qui, stringa vuota li') prima di questo fix, trovato
     * dalla review finale whole-branch. anno/url restano qui: servono solo
     * alla tabella live, non a CSV/JSON. Il filtro "Periodo" (Dal/Al) usa
     * 'dataTimestamp' (la stessa data mostrata in colonna "Data"), non
     * publication_start_time/end_time: un primo giro filtrava sulla finestra
     * di pubblicazione del Documento, disallineata dalla data mostrata in
     * tabella e quindi confusa per chi usa il filtro (richiesto da Marco
     * dopo aver visto righe fuori range apparente). `organizzazioni` (id+nome, da
     * Art23Serializer::resolveOrganizzazioni()) idem - serve al filtro
     * "Unita' organizzativa" per id stabile (spec §2.1,
     * unitaOrganizzativaId): `strutturaResponsabile` resta la stringa
     * concatenata per la sola visualizzazione in tabella, non e' piu' usata
     * per il filtro (un documento con piu' organizzazioni collegate non
     * compariva filtrando per una sola di esse, solo per la combinazione
     * esatta visualizzata - trovato dalla review finale whole-branch).
     */
    private function flattenRows(array $rows)
    {
        $flattened = [];
        foreach ($rows as $row) {
            $object = $row['object'];
            $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);

            $dataNumero = $this->serializer->resolveDataNumero($object, $dataMap);

            // Stesso ordine di campi e stessa logica di resolveDataNumero()
            // (break al primo timestamp valido) - 'anno'/'dataTimestamp'
            // devono riferirsi alla STESSA fonte gia' risolta in 'data', non
            // a publication_start_time a prescindere (potrebbe non essere il
            // campo che ha vinto il fallback).
            $dataTimestamp = 0;
            $anno = null;
            foreach (['act_date', 'data_di_firma', 'publication_start_time'] as $field) {
                if (!isset($dataMap[$field])) {
                    continue;
                }
                $timestamp = (int)$dataMap[$field]->toString();
                if ($timestamp > 0) {
                    $dataTimestamp = $timestamp;
                    $anno = date('Y', $timestamp);
                    break;
                }
            }

            $flattened[] = [
                'denominazione' => $row['denominazione'],
                'data' => $dataNumero['data'],
                'dataTimestamp' => $dataTimestamp,
                'numero' => $dataNumero['numero'],
                'oggetto' => trim($object->attribute('name')),
                'strutturaResponsabile' => $this->serializer->resolveStrutturaResponsabile($dataMap),
                'organizzazioni' => $this->serializer->resolveOrganizzazioni($dataMap),
                'anno' => $anno,
                // Un provvedimento non pubblico (es. "imposta privato a fine
                // pubblicazione") resta nell'elenco, ma senza link: la sua
                // pagina non e' accessibile al cittadino.
                'url' => $this->serializer->isPublic($object) ? $this->resolveDocumentPageUrl($object) : null,
            ];
        }

        return $flattened;
    }

    private function resolveDocumentPageUrl(\eZContentObject $object)
    {
        $node = $object->attribute('main_node');
        if (!$node instanceof \eZContentObjectTreeNode) {
            return null;
        }

        return '/' . $node->attribute('url_alias');
    }

    private function rowsJson(array $rows)
    {
        return json_encode(
            $this->flattenRows($rows),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
    }
}
