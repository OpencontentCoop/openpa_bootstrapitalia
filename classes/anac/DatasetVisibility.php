<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Un dataset nascosto ("privato", o programmato/scaduto) contiene dati che
 * l'ente non ha reso pubblici: il cron di export ANAC non deve pubblicarne
 * i file (ticket 32493). Vale per tutti gli schemi che leggono i dati da un
 * dataset; non si applica agli schemi basati su documenti o organizzazioni,
 * che hanno una propria visibilita' per singolo contenuto.
 */
class DatasetVisibility
{
    /**
     * @return bool true se l'oggetto e' pubblico adesso. Fail-safe verso la
     *         pubblicazione solo quando lo stato privacy non e' valutabile
     *         (gruppo di stati assente): il comportamento resta quello di prima.
     */
    public static function isPublic(\eZContentObject $object)
    {
        $states = \OpenPABase::initStateGroup('privacy', ['public', 'private', 'scheduled', 'expired']);
        if (!isset($states['privacy.public'])) {
            return true;
        }

        $assigned = $object->attribute('state_id_array');
        if (!is_array($assigned)) {
            return true;
        }
        foreach ($states as $state) {
            if (in_array((int)$state->attribute('id'), array_map('intval', $assigned), true)) {
                return (int)$state->attribute('id') === (int)$states['privacy.public']->attribute('id');
            }
        }

        return true;
    }

    /**
     * Dataset (remote_id) da cui nasce ciascuno schema ANAC. Gli schemi non
     * elencati (documenti, organizzazioni) non dipendono da un dataset.
     */
    private static function datasetRemoteIdsForSchema($schema)
    {
        $premi = ['ammontare_complessivo_premi', 'dati_relativi_ai_premi'];
        $map = [
            'art.4-bis' => ['dati_sui_pagamenti'],
            'art.12-scadenz' => ['scadenzario_obblighi_amministrativi'],
            'art.12-pa-1bis' => ['scadenzario_obblighi_amministrativi'],
            'art.12-rif' => ['riferimenti_normativi'],
            'art.12-atti-gen' => ['atti_amministrativi_generali'],
            'art.12-statuti' => ['statuti_leggi_regionali'],
            'art.36' => ['iban_pagamenti_informatici_c1', 'iban_pagamenti_informatici_c2'],
            'art.36-as' => ['iban_pagamenti_informatici_c1', 'iban_pagamenti_informatici_c2'],
            'art.20' => $premi,
            'art.20-c2' => $premi,
            'art.20-premi' => $premi,
            'art.20-dirig' => $premi,
            'art.20-non-dirig' => $premi,
            'art.26-27-criteri' => ['criteri_modalita_concessione'],
            'art.26-27-atti-concessione' => ['atti_di_concessione'],
            'art.26-27-atto-revoca' => ['atti_di_concessione'],
            'art.26-27-atti' => ['atti_di_concessione'],
            'art.29-PA-prev' => ['bilancio_preventivo'],
            'art.29-PA-cons' => ['bilancio_consuntivo'],
            'art.39-piani' => ['atti_governo_territorio'],
            'art.31-cc' => ['corte_dei_conti'],
            'art.32-cc' => ['costi_contabilizzati'],
            'art.32-qs' => ['servizi_in_rete'],
            'art.32-ca' => ['class_action'],
            'art.42' => ['provvedimenti_straordinari'],
        ];

        return isset($map[$schema]) ? $map[$schema] : [];
    }

    /**
     * @return bool false se lo schema nasce da un dataset che esiste ed e'
     *         nascosto; true in ogni altro caso (schema senza dataset, dataset
     *         assente o pubblico). Usato per non mostrare in pagina il link
     *         a un export di dati non pubblici.
     */
    public static function isSchemaSourcePublic($schema)
    {
        foreach (self::datasetRemoteIdsForSchema($schema) as $remoteId) {
            $object = \eZContentObject::fetchByRemoteID($remoteId);
            if ($object instanceof \eZContentObject && !self::isPublic($object)) {
                return false;
            }
        }

        return true;
    }
}
