<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Responsabile e recapiti di un ufficio (classe `organization`), nella forma
 * che serve agli export ANAC. Estratto da Art13Serializer per riusarlo negli
 * altri schemi che parlano di uffici (art.35: ufficio responsabile, ufficio
 * competente, ufficio istanze): stessa logica, un solo punto da mantenere.
 *
 * - Responsabile: attributo `office_manager` (datatype `openparole`) ->
 *   `time_indexed_role` valido, scelto da OpenPARoles come in tutto il sito
 *   (ruoli scaduti scartati, ordine per `priorita`, il primo vince).
 * - Recapiti: attributo `has_online_contact_point` -> `online_contact_point`
 *   con la matrice `contact` a 3 colonne (tipo, valore, contatto).
 *
 * Tiene una cache per istanza dei responsabili: usare una sola istanza per
 * export, cosi' lo stesso ufficio non si ricalcola.
 */
class OfficeDirectory
{
    /** @var array<int,array|null> id ufficio => responsabile (o null), per istanza */
    private $responsabileCache = [];

    /**
     * @return array|null ['nominativo' => ..., 'qualifica' => ..., 'incaricoDirigenziale' => bool]
     */
    public function fetchResponsabile(\eZContentObject $organizationObject)
    {
        $id = (int)$organizationObject->attribute('id');
        if (array_key_exists($id, $this->responsabileCache)) {
            return $this->responsabileCache[$id];
        }

        $dataMap = $organizationObject->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        if (!isset($dataMap['office_manager'])) {
            return $this->responsabileCache[$id] = null;
        }

        $roles = \OpenPARoles::instance($dataMap['office_manager'])->getRoles();
        $roleObject = reset($roles);

        return $this->responsabileCache[$id] = ($roleObject instanceof \eZContentObject ? $this->buildResponsabileFromRole($roleObject) : null);
    }

    /**
     * Carica i responsabili di PIU' uffici con una sola ricerca Solr invece di
     * una per ufficio (circa 11 ms l'una via OpenPARoles::getRoles(): era il
     * costo piu' grosso della pagina "Articolazione degli uffici").
     *
     * Non ridefinisce la logica dei ruoli: prende la query che OpenPARoles
     * costruisce per il PRIMO ufficio (stessi filtri sul tag "Responsabile",
     * stesso vincolo di validita' nel tempo, stesso ordinamento) e sostituisce
     * solo la condizione `for_entity.id = <id>` con `for_entity.id in [<id>,
     * ...]`. Poiche' l'ordinamento e' globale, il primo ruolo trovato per
     * ciascun ufficio e' lo stesso che darebbe la ricerca singola. Se la
     * configurazione e' diversa dal previsto (query senza quella condizione) non
     * fa nulla e si usa il percorso normale, ufficio per ufficio.
     *
     * @param \eZContentObject[] $offices
     */
    public function preloadResponsabili(array $offices)
    {
        $pending = [];
        foreach ($offices as $office) {
            $id = (int)$office->attribute('id');
            if (!array_key_exists($id, $this->responsabileCache)) {
                $pending[$id] = $office;
            }
        }
        if (count($pending) < 2) {
            return;
        }

        $firstId = (int)array_key_first($pending);
        $dataMap = $pending[$firstId]->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        if (!isset($dataMap['office_manager'])) {
            return;
        }
        try {
            $template = \OpenPARoles::instance($dataMap['office_manager'])->buildQuery(0);
        } catch (\Exception $e) {
            return;
        }
        $needle = 'for_entity.id = ' . $firstId;
        if (strpos($template, $needle) === false || $this->getPaginationSetting($dataMap['office_manager']) === 0) {
            return;
        }

        foreach (array_chunk(array_keys($pending), 100) as $chunk) {
            $query = str_replace($needle, 'for_entity.id in [' . implode(',', $chunk) . ']', $template);
            $firstRoleByEntity = [];
            foreach (SolrQueryReader::fetchObjects($query) as $role) {
                $roleDataMap = $role->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
                if (!isset($roleDataMap['for_entity'])) {
                    continue;
                }
                foreach (self::relatedObjectIds($roleDataMap['for_entity']) as $entityId) {
                    if (!isset($firstRoleByEntity[(int)$entityId])) {
                        $firstRoleByEntity[(int)$entityId] = $role;
                    }
                }
            }
            foreach ($chunk as $officeId) {
                $this->responsabileCache[$officeId] = isset($firstRoleByEntity[$officeId])
                    ? $this->buildResponsabileFromRole($firstRoleByEntity[$officeId])
                    : null;
            }
        }
    }

