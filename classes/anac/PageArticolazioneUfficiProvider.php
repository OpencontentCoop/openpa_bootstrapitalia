<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Espone a template/view i metodi di raccolta dati di Art13Serializer senza
 * passare dal formato CSV/JSON - stessa fonte dell'export, presentazione
 * diversa (HTML/DataTables invece di file). Nessuna logica di business qui:
 * questa classe non decide COSA mostrare (quello resta in Art13Serializer),
 * solo come renderlo disponibile in una forma pronta per il rendering live
 * (righe appiattite, JSON gia' incorporabile in sicurezza in pagina).
 *
 * Registrata in LiveRenderingRegistry sotto gli schemi art.13-op/art.13-oa e
 * articolazione-uffici -
 * e' quella classe, non questa, a decidere SE una pagina entra in modalita'
 * live (in base a quali schemi_pubblicazione dichiara).
 */
class PageArticolazioneUfficiProvider
{
    private $serializer;

    public function __construct(Serializer\Art13Serializer $serializer = null)
    {
        $this->serializer = $serializer ?: Serializer\Art13Serializer::shared();
    }

    public function getOrganiPolitici()
    {
        return $this->serializer->fetchOrganiConUffici();
    }

    public function getOrganiAmministrativi()
    {
        return $this->serializer->fetchOrganiAmministrativi();
    }

    /**
     * Tabella degli organi di indirizzo politico: una riga per organo
     * {organo, competenzeOrgano, organoUrl}. Gli uffici non si mostrano qui: restano
     * nell'export ANAC (CSV e JSON, invariati) e la relazione con l'organo si legge
     * nella tabella "Articolazione degli uffici" (cms#595).
     *
     * @return string JSON di righe
     */
    public function getOrganiPoliticiRowsJson()
    {
        return $this->toSafeJson($this->organiRows($this->getOrganiPolitici()));
    }

    /**
     * Tabella degli organi di amministrazione e gestione: stesse righe di
     * getOrganiPoliticiRowsJson().
     *
     * @return string JSON di righe
     */
    public function getOrganiAmministrativiRowsJson()
    {
        return $this->toSafeJson($this->organiRows($this->getOrganiAmministrativi()));
    }

    private function organiRows(array $organi)
    {
        $rows = [];
        foreach ($organi as $organo) {
            $rows[] = [
                'organo' => $organo['denominazione'],
                'competenzeOrgano' => $organo['competenze'],
                'organoUrl' => $organo['url'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * @return string JSON di righe {struttura, competenzeStruttura,
     *         denominazione, url, tipologia, competenze, nominativo, telefono,
     *         email} per la tabella "Articolazione degli uffici": una riga per
     *         coppia struttura di appartenenza -> struttura (le prime due
     *         colonne corrispondono a organo/competenzeOrgano della tabella
     *         degli organi). Stessa fonte del CSV articolazione-uffici.
     */
    public function getArticolazioneUfficiRowsJson()
    {
        $rows = [];
        foreach ($this->serializer->fetchStruttureAmministrative() as $struttura) {
            $rows[] = [
                'struttura' => $struttura['struttura'],
                'competenzeStruttura' => $struttura['competenzeStruttura'],
                'denominazione' => $struttura['denominazione'],
                'url' => $struttura['url'] ?? null,
                'tipologia' => $this->translateTipologia($struttura['tipologia']),
                'competenze' => $struttura['competenze'],
                'nominativo' => $struttura['nominativo'],
                'telefono' => $struttura['contatti']['recapitoTelefonico'] ?? '',
                'email' => $struttura['contatti']['postaElettronicaOrdinaria'] ?? '',
            ];
        }

        return $this->toSafeJson($rows);
    }

    /**
     * `$ufficio['tipologia']` resta "Ufficio dirigenziale"/"Ufficio non
     * dirigenziale" in italiano fino a qui: e' il valore canonico che
     * Art13Serializer::toJson()/toCsvOrganiUffici() confrontano letteralmente
     * (es. riga 812, `$isDirigenziale = $ufficio['tipologia'] === 'Ufficio
     * dirigenziale'`) e che lo schema JSON ANAC vuole in italiano - tradurlo
     * prima romperebbe export e confronto. Qui invece il valore finisce solo
     * nella tabella HTML mostrata al visitatore, quindi si traduce
     * esclusivamente qui, un attimo prima di incorporarlo nel JSON di riga.
     */
    private function translateTipologia($tipologia)
    {
        if ($tipologia === 'Ufficio dirigenziale') {
            return \ezpI18n::tr('bootstrapitalia/anac_export', 'Executive office');
        }

        return \ezpI18n::tr('bootstrapitalia/anac_export', 'Non-executive office');
    }

    /**
     * I valori di `denominazione`/`competenze`/`nominativo` sono testo a
     * cura di redattori CMS, non input anonimo - ma vengono incorporati in
     * pagina dentro un blocco <script> come JSON, non mostrati tramite un
     * normale output HTML con escaping automatico del template engine. Un
     * valore che contenga letteralmente la stringa `</script>` chiuderebbe
     * il tag prematuramente e inietterebbe JavaScript arbitrario nella
     * pagina. JSON_HEX_TAG converte `<`/`>` in `<`/`>`, quindi
     * quella sequenza non puo' mai comparire nell'output, qualunque sia il
     * contenuto del campo - JSON_HEX_AMP/APOS/QUOT per lo stesso motivo su
     * `&`/`'`/`"`, che potrebbero altrimenti rompere l'attributo HTML se
     * questo JSON finisse mai incorporato anche li' invece che solo in un
     * blocco <script>.
     */
    private function toSafeJson(array $rows)
    {
        return json_encode(
            $rows,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
    }
}
