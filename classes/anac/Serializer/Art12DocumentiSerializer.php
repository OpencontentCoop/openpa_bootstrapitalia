<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

use OpenPABootstrapItalia\Anac\CsvLineBuilder;

/**
 * art.12 co.1 e 2 - Atti generali (cms#484), blocchi che NON arrivano da un dataset:
 *  - codice di comportamento (`art.12-cod`): documento con un tag `document_type` il cui remote_id e' in INI
 *    ([Trasparenza] Art12CodiceDisciplinareTagRemoteId, default il tag "Codice di comportamento"); si prende
 *    quello con la data di inizio validita' piu' recente, senza ripiego su altri tag. INI vuoto = blocco omesso;
 *  - documenti di programmazione (`art.12-prog`): documenti con uno dei cinque tag di programmazione;
 *  - atti degli organismi indipendenti di valutazione (`art.12-atti-val`): nessun dato nuovo, e' l'URL della
 *    pagina OIV gia' presente nell'albero (art.31, C1).
 *
 * Stesso schema di Art31Serializer per la ricerca (query Solr sul campo eztags di `document_type`, mai uno scan
 * PHP di tutta la classe) e di DocumentFileResolver per il link. La data e' `start_time` ("Data di inizio
 * validita'/efficacia", campo obbligatorio della classe document).
 *
 * Funzioni di scelta, mapping e CSV statiche e pure (nessun accesso a eZ), cosi' si provano senza kernel; le
 * fetch*() accedono a eZ e restituiscono anche i documenti scartati, perche' il cron li segnali ai redattori.
 */
class Art12DocumentiSerializer
{
    const SCHEMA_IDENTIFIER_CSV_COD = 'art.12-cod';
    const SCHEMA_IDENTIFIER_CSV_PROG = 'art.12-prog';
    const SCHEMA_IDENTIFIER_CSV_ATTI_VAL = 'art.12-atti-val';

    /** Tag nuovo "Codice di comportamento" (fratello di "Disciplinare"), default dell'INI. */
    const DEFAULT_CODICE_TAG_REMOTE_ID = '2c19db3c687c55e7a5b08ae9499279d9';
    /** Vecchio tag "Disciplinare" (in albero significa anche disciplinare di gara): alternativa da INI. */
    const LEGACY_DISCIPLINARE_TAG_REMOTE_ID = 'f42fbbdc5916c4d7c3e58979e524bf77';

    const TAG_DUP = '59517f47edd46d3f84084dc075eea8a5';
    const TAG_PEG = '8a87e5de6838f569f6250665992717c9';
    const TAG_LINEE_MANDATO = 'af7a01fb672c502cfaf7c05eeea70a03';
    const TAG_PIAO = '4c92d73d5bbab8969ea94a8c8f43375a';
    const TAG_OBIETTIVO_STRATEGICO = '5568b13ae63b2e5bd4c8a2f17d447cd4';

    const TAG_PROGRAMMAZIONE = [
        self::TAG_DUP,
        self::TAG_PEG,
        self::TAG_LINEE_MANDATO,
        self::TAG_PIAO,
        self::TAG_OBIETTIVO_STRATEGICO,
    ];

    const TIPO_DOCUMENTO_PROGRAMMAZIONE = 'Documento di programmazione';
    const TIPO_OBIETTIVO_STRATEGICO = 'Obiettivo strategico';

    /** Pagina "Organismi indipendenti di valutazione" del profilo C1 (art.31). */
    const OIV_PAGE_REMOTE_ID = 'd20a1b517d9c0cba06af6b6b345f6c0e';

    /**
     * Link di un documento: il file allegato; in mancanza, il link esterno. Un link esterno che non e' un URL
     * http/https completo non vale. Nessuno dei due = null (il documento non si esporta).
     *
     * @param string|null $fileUrl
     * @param string|null $externalUrl
     * @return string|null
     */
    public static function resolveLink($fileUrl, $externalUrl)
    {
        $file = trim((string)$fileUrl);
        if ($file !== '') {
            return $file;
        }

        $external = trim((string)$externalUrl);

        return preg_match('/^https?:\/\/\S+$/', $external) ? $external : null;
    }

