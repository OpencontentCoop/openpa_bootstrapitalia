<?php

/**
 * Invalida la cache HTTP delle pagine di trasparenza con rendering live
 * (vedi OpenPABootstrapItalia\Anac\LiveRenderingRegistry) quando viene
 * pubblicato uno degli oggetti che quelle pagine leggono a runtime
 * (organization, time_indexed_role, online_contact_point, e i documenti con i tag
 * letti dalle tabelle di art.12 e art.31: vedi relevantDocumentTagRemoteIds()) - la pagina
 * aggrega dati di oggetti pubblicati altrove, quindi un publish "normale"
 * di quegli oggetti non tocca mai la cache della pagina stessa.
 *
 * Agganciato all'indicizzazione Solr (General[], non Class[]: organization e
 * time_indexed_role hanno gia' un plugin assegnato in quello slot, che e'
 * un singolo valore per classe, non un array - vedi ezsolr.php::addObject())
 * invece che a un workflow/trigger di pubblicazione: e' l'unico punto di
 * estensione di questo codebase che gira su OGNI pubblicazione, su tutti i
 * tenant, senza richiedere una modifica al content model/installer - che
 * servirebbe per attaccare un workflow a classi gia' installate su ~600
 * enti, e non si applicherebbe comunque ai tenant finche' non rieseguono
 * l'installer.
 *
 * eZContentCacheManager::clearContentCacheIfNeeded() e' la stessa funzione
 * kernel gia' usata da un publish normale (vedi actions/content_actionhandler.php)
 * e dal cron di export ANAC per lo stesso identico problema di pagina
 * aggregata (classes/anac/ExportPublisher::clearRootNodeCache()) - innesca
 * l'evento 'content/cache', lo stesso punto di aggancio che l'estensione
 * ocfoshttpcache usa per invalidare Varnish via xkey. Funziona quindi allo
 * stesso modo indipendentemente dall'ambiente (Boat/docker locale o SaaS):
 * non dipende da un meccanismo di cache specifico, e' l'estensione di cache
 * realmente attiva (quale che sia) a reagire a questo evento standard del
 * kernel, non il contrario.
 *
 * Non enumera quali pagine_trasparenza invalidare in base a quale oggetto
 * specifico e' stato pubblicato (richiederebbe risalire schema_pubblicazione
 * per ogni pubblicazione in modo mirato, costoso e fragile) - banna tutte le
 * pagine con un fornitore di rendering live registrato, ogni volta che una
 * delle classi rilevanti viene pubblicata. Il numero di pagina_trasparenza
 * per tenant e' tipicamente poche unita', quindi il costo resta contenuto.
 *
 * Rete di sicurezza: cronjobs/anac_export.php esegue la stessa invalidazione
 * in modo incondizionato 2 volte al giorno su tutti i tenant SaaS, quindi
 * un'eventuale mancata invocazione di questo plugin (indicizzazione asincrona
 * disabilitata, coda in ritardo, ecc.) limita comunque la finestra di dati
 * stantii a poche ore, non a tempo indeterminato.
 */
class ezfIndexLiveRenderingCacheBust implements ezfIndexPlugin
{
    const RELEVANT_CLASSES = ['organization', 'time_indexed_role', 'online_contact_point', 'administrative_procedure', 'urban_variant', 'urban_proposal'];

    /** Classe i cui oggetti contano solo se hanno uno dei tag di `relevantDocumentTagRemoteIds()`. */
    const TAGGED_CLASS = 'document';

    public function modify(eZContentObject $contentObject, &$docList)
    {
        $class = $contentObject->attribute('class_identifier');

        if (in_array($class, self::RELEVANT_CLASSES, true)
            || ($class === self::TAGGED_CLASS && self::hasRelevantTag(self::documentTagRemoteIds($contentObject)))
        ) {
            \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::clearAllCaches();
        }
    }

    /**
     * remote_id dei tag `document_type` che le tabelle live leggono: codice di comportamento (il tag letto dall'INI,
     * che per un ente puo' essere anche il vecchio "Disciplinare"), cinque tag di programmazione di art.12, documenti OIV e Organi di revisione di
     * art.31. Un documento con un altro tag non compare in nessuna tabella: non serve svuotare la cache.
     *
     * Un documento si pubblica spesso (e' la classe piu' usata): per questo si filtra per tag invece di aggiungere
     * `document` a RELEVANT_CLASSES, che svuoterebbe le pagine a ogni pubblicazione.
     *
     * @return string[]
     */
    public static function relevantDocumentTagRemoteIds()
    {
        $codice = trim((string)\OpenPAINI::variable(
            'Trasparenza',
            'Art12CodiceDisciplinareTagRemoteId',
            \OpenPABootstrapItalia\Anac\Serializer\Art12DocumentiSerializer::DEFAULT_CODICE_TAG_REMOTE_ID
        ));

        return array_values(array_unique(array_filter(array_merge(
            [$codice],
            \OpenPABootstrapItalia\Anac\Serializer\Art12DocumentiSerializer::TAG_PROGRAMMAZIONE,
            array_keys(\OpenPABootstrapItalia\Anac\Serializer\Art31Serializer::TAG_REMOTE_ID_TO_KEY)
        ))));
    }

    /**
     * @param string[] $tagRemoteIds remote_id dei tag `document_type` del documento
     * @return bool
     */
    public static function hasRelevantTag(array $tagRemoteIds)
    {
        return count(array_intersect($tagRemoteIds, self::relevantDocumentTagRemoteIds())) > 0;
    }

    /**
     * @return string[]
     */
    private static function documentTagRemoteIds(eZContentObject $object)
    {
        $dataMap = $object->dataMap();
        if (!isset($dataMap['document_type']) || !$dataMap['document_type']->hasContent()) {
            return [];
        }
        $tags = $dataMap['document_type']->content();
        if (!$tags instanceof eZTags) {
            return [];
        }
        $remoteIds = [];
        foreach ($tags->attribute('tags') as $tag) {
            $remoteIds[] = $tag->attribute('remote_id');
        }

        return $remoteIds;
    }
}