    /**
     * Stessa regola di OpenPARoles::getRoles(): con paginazione impostata a 0
     * l'attributo non restituisce ruoli (vedi li').
     */
    private function getPaginationSetting(\eZContentObjectAttribute $attribute)
    {
        $roles = \OpenPARoles::instance($attribute);

        return method_exists($roles, 'getPagination') ? (int)$roles->getPagination() : null;
    }

    private function buildResponsabileFromRole(\eZContentObject $roleObject)
    {
        $roleDataMap = $roleObject->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);

        $personName = '';
        if (isset($roleDataMap['person'])) {
            $personIds = self::relatedObjectIds($roleDataMap['person']);
            if (!empty($personIds)) {
                $personObject = \eZContentObject::fetch((int)$personIds[0]);
                if ($personObject instanceof \eZContentObject) {
                    $personName = $personObject->attribute('name');
                }
            }
        }

        // QUALIFICA_DIRIGENTE: il tag "role" di questo time_indexed_role e'
        // sempre "Responsabile" per costruzione (e' il filtro con cui
        // office_manager trova questo ruolo, vedi OpenPARoles::getRoleFilter())
        // - non e' una qualifica nel senso ANAC del termine, e il nostro
        // content model non ha un campo distinto per il titolo formale del
        // dirigente. Lasciato vuoto: coerente con l'esempio ANAC stesso, dove
        // QUALIFICA_DIRIGENTE e' vuota negli esempi scaricabili.
        $qualifica = '';

        $incaricoDirigenziale = isset($roleDataMap['incarico_dirigenziale']) && (bool)$roleDataMap['incarico_dirigenziale']->content();