    /**
     * Il documento del codice di comportamento da esportare: quello con la data di inizio validita' piu'
     * recente, a parita' di data il primo dell'elenco. Un documento senza data o senza link non si sceglie.
     *
     * @param array[] $docs elenco di ['start_time' => int, 'url' => string|null]
     * @return array|null ['dataAdozione' => 'gg/mm/aaaa', 'link' => string]
     */
    public static function selectCodice(array $docs)
    {
        $best = null;
        foreach ($docs as $doc) {
            $timestamp = (int)(isset($doc['start_time']) ? $doc['start_time'] : 0);
            $url = trim((string)(isset($doc['url']) ? $doc['url'] : ''));
            if ($timestamp <= 0 || $url === '') {
                continue;
            }
            if ($best === null || $timestamp > $best['start_time']) {
                $best = ['start_time' => $timestamp, 'url' => $url];
            }
        }

        return $best === null ? null : [
            'dataAdozione' => date('d/m/Y', $best['start_time']),
            'link' => $best['url'],
        ];
    }

    /**
     * Riga dei documenti di programmazione. "Obiettivo strategico" per il documento che ha quel tag, anche se ne
     * ha altri; "Documento di programmazione" per tutti gli altri (DUP, PEG, linee di mandato, PIAO).
     * "Direttiva", terzo valore ammesso da ANAC, non e' coperto (deciso).
     *
     * @param string[] $tagRemoteIds remote_id dei tag `document_type` del documento
     * @param array $doc ['title' => string, 'start_time' => int, 'url' => string]
     * @return array tipoAtto, denominazione, data, link
     */
    public static function mapProgrammazione(array $tagRemoteIds, array $doc)
    {
        return [
            'tipoAtto' => in_array(self::TAG_OBIETTIVO_STRATEGICO, $tagRemoteIds, true)
                ? self::TIPO_OBIETTIVO_STRATEGICO
                : self::TIPO_DOCUMENTO_PROGRAMMAZIONE,
            'denominazione' => trim((string)$doc['title']),
            'data' => date('d/m/Y', (int)$doc['start_time']),
            'link' => trim((string)$doc['url']),
        ];
    }

    /**
     * Riga della tabella live (stesse colonne di art.31: tipo, data, documento).
     *
     * @param string $tipo gia' tradotto
     * @param array $doc ['title', 'start_time', 'page_url']
     * @return array tipo, data, documento, url (pagina del documento, non il file)
     */
    public static function toTableRow($tipo, array $doc)
    {
        return [
            'tipo' => $tipo,
            'data' => date('d/m/Y', (int)$doc['start_time']),
            'documento' => trim((string)$doc['title']),
            'url' => isset($doc['page_url']) ? $doc['page_url'] : null,
        ];
    }

    /**
     * Stringa sorgente (inglese, da tradurre con ezpI18n) del tipo mostrato in tabella per un tipoAtto ANAC.
     * Il file esportato resta con i valori ANAC in italiano: la traduzione vale solo per la tabella.
     */
    public static function tableTypeSource($tipoAtto)
    {
        return $tipoAtto === self::TIPO_OBIETTIVO_STRATEGICO ? 'Strategic objective' : 'Planning document';
    }

    /** @param array|null $codice risultato di selectCodice() */
    public static function toCsvCod(array $codice = null)
    {
        $lines = [CsvLineBuilder::line(['DATA_ADOZIONE', 'LINK'])];
        if ($codice !== null) {
            $lines[] = CsvLineBuilder::line([$codice['dataAdozione'], $codice['link']]);
        }

        return implode("\n", $lines) . "\n";
    }

    /** @param array[] $mapped righe gia' passate da mapProgrammazione() */
    public static function toCsvProg(array $mapped)
    {
        $lines = [CsvLineBuilder::line(['TIPO_ATTO', 'DENOMINAZIONE', 'DATA', 'LINK'])];
        foreach ($mapped as $row) {
            $lines[] = CsvLineBuilder::line([$row['tipoAtto'], $row['denominazione'], $row['data'], $row['link']]);
        }

        return implode("\n", $lines) . "\n";
    }

