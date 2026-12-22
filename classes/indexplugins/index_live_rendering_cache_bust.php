<?php

/**
 * Invalida la cache HTTP delle pagine di trasparenza con rendering live
 * (vedi OpenPABootstrapItalia\Anac\LiveRenderingRegistry) quando viene
 * pubblicato uno degli oggetti che quelle pagine leggono a runtime
 * (organization, time_indexed_role, online_contact_point, public_person, e i documenti con i tag
 * letti dalle tabelle di art.12, art.23 e art.31: vedi relevantDocumentTagRemoteIds()) - la pagina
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
 * Mirato: ogni classe o tag svuota solo le pagine dei propri schemi, secondo le stesse tabelle da cui
 * `LiveRenderingRegistry` legge la data "Ultimo aggiornamento" (schemasForClass(), schemasForDocumentTags()):
 * pubblicare una persona svuota la pagina degli organi (art.13), non quella dei provvedimenti. Una classe o un
 * tag nuovi si dichiarano nel registro, non qui.
 *
 * Rete di sicurezza: cronjobs/anac_export.php esegue la stessa invalidazione
 * in modo incondizionato 2 volte al giorno su tutti i tenant SaaS, quindi
 * un'eventuale mancata invocazione di questo plugin (indicizzazione asincrona
 * disabilitata, coda in ritardo, ecc.) limita comunque la finestra di dati
 * stantii a poche ore, non a tempo indeterminato.
 */
class ezfIndexLiveRenderingCacheBust implements ezfIndexPlugin
{
    /** Classe i cui oggetti contano solo se hanno uno dei tag letti da una tabella live. */
    const TAGGED_CLASS = 'document';

    public function modify(eZContentObject $contentObject, &$docList)
    {
        $class = $contentObject->attribute('class_identifier');

        if ($class === self::TAGGED_CLASS) {
            $schemas = \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::schemasForDocumentTags(self::documentTagRemoteIds($contentObject));
        } else {
            $schemas = \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::schemasForClass($class);
        }

        // Solo le pagine che mostrano quello schema: una persona non svuota la pagina dei provvedimenti.
        \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::clearCachesForSchemas($schemas);
    }

    /**
     * @return string[] classi che svuotano la cache di almeno una pagina (documenti esclusi: contano per tag)
     */
    public static function relevantClasses()
    {
        return \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::trackedClasses();
    }

    /**
     * @return string[] remote_id dei tag `document_type` letti da almeno una tabella live
     */
    public static function relevantDocumentTagRemoteIds()
    {
        return \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::allDocumentTagRemoteIds();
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
