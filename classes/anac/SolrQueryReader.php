<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Lettura completa dei risultati di una query Solr per gli export/rendering
 * ANAC, condivisa da tutti i serializer.
 *
 * Perche' esiste: eZSolr::search() senza SearchLimit esplicito restituisce
 * solo 10 risultati (default di eZ Find). Ogni serializer che dimenticava il
 * limite perdeva in silenzio i risultati oltre il decimo (ticket Freshdesk
 * #32491, art.31-oiv: 12 documenti caricati, 10 visibili in tabella e
 * nell'export). Prima di questo helper ogni punto di lettura gestiva il
 * limite a modo suo (`limit 1000` scritto a mano, ciclo ad hoc, nessun
 * limite): ora si legge sempre a blocchi fino a esaurire i risultati, senza
 * un tetto.
 *
 * Usa eZSolr direttamente e non eZFunctionHandler::execute('ezfind',
 * 'search', ...): quest'ultimo risolve il modulo 'ezfind' solo dentro una
 * richiesta http con dispatch dei moduli completo, in un contesto CLI/cron
 * (nessuna richiesta reale) resta sempre null.
 *
 * `limit`/`offset` scritti nella query vengono ignorati: li imposta questo
 * helper blocco per blocco.
 */
class SolrQueryReader
{
    const PAGE_SIZE = 100;

    /**
     * @param string $query query nel linguaggio di ocopendata (es. "classes [document] and ...")
     * @param int $pageSize dimensione del blocco di lettura (parametrizzata solo per i test)
     * @param array $searchParams parametri aggiuntivi per eZSolr::search(), es. ['Limitation' => []]
     *        per leggere anche i contenuti non visibili all'utente corrente (il cron gira come
     *        Anonymous, che vede solo i contenuti pubblici); SearchLimit/SearchOffset sono
     *        sempre quelli del blocco e non si possono sovrascrivere
     * @return \eZContentObject[] tutti i contenuti trovati, nell'ordine restituito da Solr
     */
    public static function fetchObjects($query, $pageSize = self::PAGE_SIZE, array $searchParams = [])
    {
        $pageSize = max(1, (int)$pageSize);

        $queryBuilder = new \Opencontent\Opendata\Api\QueryLanguage\EzFind\QueryBuilder();
        $params = array_merge((array)$queryBuilder->instanceQuery($query)->convert(), $searchParams);
        $solr = new \eZSolr();

        $objects = [];
        $offset = 0;
        do {
            $pageParams = $params;
            $pageParams['SearchLimit'] = $pageSize;
            $pageParams['SearchOffset'] = $offset;
            $searchResult = $solr->search('', $pageParams);

            $nodes = isset($searchResult['SearchResult']) ? (array)$searchResult['SearchResult'] : [];
            $totalCount = isset($searchResult['SearchCount']) ? (int)$searchResult['SearchCount'] : 0;

            foreach ($nodes as $node) {
                // Il risultato di eZSolr::search() e' un eZFindResultNode (un
                // nodo, non l'oggetto): serve risalire all'oggetto reale.
                $object = $node->attribute('object');
                if ($object instanceof \eZContentObject) {
                    $objects[] = $object;
                }
            }

            $offset += $pageSize;
        } while (!empty($nodes) && $offset < $totalCount);

        return $objects;
    }
}