    /** @param string|null $url URL della pagina OIV */
    public static function toCsvAttiVal($url)
    {
        $lines = [CsvLineBuilder::line(['LINK'])];
        if ($url !== null && trim((string)$url) !== '') {
            $lines[] = CsvLineBuilder::line([trim((string)$url)]);
        }

        return implode("\n", $lines) . "\n";
    }

    // ---------------------------------------------------------------------------------- accesso a eZ

    /**
     * Codice di comportamento da esportare.
     *
     * @return array ['codice' => array|null (vedi selectCodice), 'scartati' => string[]]
     */
    public static function fetchCodice()
    {
        $tagRemoteId = trim((string)\OpenPAINI::variable('Trasparenza', 'Art12CodiceDisciplinareTagRemoteId', self::DEFAULT_CODICE_TAG_REMOTE_ID));
        if ($tagRemoteId === '') {
            return ['codice' => null, 'scartati' => []];
        }

        $docs = self::fetchDocumentsByTags([$tagRemoteId]);

        return [
            'codice' => self::selectCodice($docs),
            'scartati' => self::scartati($docs),
        ];
    }

    /**
     * Documenti di programmazione da esportare, dal piu' recente.
     *
     * @return array ['righe' => array[] (vedi mapProgrammazione), 'scartati' => string[]]
     */
    public static function fetchProgrammazione()
    {
        $docs = self::fetchDocumentsByTags(self::TAG_PROGRAMMAZIONE);
        usort($docs, function ($a, $b) {
            return [$b['start_time'], $a['title']] <=> [$a['start_time'], $b['title']];
        });

        $righe = [];
        foreach ($docs as $doc) {
            if (self::isValid($doc)) {
                $righe[] = self::mapProgrammazione($doc['tags'], $doc);
            }
        }

        return ['righe' => $righe, 'scartati' => self::scartati($docs)];
    }

    /**
     * URL assoluto della pagina "Organismi indipendenti di valutazione" (C1), null se il tenant non ce l'ha.
     *
     * @return string|null
     */
    public static function fetchOivUrl()
    {
        $object = \eZContentObject::fetchByRemoteID(self::OIV_PAGE_REMOTE_ID);
        if (!$object instanceof \eZContentObject) {
            return null;
        }
        $node = $object->attribute('main_node');
        if (!$node instanceof \eZContentObjectTreeNode) {
            return null;
        }

        $rawSiteUrl = trim(\eZINI::instance()->variable('SiteSettings', 'SiteURL'), '/');
        $host = explode('/', $rawSiteUrl, 2)[0];

        return 'https://' . $host . '/' . ltrim($node->attribute('url_alias'), '/');
    }

    private static function pageUrl(\eZContentObject $object)
    {
        $node = $object->attribute('main_node');

        return $node instanceof \eZContentObjectTreeNode ? '/' . $node->attribute('url_alias') : null;
    }

    /**
     * Righe della tabella live del codice di comportamento: tutti i documenti validi con il tag, dal piu' recente
     * (la tabella mostra lo storico; il file esportato ne tiene uno solo).
     *
     * @return array[] vedi toTableRow()
     */
    public static function fetchCodiceTableRows()
    {
        $tagRemoteId = trim((string)\OpenPAINI::variable('Trasparenza', 'Art12CodiceDisciplinareTagRemoteId', self::DEFAULT_CODICE_TAG_REMOTE_ID));
        if ($tagRemoteId === '') {
            return [];
        }

        $tipo = \ezpI18n::tr('bootstrapitalia/anac_export', 'Code of conduct');

        return self::tableRows(self::fetchDocumentsByTags([$tagRemoteId]), function () use ($tipo) {
            return $tipo;
        });
    }

    /**
     * Righe della tabella live dei documenti di programmazione (stessi documenti e stessa classificazione del file).
     *
     * @return array[] vedi toTableRow()
     */
    public static function fetchProgrammazioneTableRows()
    {
        return self::tableRows(self::fetchDocumentsByTags(self::TAG_PROGRAMMAZIONE), function ($doc) {
            $tipoAtto = self::mapProgrammazione($doc['tags'], $doc)['tipoAtto'];

            return \ezpI18n::tr('bootstrapitalia/anac_export', self::tableTypeSource($tipoAtto));
        });
    }

