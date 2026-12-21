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
     * UNA sola pagina di risultati (per le tabelle con paginazione lato
     * server): costo proporzionale alla pagina richiesta, non al numero
     * totale di contenuti.
     *
     * @param array $facetsOut se passato, riceve le faccette richieste nella
     *        query (clausola `facets [...]`): campo => [valore, ...]
     * @param string $searchText testo libero, passato a eZSolr::search() come
     *        primo argomento (la clausola `q = '...'` del linguaggio di query
     *        NON viene applicata da eZSolr::search(): viene ignorata)
     * @return array {objects: \eZContentObject[], total: int}
     */
    public static function fetchPage($query, $limit, $offset, array $searchParams = [], array &$facetsOut = null, $searchText = '')
    {
        $queryBuilder = new \Opencontent\Opendata\Api\QueryLanguage\EzFind\QueryBuilder();
        $params = array_merge((array)$queryBuilder->instanceQuery($query)->convert(), $searchParams);
        $params['SearchLimit'] = max(0, (int)$limit);
        $params['SearchOffset'] = max(0, (int)$offset);
        $searchResult = (new \eZSolr())->search((string)$searchText, $params);
        self::assertSearchSucceeded($searchResult, $query);

        $objects = [];
        foreach ((array)($searchResult['SearchResult'] ?? []) as $node) {
            $object = $node->attribute('object');
            if ($object instanceof \eZContentObject) {
                $objects[] = $object;
            }
        }

        if ($facetsOut !== null) {
            $facetsOut = [];
            $extras = $searchResult['SearchExtras'] ?? null;
            if ($extras instanceof \ezfSearchResultInfo) {
                foreach ((array)$extras->attribute('facet_fields') as $facet) {
                    $facetsOut[$facet['field']] = array_keys((array)($facet['queryLimit'] ?? []));
                }
            }
        }

        return ['objects' => $objects, 'total' => (int)($searchResult['SearchCount'] ?? 0)];
    }

    /**
     * Legge solo gli id dei contenuti trovati (nessun oggetto eZ caricato):
     * serve a costruire indici in memoria (es. "quali organizzazioni sono
     * strutture amministrative") per migliaia di contenuti senza pagare il
     * costo di caricarli.
     *
     * @return int[]
     */
    public static function fetchIds($query, $pageSize = self::PAGE_SIZE, array $searchParams = [])
    {
        $pageSize = max(1, (int)$pageSize);

        $queryBuilder = new \Opencontent\Opendata\Api\QueryLanguage\EzFind\QueryBuilder();
        $params = array_merge((array)$queryBuilder->instanceQuery($query)->convert(), $searchParams);
        $params['AsObjects'] = false;
        $solr = new \eZSolr();

        $ids = [];
        $offset = 0;
        do {
            $pageParams = $params;
            $pageParams['SearchLimit'] = $pageSize;
            $pageParams['SearchOffset'] = $offset;
            $searchResult = $solr->search('', $pageParams);
            self::assertSearchSucceeded($searchResult, $query);

            $docs = isset($searchResult['SearchResult']) ? (array)$searchResult['SearchResult'] : [];
            $totalCount = isset($searchResult['SearchCount']) ? (int)$searchResult['SearchCount'] : 0;
            foreach ($docs as $doc) {
                if (isset($doc['id'])) {
                    $ids[] = (int)$doc['id'];
                }
            }
            $offset += $pageSize;
        } while (!empty($docs) && $offset < $totalCount);

        return $ids;
    }

    /**
     * Come fetchObjects(), ma chiama $callback($object) per ogni contenuto UN
     * BLOCCO ALLA VOLTA senza accumulare gli oggetti: la memoria resta
     * costante qualunque sia il numero di risultati (fetchObjects() li tiene
     * tutti, e ogni oggetto con i suoi attributi pesa centinaia di KB: con
     * migliaia di risultati si supera memory_limit). Il chiamante deve
     * copiare cio' che gli serve in strutture semplici dentro la callback e
     * non conservare l'oggetto. Svuota la cache degli oggetti eZ a ogni blocco.
     *
     * @param callable $callback function (\eZContentObject $object): void
     * @return int numero di contenuti passati alla callback
     */
    public static function eachObject($query, callable $callback, $pageSize = self::PAGE_SIZE, array $searchParams = [])
    {
        $pageSize = max(1, (int)$pageSize);

        $queryBuilder = new \Opencontent\Opendata\Api\QueryLanguage\EzFind\QueryBuilder();
        $params = array_merge((array)$queryBuilder->instanceQuery($query)->convert(), $searchParams);
        $solr = new \eZSolr();

        $count = 0;
        $offset = 0;
        do {
            $pageParams = $params;
            $pageParams['SearchLimit'] = $pageSize;
            $pageParams['SearchOffset'] = $offset;
            $searchResult = $solr->search('', $pageParams);
            self::assertSearchSucceeded($searchResult, $query);

            $nodes = isset($searchResult['SearchResult']) ? (array)$searchResult['SearchResult'] : [];
            $totalCount = isset($searchResult['SearchCount']) ? (int)$searchResult['SearchCount'] : 0;

            foreach ($nodes as $node) {
                $object = $node->attribute('object');
                if ($object instanceof \eZContentObject) {
                    $callback($object);
                    $count++;
                }
                unset($object);
            }
            unset($nodes, $searchResult);
            \eZContentObject::clearCache();

            $offset += $pageSize;
        } while ($offset < $totalCount);

        return $count;
    }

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
            self::assertSearchSucceeded($searchResult, $query);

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

    /**
     * TEMPORANEO (diagnostica QA, 2026-12-21): da togliere quando e' chiarito
     * perche' su QA una ricerca dell'export art.13 restituisce `false`.
     *
     * eZ Find, quando non riesce a interrogare Solr (timeout, errore HTTP,
     * risposta non valida), restituisce `SearchResult => false` senza scrivere
     * nel log. Senza questo controllo i cicli sui risultati vanno in errore
     * fatale ("Call to a member function attribute() on bool") e non si sa
     * quale query sia fallita.
     *
     * @param array|mixed $searchResult risposta di eZSolr::search()
     * @param string $query query nel linguaggio di ocopendata, per il messaggio
     * @throws \RuntimeException se la ricerca non e' riuscita
     */
    public static function assertSearchSucceeded($searchResult, $query)
    {
        if (is_array($searchResult) && ($searchResult['SearchResult'] ?? null) !== false) {
            return;
        }

        $reason = 'motivo non indicato';
        $extras = is_array($searchResult) ? ($searchResult['SearchExtras'] ?? null) : null;
        if ($extras instanceof \ezfSearchResultInfo) {
            $error = $extras->attribute('error');
            if (is_string($error) && $error !== '') {
                $reason = $error;
            }
        }

        $query = (string)$query;
        if (strlen($query) > 500) {
            $query = substr($query, 0, 500) . '...';
        }

        throw new \RuntimeException("Ricerca Solr non riuscita ($reason). Query: $query");
    }
}