        return [
            'nominativo' => $personName,
            'qualifica' => $qualifica,
            'incaricoDirigenziale' => $incaricoDirigenziale,
        ];
    }

    /**
     * Recapiti di un ufficio: dal suo `online_contact_point`, vedi parseContattiMatrix().
     *
     * @return array vuoto se l'ufficio non ha un punto di contatto
     */
    public function fetchContatti(\eZContentObject $organizationObject)
    {
        $dataMap = $organizationObject->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        if (!isset($dataMap['has_online_contact_point'])) {
            return [];
        }

        $relatedIds = self::relatedObjectIds($dataMap['has_online_contact_point']);
        if (empty($relatedIds)) {
            return [];
        }

        $contactPointObject = \eZContentObject::fetch((int)$relatedIds[0]);
        if (!$contactPointObject instanceof \eZContentObject) {
            return [];
        }

        return $this->parseContattiMatrix($contactPointObject);
    }

    /**
     * @param \eZContentObject $contactPointObject oggetto di classe `online_contact_point`
     * @return array ['recapitoTelefonico'=>..., 'postaElettronicaOrdinaria'=>..., 'postaElettronicaCertificata'=>...] (solo le chiavi con un valore)
     */
    public function parseContattiMatrix(\eZContentObject $contactPointObject)
    {
        $contactDataMap = $contactPointObject->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        if (!isset($contactDataMap['contact'])) {
            return [];
        }

        // online_contact_point.contact e' un ezmatrix a 3 colonne (type/value/contact,
        // una riga per contatto) - struttura diversa dalla matrice "contacts" a 2
        // colonne (nome/valore) della Homepage: NON riusare OpenPAAttributeContactsHandler
        // qui, e' per l'altra struttura e darebbe dati sbagliati.
        /** @var \eZMatrix $matrix */
        $matrix = $contactDataMap['contact']->content();
        if (!$matrix instanceof \eZMatrix) {
            return [];
        }

        $rows = $matrix->attribute('rows');
        $rows = is_array($rows) && isset($rows['sequential']) ? $rows['sequential'] : [];

        $contatti = [];
        foreach ($rows as $row) {
            $tipo = isset($row['columns'][0]) ? trim($row['columns'][0]) : '';
            $valore = isset($row['columns'][1]) ? trim($row['columns'][1]) : '';
            if ($valore === '') {
                continue;
            }
            // Il tipo e' testo libero scritto dal redattore: si confronta
            // senza maiuscole, punteggiatura e spazi, cosi' "E-mail",
            // "e-mail", "Email", "Tel." funzionano tutti (caso reale: un
            // contatto con "E-mail" non veniva esportato, ticket 32492).
            $tipoNormalizzato = preg_replace('/[^a-z]/', '', strtolower($tipo));
            if (in_array($tipoNormalizzato, ['telefono', 'tel', 'telefonofisso', 'cellulare'], true)) {
                $contatti['recapitoTelefonico'] = self::normalizeTelefono($valore);
            } elseif (in_array($tipoNormalizzato, ['email', 'mail', 'postaelettronica', 'postaelettronicaordinaria'], true)) {
                $contatti['postaElettronicaOrdinaria'] = $valore;
            } elseif (in_array($tipoNormalizzato, ['pec', 'postaelettronicacertificata'], true)) {
                $contatti['postaElettronicaCertificata'] = $valore;
            }
        }

        // Solo per il rendering live (vedi PageRiferimentiContattiProvider) e
        // per il CSV di art.13-rif: toCsvRiferimenti() legge le tre colonne
        // dei contatti una per una per chiave esplicita, quindi li' questa
        // chiave in piu' non finisce mai nell'output. Il JSON di art.13-pa/se
        // invece riusa lo stesso $contatti dentro Ufficio (vedi fetchContatti())
        // e vi finirebbe anche li' se non fosse per il filtro esplicito in
        // Art13Serializer::sanitizeUfficioPerJsonSchema() - MAI rimuovere quel
        // filtro per "semplificare", e' l'unica cosa che tiene 'denominazione'
        // fuori dal JSON pubblico (bug reale trovato in #478, vedi commit
        // collegato). Chi riusa questo metodo per un JSON deve fare lo stesso.
        $contatti['denominazione'] = $contactPointObject->attribute('name');

        // Solo per uso interno (deduplicazione in
        // Art13Serializer::fetchRiferimentiContatti() per id del CONTATTO, non
        // dell'organo che lo referenzia - due organi diversi possono
        // condividere lo stesso online_contact_point, vedi li' per il perche')
        // - MAI esposta nel JSON pubblico, stesso meccanismo/motivo di
        // 'denominazione' sopra.
        $contatti['id'] = (int)$contactPointObject->attribute('id');

        return $contatti;
    }

    /**
     * Lo schema ANAC (commons-v1.0, `Riferimenti`) vuole il telefono e almeno
     * una tra posta ordinaria e certificata.
     *
     * @param array $contatti risultato di fetchContatti()/parseContattiMatrix()
     * @return bool
     */
    public static function contattiCompletiPerSchema(array $contatti)
    {
        if (empty($contatti['recapitoTelefonico'])) {
            return false;
        }

        return !empty($contatti['postaElettronicaOrdinaria']) || !empty($contatti['postaElettronicaCertificata']);
    }

    /**
     * Lo schema ANAC vincola `recapitoTelefonico` a un regex rigido
     * (`^(\+39)?\s?(0\d{1,4}[\s\-]?\d{4,8}|3\d{2}[\s\-]?\d{6,7})$`) che non
     * ammette parentesi - un redattore scrive comunque il numero nel formato
     * che preferisce (es. "(+39) 0472 062176", segnalato da Lorenzo Bertoli
     * su #478, validando con jsonschemavalidator.net). Si normalizza in
     * export invece di vincolare il campo in redazione: rimuove le
     * parentesi (il prefisso resta leggibile senza di esse, "+39 ...") e
     * collassa spazi multipli/tab in un singolo spazio, il minimo
     * indispensabile per rientrare nel pattern senza riscrivere il numero.
     * Non tenta di aggiungere o dedurre un prefisso mancante: un numero gia'
     * fuori formato oltre a questo (es. lettere, troppe cifre) resta
     * segnalato dalla validazione ANAC invece di essere corretto a forza.
     */
    public static function normalizeTelefono($valore)
    {
        $valore = str_replace(['(', ')'], '', $valore);

        return trim(preg_replace('/\s+/', ' ', $valore));
    }

    /**
     * Id degli oggetti collegati da un attributo relazione.
     *
     * @return string[] contentobject_id come stringhe (formato di eZObjectRelationListType::toString())
     */
    public static function relatedObjectIds(\eZContentObjectAttribute $attribute)
    {
        $string = $attribute->toString();

        return $string === '' ? [] : explode('-', $string);
    }
}