    private static function tableRows(array $docs, callable $tipoFor)
    {
        $docs = array_values(array_filter($docs, [self::class, 'isValid']));
        usort($docs, function ($a, $b) {
            return [$b['start_time'], $a['title']] <=> [$a['start_time'], $b['title']];
        });

        return array_map(function ($doc) use ($tipoFor) {
            return self::toTableRow($tipoFor($doc), $doc);
        }, $docs);
    }

    public static function isValid(array $doc)
    {
        return (int)$doc['start_time'] > 0 && trim((string)$doc['url']) !== '';
    }

    /** @return string[] un messaggio per documento escluso, da mostrare ai redattori */
    private static function scartati(array $docs)
    {
        $messages = [];
        foreach ($docs as $doc) {
            if (!self::isValid($doc)) {
                $messages[] = trim((string)$doc['title']) . ': manca il file o il link esterno, oppure la data di inizio validità/efficacia';
            }
        }

        return $messages;
    }

    /**
     * Query Solr dei documenti con almeno uno dei tag indicati, ovunque siano nel sito.
     * Condivisa con la data di ultima modifica della tabella live.
     *
     * @param string[] $tagRemoteIds
     * @return string|null null se nessuno dei tag esiste su questo sito
     */
    public static function tagsQuery(array $tagRemoteIds)
    {
        $tagIds = [];
        foreach (array_filter($tagRemoteIds, 'strlen') as $remoteId) {
            $tag = \eZTagsObject::fetchByRemoteID($remoteId);
            if ($tag instanceof \eZTagsObject) {
                $tagIds[] = (int)$tag->attribute('id');
            }
        }
        if (empty($tagIds)) {
            return null;
        }

        $rootNodeId = (int)\eZINI::instance('content.ini')->variable('NodeSettings', 'RootNode');

        return 'classes [document] and raw[subattr_document_type___tag_ids____si] in [' . implode(',', $tagIds) . '] and subtree [' . $rootNodeId . ']';
    }

    /**
     * @return string remote_id del tag del codice di comportamento (INI, con default)
     */
    public static function codiceTagRemoteId()
    {
        return trim((string)\OpenPAINI::variable('Trasparenza', 'Art12CodiceDisciplinareTagRemoteId', self::DEFAULT_CODICE_TAG_REMOTE_ID));
    }

    /**
     * Documenti con almeno uno dei tag indicati, ovunque siano nel sito. Query Solr sul campo eztags indicizzato
     * per `document_type` (stessa convenzione di Art31Serializer::fetchDocumentsByKeys), non uno scan della classe.
     *
     * @param string[] $tagRemoteIds
     * @return array[] ['title' => string, 'start_time' => int, 'url' => string|null, 'tags' => string[]]
     *         (tags: remote_id dei soli tag richiesti che il documento ha)
     */
    private static function fetchDocumentsByTags(array $tagRemoteIds)
    {
        $query = self::tagsQuery($tagRemoteIds);
        if ($query === null) {
            return [];
        }

        $docs = [];
        foreach (\OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects($query) as $object) {
            $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
            if (!isset($dataMap['document_type'])) {
                continue;
            }
            $tags = $dataMap['document_type']->content();
            if (!$tags instanceof \eZTags) {
                continue;
            }

            $found = [];
            foreach ($tags->attribute('tags') as $tag) {
                if (in_array($tag->attribute('remote_id'), $tagRemoteIds, true)) {
                    $found[] = $tag->attribute('remote_id');
                }
            }
            if (empty($found)) {
                continue;
            }

            $external = null;
            if (isset($dataMap['link']) && $dataMap['link']->hasContent()) {
                $external = (string)$dataMap['link']->content();
            }

            $docs[] = [
                'title' => (string)$object->attribute('name'),
                'start_time' => isset($dataMap['start_time']) ? (int)$dataMap['start_time']->toString() : 0,
                'url' => self::resolveLink(\OpenPABootstrapItalia\Anac\DocumentFileResolver::resolveUrl($object), $external),
                'tags' => $found,
                'page_url' => self::pageUrl($object),
            ];
        }

        return $docs;
    }
}
