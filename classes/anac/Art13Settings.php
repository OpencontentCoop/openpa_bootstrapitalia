<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Le due impostazioni (openpa.ini, [Trasparenza]) che adattano art.13 agli
 * enti locali, indipendenti l'una dall'altra:
 *
 * - `Art13OrganiGestioneTagRemoteId[]` (default vuoto): remote_id dei tag
 *   "tipo di struttura" che identificano gli organi di amministrazione e
 *   gestione (art.13-oa). Elenco vuoto = nessun organo di gestione, quindi
 *   niente tabella e niente export art.13-oa (i comuni non li hanno).
 * - `EnableArt13ArticolazioneUffici` (default enabled): tabella e CSV
 *   "Articolazione degli uffici" (identificativo `articolazione-uffici`),
 *   con tutte le aree e gli uffici. Non e' uno schema ANAC, ma un adattamento
 *   agli enti locali.
 */
class Art13Settings
{
    /** @var array<string,int|null> cache per richiesta di remote_id => id tag (null = non trovato) */
    private static $tagIdCache = [];

    /**
     * @return int[] id numerici dei tag configurati. Un remote_id che non
     *         risolve a nessun tag su questo sito (o vuoto) si scarta con un
     *         warning: l'export non fallisce, ma l'elenco effettivo e' quello
     *         dei soli tag trovati.
     */
    public static function organiGestioneTagIds()
    {
        $remoteIds = (array)\OpenPAINI::variable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', []);

        $ids = [];
        foreach ($remoteIds as $remoteId) {
            $remoteId = trim((string)$remoteId);
            if ($remoteId === '') {
                continue;
            }
            $id = self::resolveTagId($remoteId);
            if ($id !== null && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public static function hasOrganiGestione()
    {
        return count(self::organiGestioneTagIds()) > 0;
    }

    public static function isArticolazioneUfficiEnabled()
    {
        return \OpenPAINI::variable('Trasparenza', 'EnableArt13ArticolazioneUffici', 'enabled') === 'enabled';
    }

    private static function resolveTagId($remoteId)
    {
        if (!array_key_exists($remoteId, self::$tagIdCache)) {
            $tag = \eZTagsObject::fetchByRemoteID($remoteId);
            self::$tagIdCache[$remoteId] = $tag instanceof \eZTagsObject ? (int)$tag->attribute('id') : null;
            if (self::$tagIdCache[$remoteId] === null) {
                \eZDebug::writeWarning(
                    "Art13OrganiGestioneTagRemoteId: nessun tag con remote_id '{$remoteId}' su questo sito, ignorato",
                    __METHOD__
                );
            }
        }

        return self::$tagIdCache[$remoteId];
    }
}
