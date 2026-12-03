<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

use OpenPABootstrapItalia\Anac\CsvLineBuilder;
use OpenPABootstrapItalia\Anac\EmptyExportException;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;
use OpenPABootstrapItalia\Anac\JsonSchemaValidator;
use OpenPABootstrapItalia\Anac\OfficeDirectory;

/**
 * Export art. 35 (cms#487) - Tipologie di procedimento, solo profilo C1.
 *
 * Fonte dati: i contenuti `administrative_procedure` figli della pagina
 * "Tipologie di procedimento". Uffici, persone e orari non si reimmettono: si
 * leggono dai contenuti gia' censiti (`organization`, `place`,
 * `opening_hours_specification`, `public_person`/`time_indexed_role`).
 *
 * Cinque file, un solo giro di lettura:
 *  - art.35-proc, art.35-uff, art.35-uff-istanze, art.35-uff-sost (CSV);
 *  - art.35 (JSON, un file unico con identificativo proprio).
 *
 * La classe e' divisa in due: la lettura dai contenuti (fetchProcedimenti()) e
 * il resto, che lavora su array semplici (modello sotto) ed e' testabile senza
 * database.
 *
 * Modello di un procedimento (array):
 *   tipologia, denominazione, descrizione, riferimentiNormativi, unitaOrganizzativa|'',
 *   ufficioResponsabile{id,denominazione,nominativoResponsabile,contatti},
 *   ufficioCompetente|null{id,denominazione,nominativoResponsabile,contatti},
 *   infoInoltroIstanze|null{id,denominazione,indirizzo,modulistica,contatti,orariApertura[]},
 *   accessoInformazioni, conclusioneProcedimento, dichiarazioneSostitutiva 'SI'|'NO', silenzioAssenso,
 *   strumentiDiTutela, servizioOnline{urlServizio}|{tempiAttivazione}, pagamentiInformatici,
 *   potereSostitutivo|null{id,titolare,ufficio,qualifica,contatti,attivazione}
 *   contatti = ['recapitoTelefonico'?, 'postaElettronicaOrdinaria'?, 'postaElettronicaCertificata'?]
 */
class Art35Serializer
{
    const CLASS_IDENTIFIER = 'administrative_procedure';

    const SCHEMA_IDENTIFIER_PROC = 'art.35-proc';
    const SCHEMA_IDENTIFIER_UFF = 'art.35-uff';
    const SCHEMA_IDENTIFIER_UFF_ISTANZE = 'art.35-uff-istanze';
    const SCHEMA_IDENTIFIER_UFF_SOST = 'art.35-uff-sost';
    const SCHEMA_IDENTIFIER_JSON = 'art.35';

    const SCHEMA_URL = 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.35-v1.0.schema.json';
    const SCHEMA_FILE = 'art.35-v1.0.schema.json';

    /** remote_id della pagina Modulistica (link alla modulistica delle istanze di parte) */
    const MODULISTICA_REMOTE_ID = 'cfd0a916ca48eb7d4a78bb6beb7821f9';

    /** Giorni nell'ordine delle colonne della matrice degli orari (Lunedi..Domenica), scritti come negli esempi ANAC. */
    const GIORNI = ['Lunedi', 'Martedi', 'Mercoledi', 'Giovedi', 'Venerdi', 'Sabato', 'Domenica'];

    /** @var OfficeDirectory */
    private $offices;

    public function __construct(OfficeDirectory $offices = null)
    {
        $this->offices = $offices ?: new OfficeDirectory();
    }

    // ------------------------------------------------------------------
    // Lettura dai contenuti
    // ------------------------------------------------------------------

    /**
     * @param int $pageNodeId nodo della pagina "Tipologie di procedimento"
     * @return array[] un modello per ogni procedimento pubblicato, in ordine di denominazione
     * @throws InvalidAnacSchemaException se un procedimento non e' pubblicabile (messaggio con il nome del procedimento)
     * @throws EmptyExportException se non c'e' nessun procedimento (lo schema vuole almeno un elemento)
     */
    public function fetchProcedimenti($pageNodeId)
    {
        $nodes = \eZContentObjectTreeNode::subTreeByNodeID([
            'Depth' => 1,
            'DepthOperator' => 'eq',
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [self::CLASS_IDENTIFIER],
            'Limitation' => [],
            'AsObject' => true,
            'SortBy' => [['name', true]],
        ], (int)$pageNodeId);

        $procedimenti = [];
        foreach ((array)$nodes as $node) {
            $object = $node->attribute('object');
            // Limitation vuoto: il cron non deve dipendere dai permessi dell'utente che lo lancia. Un procedimento
            // reso privato (o scaduto) non si pubblica: stessa regola di visibilita' dei dataset (DatasetVisibility).
            if (!$object instanceof \eZContentObject || !\OpenPABootstrapItalia\Anac\DatasetVisibility::isPublic($object)) {
                continue;
            }
            $procedimento = $this->buildProcedimento($object);
            self::validateProcedimento($procedimento);
            $procedimenti[] = $procedimento;
        }

        if (empty($procedimenti)) {
            throw new EmptyExportException('Nessun procedimento pubblicato nella pagina "Tipologie di procedimento": nulla da esportare per art.35');
        }

        return $procedimenti;
    }

    /**
     * Cosa c'e' nella pagina, senza costruire il modello completo (nessun ufficio, orario o ruolo letto):
     * serve alla pagina pubblica per nascondere i link ai file senza dati.
     *
     * @param int $pageNodeId
     * @return array ['procedimenti' => int, 'istanze' => bool, 'sostitutivo' => bool]
     */
    public static function describeSource($pageNodeId)
    {
        $nodes = \eZContentObjectTreeNode::subTreeByNodeID([
            'Depth' => 1,
            'DepthOperator' => 'eq',
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [self::CLASS_IDENTIFIER],
            'Limitation' => [],
            'AsObject' => true,
        ], (int)$pageNodeId);

        $result = ['procedimenti' => 0, 'istanze' => false, 'sostitutivo' => false];
        foreach ((array)$nodes as $node) {
            $object = $node->attribute('object');
            if (!$object instanceof \eZContentObject || !\OpenPABootstrapItalia\Anac\DatasetVisibility::isPublic($object)) {
                continue;
            }
            $result['procedimenti']++;
            $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
            foreach (['application_office' => 'istanze', 'substitute_power_holder' => 'sostitutivo'] as $attribute => $key) {
                if (!$result[$key] && isset($dataMap[$attribute]) && !empty(OfficeDirectory::relatedObjectIds($dataMap[$attribute]))) {
                    $result[$key] = true;
                }
            }
        }

        return $result;
    }

    /**
     * @return array modello del procedimento (vedi il commento della classe)
     */
    private function buildProcedimento(\eZContentObject $object)
    {
        $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        $nome = trim((string)$object->attribute('name'));
        $get = function ($identifier) use ($dataMap) {
            return isset($dataMap[$identifier]) ? $dataMap[$identifier] : null;
        };

        $responsabile = $this->singleRelation($get('responsible_office'), $nome, 'Ufficio responsabile');
        $competente = $this->singleRelation($get('competent_office'), $nome, 'Ufficio competente');
        $istanze = $this->singleRelation($get('application_office'), $nome, 'Ufficio istanze');
        $servizio = $this->singleRelation($get('related_public_service'), $nome, 'Servizio pubblico collegato');
        $titolare = $this->singleRelation($get('substitute_power_holder'), $nome, 'Titolare del potere sostitutivo');

        $servizioOnline = null;
        if ($servizio instanceof \eZContentObject) {
            $url = $this->absoluteUrl($servizio);
            if ($url !== null) {
                $servizioOnline = ['urlServizio' => $url];
            }
        }
        if ($servizioOnline === null) {
            $tempi = self::plainText($get('service_activation_time'));
            if ($tempi !== '') {
                $servizioOnline = ['tempiAttivazione' => $tempi];
            }
        }

        return [
            'id' => (int)$object->attribute('id'),
            'tipologia' => self::plainText($get('procedure_type')),
            'denominazione' => self::plainText($get('title')),
            'descrizione' => self::plainText($get('description')),
            'riferimentiNormativi' => self::plainText($get('legal_references')),
            'unitaOrganizzativa' => self::plainText($get('organizational_unit')),
            'ufficioResponsabile' => $responsabile ? $this->buildUfficio($responsabile) : null,
            'ufficioCompetente' => $competente ? $this->buildUfficio($competente) : null,
            'infoInoltroIstanze' => $istanze ? $this->buildInfoIstanze($istanze, $nome) : null,
            'accessoInformazioni' => self::plainText($get('information_access')),
            'conclusioneProcedimento' => self::plainText($get('completion_term')),
            'dichiarazioneSostitutiva' => self::siNo($get('substitute_declaration')),
            'silenzioAssenso' => self::siNo($get('tacit_consent')),
            'strumentiDiTutela' => self::plainText($get('legal_remedies')),
            'servizioOnline' => $servizioOnline,
            'pagamentiInformatici' => $this->urlValue($get('online_payments')),
            'potereSostitutivo' => $titolare ? $this->buildPotereSostitutivo($titolare, self::plainText($get('substitute_power_activation')), $nome) : null,
        ];
    }

    /**
     * Relazione che lo schema ANAC vuole singola: piu' di un oggetto e' un errore
     * (mai il primo scelto in silenzio). Il limite si impone anche nel form e
     * nell'import (openpa.ini MaxRelations), ma i dati possono arrivare da altre vie.
     *
     * @return \eZContentObject|null
     */
    private function singleRelation($attribute, $procedimento, $etichetta)
    {
        if (!$attribute instanceof \eZContentObjectAttribute) {
            return null;
        }
        $ids = OfficeDirectory::relatedObjectIds($attribute);
        if (count($ids) > 1) {
            throw new InvalidAnacSchemaException(
                "Procedimento '{$procedimento}': il campo '{$etichetta}' ha " . count($ids) . ' valori, ne e\' ammesso uno solo'
            );
        }
        if (empty($ids)) {
            return null;
        }
        $object = \eZContentObject::fetch((int)$ids[0]);

        return $object instanceof \eZContentObject ? $object : null;
    }

    private function buildUfficio(\eZContentObject $organization)
    {
        $responsabile = $this->offices->fetchResponsabile($organization);

        return [
            'id' => (int)$organization->attribute('id'),
            'denominazione' => trim((string)$organization->attribute('name')),
            'nominativoResponsabile' => $responsabile ? trim((string)$responsabile['nominativo']) : '',
            'contatti' => self::onlyContatti($this->offices->fetchContatti($organization)),
        ];
    }

    private function buildInfoIstanze(\eZContentObject $organization, $procedimento)
    {
        $ufficio = $this->buildUfficio($organization);
        $dataMap = $organization->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);

        $indirizzo = '';
        $righeOrari = [];
        if (isset($dataMap['has_spatial_coverage'])) {
            $ids = OfficeDirectory::relatedObjectIds($dataMap['has_spatial_coverage']);
            $place = !empty($ids) ? \eZContentObject::fetch((int)$ids[0]) : null;
            if ($place instanceof \eZContentObject) {
                $placeMap = $place->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
                if (isset($placeMap['has_address'])) {
                    $location = $placeMap['has_address']->content();
                    $indirizzo = $location instanceof \eZGmapLocation ? trim((string)$location->attribute('address')) : '';
                }
                if (isset($placeMap['opening_hours_specification'])) {
                    $righeOrari = $this->currentOpeningHoursRows($placeMap['opening_hours_specification']);
                }
            }
        }

        try {
            $orari = self::parseOrari($righeOrari);
        } catch (InvalidAnacSchemaException $e) {
            throw new InvalidAnacSchemaException(
                "Procedimento '{$procedimento}', ufficio istanze '{$ufficio['denominazione']}': " . $e->getMessage()
            );
        }

        return [
            'id' => $ufficio['id'],
            'denominazione' => $ufficio['denominazione'],
            'indirizzo' => $indirizzo,
            'modulistica' => $this->modulisticaUrl(),
            'contatti' => $ufficio['contatti'],
            'orariApertura' => $orari,
        ];
    }

    /**
     * Righe della matrice degli orari (una riga per fascia, sette celle: Lunedi..Domenica)
     * dalla specifica di apertura valida oggi (senza date di validita' o con oggi tra le date).
     *
     * @return string[][]
     */
    private function currentOpeningHoursRows(\eZContentObjectAttribute $relation)
    {
        $today = time();
        foreach (OfficeDirectory::relatedObjectIds($relation) as $id) {
            $spec = \eZContentObject::fetch((int)$id);
            if (!$spec instanceof \eZContentObject) {
                continue;
            }
            $map = $spec->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
            $from = isset($map['valid_from']) ? (int)$map['valid_from']->attribute('data_int') : 0;
            $through = isset($map['valid_through']) ? (int)$map['valid_through']->attribute('data_int') : 0;
            if (($from > 0 && $today < $from) || ($through > 0 && $today > $through + 86399)) {
                continue;
            }
            if (!isset($map['opening_hours'])) {
                continue;
            }
            $matrix = $map['opening_hours']->content();
            if (!$matrix instanceof \eZMatrix) {
                continue;
            }
            $rows = $matrix->attribute('rows');
            $rows = is_array($rows) && isset($rows['sequential']) ? $rows['sequential'] : [];
            $result = [];
            foreach ($rows as $row) {
                $result[] = isset($row['columns']) ? array_values((array)$row['columns']) : [];
            }

            return $result;
        }

        return [];
    }

    private function buildPotereSostitutivo(\eZContentObject $person, $attivazione, $procedimento)
    {
        $dataMap = $person->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        $titolare = trim((string)$person->attribute('name'));

        // Ruolo "attuale" della persona: stessa scelta di OpenPARoles usata in tutto il sito
        // (ruoli scaduti scartati, ordine per priorita', il primo vince). Ufficio e qualifica
        // dal ruolo: `for_entity` e il tag `role`.
        $ufficio = '';
        $qualifica = '';
        $contatti = [];
        if (isset($dataMap['has_role'])) {
            $roles = \OpenPARoles::instance($dataMap['has_role'])->getRoles();
            $role = reset($roles);
            if ($role instanceof \eZContentObject) {
                $roleMap = $role->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
                if (isset($roleMap['role'])) {
                    $qualifica = trim((string)$roleMap['role']->content()->attribute('keyword_string'));
                }
                if (isset($roleMap['for_entity'])) {
                    $ids = OfficeDirectory::relatedObjectIds($roleMap['for_entity']);
                    $entity = !empty($ids) ? \eZContentObject::fetch((int)$ids[0]) : null;
                    if ($entity instanceof \eZContentObject) {
                        $ufficio = trim((string)$entity->attribute('name'));
                        $contatti = self::onlyContatti($this->offices->fetchContatti($entity));
                    }
                }
            }
        }
        // recapiti propri della persona, se li ha: hanno la precedenza su quelli dell'ufficio
        if (isset($dataMap['has_contact_point'])) {
            $ids = OfficeDirectory::relatedObjectIds($dataMap['has_contact_point']);
            $contactPoint = !empty($ids) ? \eZContentObject::fetch((int)$ids[0]) : null;
            if ($contactPoint instanceof \eZContentObject) {
                $own = self::onlyContatti($this->offices->parseContattiMatrix($contactPoint));
                if (OfficeDirectory::contattiCompletiPerSchema($own)) {
                    $contatti = $own;
                }
            }
        }

        return [
            'id' => (int)$person->attribute('id'),
            'titolare' => $titolare,
            'ufficio' => $ufficio,
            'qualifica' => $qualifica,
            'contatti' => $contatti,
            'attivazione' => $attivazione,
        ];
    }

    /** @return string|null indirizzo assoluto https, solo host del SiteURL come negli altri export */
    private function absoluteUrl(\eZContentObject $object)
    {
        $node = $object->attribute('main_node');
        if (!$node instanceof \eZContentObjectTreeNode) {
            return null;
        }
        $host = explode('/', trim(\eZINI::instance()->variable('SiteSettings', 'SiteURL'), '/'), 2)[0];

        return 'https://' . $host . '/' . ltrim($node->attribute('url_alias'), '/');
    }

    /** @throws InvalidAnacSchemaException se la pagina Modulistica non esiste */
    private function modulisticaUrl()
    {
        $object = \eZContentObject::fetchByRemoteID(self::MODULISTICA_REMOTE_ID);
        $url = $object instanceof \eZContentObject ? $this->absoluteUrl($object) : null;
        if ($url === null) {
            throw new InvalidAnacSchemaException(
                'Pagina Modulistica non trovata (remote_id ' . self::MODULISTICA_REMOTE_ID . '): serve il link alla modulistica per i procedimenti su istanza di parte'
            );
        }

        return $url;
    }

    private function urlValue($attribute)
    {
        if (!$attribute instanceof \eZContentObjectAttribute) {
            return '';
        }
        $content = $attribute->content();

        return trim((string)$content);
    }

    /**
     * @return string 'SI' o 'NO' (primo valore selezionato: "Si'" -> SI, altro -> NO), '' se non scelto
     */
    private static function siNo($attribute)
    {
        if (!$attribute instanceof \eZContentObjectAttribute) {
            return '';
        }
        $selected = $attribute->content();
        if (!is_array($selected) || empty($selected)) {
            return '';
        }
        $classContent = $attribute->contentClassAttribute()->content();
        $name = '';
        foreach ((array)$classContent['options'] as $option) {
            if ((string)$option['id'] === (string)$selected[0]) {
                $name = (string)$option['name'];
            }
        }

        return self::normalizzaSiNo($name);
    }

    /** @return string 'SI', 'NO' o '' */
    public static function normalizzaSiNo($valore)
    {
        $chiave = preg_replace('/[^a-z]/', '', strtolower(self::stripAccents(trim((string)$valore))));
        if ($chiave === 'si') {
            return 'SI';
        }
        if ($chiave === 'no') {
            return 'NO';
        }

        return '';
    }

    private static function stripAccents($value)
    {
        return strtr($value, ['à' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', 'À' => 'A', 'È' => 'E', 'É' => 'E', 'Ì' => 'I', 'Ò' => 'O', 'Ù' => 'U']);
    }

    /**
     * Testo su una sola riga da un attributo di testo o ezxmltext.
     */
    public static function plainText($attribute)
    {
        if (!$attribute instanceof \eZContentObjectAttribute) {
            return '';
        }
        $content = $attribute->content();
        if ($content instanceof \eZXMLText) {
            $html = $content->attribute('output')->attribute('output_text');
            $html = preg_replace('/<\/(p|div|li|h[1-6])>|<br\s*\/?>/i', ' ', $html);

            return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }

        return trim(preg_replace('/\s+/u', ' ', (string)$content));
    }

    /** Solo le tre chiavi dello schema (fetchContatti() aggiunge anche 'denominazione' e 'id', che non vanno nel JSON). */
    private static function onlyContatti(array $contatti)
    {
        return array_filter(
            array_intersect_key($contatti, array_flip(['recapitoTelefonico', 'postaElettronicaOrdinaria', 'postaElettronicaCertificata'])),
            function ($v) {
                return $v !== null && $v !== '';
            }
        );
    }

    // ------------------------------------------------------------------
    // Orari (logica pura)
    // ------------------------------------------------------------------

    /**
     * Fasce orarie dalla matrice degli orari di apertura: ogni riga ha sette celle (Lunedi..Domenica)
     * di testo libero, es. "9:00-12:00" o "9:00-12:00 / 15:00-17:00". Cella vuota o "chiuso" = giorno
     * senza fascia in quella riga.
     *
     * Se anche una sola cella non si legge, e' un errore: l'export non pubblica orari incompleti
     * in silenzio.
     *
     * @param string[][] $righe
     * @return array[] lista di ['giorni' => 'Lunedi', 'oraInizio' => '09:00', 'oraFine' => '12:00']
     * @throws InvalidAnacSchemaException
     */
    public static function parseOrari(array $righe)
    {
        $fasce = [];
        $range = '/(\d{1,2})\s*[:.hH]\s*(\d{2})\s*(?:-|–|—|\ba\b|\balle\b)\s*(\d{1,2})\s*[:.hH]\s*(\d{2})/u';
        foreach ($righe as $riga) {
            foreach (array_values((array)$riga) as $indice => $cella) {
                $giorno = isset(self::GIORNI[$indice]) ? self::GIORNI[$indice] : null;
                $testo = trim((string)$cella);
                if ($giorno === null || $testo === '' || in_array(strtolower($testo), ['chiuso', 'chiusa', '-', '–', '—', '/'], true)) {
                    continue;
                }
                if (!preg_match_all($range, $testo, $matches, PREG_SET_ORDER)) {
                    throw new InvalidAnacSchemaException("orario non interpretabile per {$giorno}: '{$testo}' (atteso ad esempio 9:00-12:00)");
                }
                $resto = preg_replace($range, '', $testo);
                if (trim(preg_replace('/[\s\/;,+&\-–—]|\be\b/u', '', $resto)) !== '') {
                    throw new InvalidAnacSchemaException("orario non interpretabile per {$giorno}: '{$testo}' (atteso ad esempio 9:00-12:00)");
                }
                foreach ($matches as $m) {
                    list(, $h1, $m1, $h2, $m2) = $m;
                    if ((int)$h1 > 23 || (int)$h2 > 23 || (int)$m1 > 59 || (int)$m2 > 59) {
                        throw new InvalidAnacSchemaException("orario non valido per {$giorno}: '{$testo}'");
                    }
                    $inizio = sprintf('%02d:%02d', $h1, $m1);
                    $fine = sprintf('%02d:%02d', $h2, $m2);
                    if ($inizio >= $fine) {
                        throw new InvalidAnacSchemaException("orario non valido per {$giorno}: '{$testo}' (l'ora di fine deve seguire quella di inizio)");
                    }
                    $fasce[] = ['giorni' => $giorno, 'oraInizio' => $inizio, 'oraFine' => $fine];
                }
            }
        }

        return $fasce;
    }

    // ------------------------------------------------------------------
    // Validazione dei campi richiesti dallo schema (logica pura)
    // ------------------------------------------------------------------

    /**
     * Gli stessi vincoli dello schema JSON ANAC, controllati prima di scrivere cosi' che il messaggio
     * dica quale procedimento e quale campo, invece di un errore generico dello schema.
     *
     * @throws InvalidAnacSchemaException
     */
    public static function validateProcedimento(array $p)
    {
        $nome = $p['denominazione'] !== '' ? $p['denominazione'] : '(senza denominazione, id ' . (isset($p['id']) ? $p['id'] : '?') . ')';
        $errore = function ($messaggio) use ($nome) {
            throw new InvalidAnacSchemaException("Procedimento '{$nome}': {$messaggio}");
        };

        foreach ([
            'tipologia' => 'Tipologia', 'denominazione' => 'Denominazione', 'descrizione' => 'Descrizione',
            'riferimentiNormativi' => 'Riferimenti normativi', 'accessoInformazioni' => 'Accesso alle informazioni',
            'conclusioneProcedimento' => 'Conclusione del procedimento', 'strumentiDiTutela' => 'Strumenti di tutela',
            'pagamentiInformatici' => 'Pagamenti informatici',
        ] as $campo => $etichetta) {
            if (!isset($p[$campo]) || $p[$campo] === '') {
                $errore("il campo '{$etichetta}' e' obbligatorio");
            }
        }
        foreach (['dichiarazioneSostitutiva' => 'Dichiarazione sostitutiva', 'silenzioAssenso' => 'Silenzio assenso'] as $campo => $etichetta) {
            if (!in_array(isset($p[$campo]) ? $p[$campo] : '', ['SI', 'NO'], true)) {
                $errore("il campo '{$etichetta}' deve essere Si' o No");
            }
        }
        if (!preg_match('#^https?://#', $p['pagamentiInformatici'])) {
            $errore("il campo 'Pagamenti informatici' deve essere un indirizzo che inizia con http:// o https://");
        }

        if (empty($p['ufficioResponsabile'])) {
            $errore("il campo 'Ufficio responsabile' e' obbligatorio");
        }
        self::requireContatti($p['ufficioResponsabile'], 'Ufficio responsabile', $errore);

        if (!empty($p['ufficioCompetente'])) {
            if ($p['ufficioCompetente']['nominativoResponsabile'] === '') {
                $errore("l'ufficio competente '{$p['ufficioCompetente']['denominazione']}' non ha un responsabile indicato (serve il nominativo)");
            }
            self::requireContatti($p['ufficioCompetente'], 'Ufficio competente', $errore);
        }

        if (empty($p['servizioOnline'])) {
            $errore("serve il Servizio pubblico collegato oppure i Tempi di attivazione del servizio");
        }

        if (!empty($p['infoInoltroIstanze'])) {
            $i = $p['infoInoltroIstanze'];
            if ($i['indirizzo'] === '') {
                $errore("l'ufficio istanze '{$i['denominazione']}' non ha un indirizzo (si legge dal luogo collegato all'ufficio)");
            }
            self::requireContatti($i, 'Ufficio istanze', $errore);
            if (empty($i['orariApertura'])) {
                $errore("l'ufficio istanze '{$i['denominazione']}' non ha orari di apertura (si leggono dal luogo collegato all'ufficio)");
            }
        }

        if (!empty($p['potereSostitutivo'])) {
            $s = $p['potereSostitutivo'];
            foreach (['titolare' => 'nome', 'ufficio' => 'ufficio (dal ruolo della persona)', 'qualifica' => 'qualifica (dal ruolo della persona)', 'attivazione' => "'Attivazione del potere sostitutivo'"] as $campo => $etichetta) {
                if ($s[$campo] === '') {
                    $errore("potere sostitutivo: manca {$etichetta}");
                }
            }
            if (!OfficeDirectory::contattiCompletiPerSchema($s['contatti'])) {
                $errore("potere sostitutivo: i recapiti di '{$s['titolare']}' non sono completi (servono telefono e almeno una posta elettronica, della persona o del suo ufficio)");
            }
        }
    }

    private static function requireContatti(array $ufficio, $etichetta, callable $errore)
    {
        if (!OfficeDirectory::contattiCompletiPerSchema($ufficio['contatti'])) {
            $errore("{$etichetta} '{$ufficio['denominazione']}': recapiti non completi (servono telefono e almeno una posta elettronica nel punto di contatto dell'ufficio)");
        }
    }

    // ------------------------------------------------------------------
    // CSV (logica pura)
    // ------------------------------------------------------------------

    private static function csv(array $intestazione, array $righe)
    {
        $lines = [CsvLineBuilder::line($intestazione)];
        foreach ($righe as $riga) {
            $lines[] = CsvLineBuilder::line($riga);
        }

        return implode("\n", $lines) . "\n";
    }

    private static function c(array $contatti, $chiave)
    {
        return isset($contatti[$chiave]) ? $contatti[$chiave] : '';
    }

    public function toCsvProc(array $procedimenti)
    {
        $righe = [];
        foreach ($procedimenti as $p) {
            $servizio = $p['servizioOnline'];
            $righe[] = [
                $p['tipologia'], $p['denominazione'], $p['descrizione'], $p['riferimentiNormativi'], $p['unitaOrganizzativa'],
                $p['ufficioResponsabile']['denominazione'],
                !empty($p['ufficioCompetente']) ? $p['ufficioCompetente']['denominazione'] : '',
                !empty($p['infoInoltroIstanze']) ? $p['infoInoltroIstanze']['denominazione'] : '',
                $p['accessoInformazioni'], $p['conclusioneProcedimento'], $p['dichiarazioneSostitutiva'], $p['silenzioAssenso'],
                $p['strumentiDiTutela'],
                isset($servizio['urlServizio']) ? $servizio['urlServizio'] : $servizio['tempiAttivazione'],
                $p['pagamentiInformatici'],
                !empty($p['potereSostitutivo']) ? $p['potereSostitutivo']['ufficio'] : '',
            ];
        }

        return self::csv(['TIPOLOGIA', 'DENOMINAZIONE', 'DESCRIZIONE', 'RIFERIMENTI', 'UNITA_RESP_ISTRUTTORIA', 'UFFICIO_RESPONSABILE', 'UFFICIO_COMPETENTE', 'UFFICIO_ISTANZA_DI_PARTE', 'MOD_INFORMAZIONI', 'TERMINI_RILEVANTI', 'DICH_SOSTITUTIVA', 'SILENZIO_ASSENSO', 'STRUMENTI_DI_TUTELA', 'SERVIZIO_ONLINE', 'MOD_PAGAMENTO', 'UFFICIO_POTERE_SOSTITUTIVO'], $righe);
    }

    /** Un ufficio una volta sola, anche se e' responsabile o competente di piu' procedimenti. */
    public function toCsvUff(array $procedimenti)
    {
        $uffici = [];
        foreach ($procedimenti as $p) {
            foreach (['ufficioResponsabile', 'ufficioCompetente'] as $chiave) {
                if (!empty($p[$chiave]) && !isset($uffici[$p[$chiave]['id']])) {
                    $uffici[$p[$chiave]['id']] = $p[$chiave];
                }
            }
        }
        $righe = [];
        foreach ($uffici as $u) {
            $righe[] = [$u['denominazione'], $u['nominativoResponsabile'], self::c($u['contatti'], 'recapitoTelefonico'), self::c($u['contatti'], 'postaElettronicaOrdinaria'), self::c($u['contatti'], 'postaElettronicaCertificata')];
        }

        return self::csv(['DENOMINAZIONE', 'RESPONSABILE', 'TELEFONO', 'POSTA_ORDINARIA', 'POSTA_CERTIFICATA'], $righe);
    }

    /** Solo i procedimenti su istanza di parte; una riga per ogni fascia oraria, un ufficio una volta sola. */
    public function toCsvUffIstanze(array $procedimenti)
    {
        $uffici = [];
        foreach ($procedimenti as $p) {
            if (!empty($p['infoInoltroIstanze']) && !isset($uffici[$p['infoInoltroIstanze']['id']])) {
                $uffici[$p['infoInoltroIstanze']['id']] = $p['infoInoltroIstanze'];
            }
        }
        $righe = [];
        foreach ($uffici as $u) {
            foreach ($u['orariApertura'] as $fascia) {
                $righe[] = [$u['denominazione'], $u['indirizzo'], $u['modulistica'], self::c($u['contatti'], 'recapitoTelefonico'), self::c($u['contatti'], 'postaElettronicaOrdinaria'), self::c($u['contatti'], 'postaElettronicaCertificata'), $fascia['giorni'], $fascia['oraInizio'], $fascia['oraFine']];
            }
        }

        return self::csv(['DENOMINAZIONE', 'INDIRIZZO', 'ATTI_MODULISTICA', 'TELEFONO', 'POSTA_ORDINARIA', 'POSTA_CERTIFICATA', 'APERTURA_UFF_GG', 'APERTURA_UFF_DA', 'APERTURA_UFF_A'], $righe);
    }

    /** Una riga per ciascun titolare distinto del potere sostitutivo. */
    public function toCsvUffSost(array $procedimenti)
    {
        $titolari = [];
        foreach ($procedimenti as $p) {
            if (!empty($p['potereSostitutivo']) && !isset($titolari[$p['potereSostitutivo']['id']])) {
                $titolari[$p['potereSostitutivo']['id']] = $p['potereSostitutivo'];
            }
        }
        $righe = [];
        foreach ($titolari as $t) {
            $righe[] = [$t['titolare'], $t['ufficio'], $t['qualifica'], self::c($t['contatti'], 'recapitoTelefonico'), self::c($t['contatti'], 'postaElettronicaOrdinaria'), self::c($t['contatti'], 'postaElettronicaCertificata'), $t['attivazione']];
        }

        return self::csv(['TITOLARE', 'DENOMINAZIONE', 'QUALIFICA', 'TELEFONO', 'POSTA_ORDINARIA', 'POSTA_CERTIFICATA', 'ATTIVAZIONE'], $righe);
    }

    // ------------------------------------------------------------------
    // JSON (logica pura)
    // ------------------------------------------------------------------

    /**
     * @param string $dataPrimaPubblicazione gg/mm/aaaa
     * @param string $dataUltimaModifica gg/mm/aaaa
     * @param array|null $amministrazione ['codiceFiscale' => ..., 'denominazione' => ...]; se null si legge dal sito (IntestazioneProvider)
     * @throws InvalidAnacSchemaException se il JSON non e' conforme allo schema
     */
    public function toJson($dataPrimaPubblicazione, $dataUltimaModifica, array $procedimenti, array $amministrazione = null)
    {
        $data = [
            '$schema' => self::SCHEMA_URL,
            'intestazione' => [
                'amministrazione' => $amministrazione !== null ? $amministrazione : \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
            'procedimenti' => array_map([$this, 'buildJsonProcedimento'], $procedimenti),
        ];

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        JsonSchemaValidator::validate(self::SCHEMA_FILE, $json);

        return $json;
    }

    private function buildJsonProcedimento(array $p)
    {
        $json = [
            'tipologia' => $p['tipologia'],
            'denominazione' => $p['denominazione'],
            'descrizione' => $p['descrizione'],
            'riferimentiNormativi' => $p['riferimentiNormativi'],
        ];
        if ($p['unitaOrganizzativa'] !== '') {
            $json['unitaOrganizzativa'] = $p['unitaOrganizzativa'];
        }
        $json['ufficioResponsabile'] = [
            'denominazione' => $p['ufficioResponsabile']['denominazione'],
            'contatti' => $p['ufficioResponsabile']['contatti'],
        ];
        if (!empty($p['ufficioCompetente'])) {
            $json['ufficioCompetente'] = [
                'denominazione' => $p['ufficioCompetente']['denominazione'],
                'nominativoResponsabile' => $p['ufficioCompetente']['nominativoResponsabile'],
                'contatti' => $p['ufficioCompetente']['contatti'],
            ];
        }
        if (!empty($p['infoInoltroIstanze'])) {
            $i = $p['infoInoltroIstanze'];
            $json['infoInoltroIstanze'] = [
                'denominazione' => $i['denominazione'],
                'indirizzo' => $i['indirizzo'],
                'modulistica' => $i['modulistica'],
                'contatti' => $i['contatti'],
                'orariApertura' => $i['orariApertura'],
            ];
        }
        $json['accessoInformazioni'] = $p['accessoInformazioni'];
        $json['conclusioneProcedimento'] = $p['conclusioneProcedimento'];
        $json['dichiarazioneSostitutiva'] = $p['dichiarazioneSostitutiva'];
        $json['silenzioAssenso'] = $p['silenzioAssenso'];
        $json['strumentiDiTutela'] = $p['strumentiDiTutela'];
        $json['servizioOnline'] = $p['servizioOnline'];
        $json['pagamentiInformatici'] = $p['pagamentiInformatici'];
        if (!empty($p['potereSostitutivo'])) {
            $s = $p['potereSostitutivo'];
            $json['potereSostitutivo'] = [
                'titolare' => $s['titolare'],
                'ufficio' => $s['ufficio'],
                'qualifica' => $s['qualifica'],
                'contatti' => $s['contatti'],
                'attivazione' => $s['attivazione'],
            ];
        }

        return $json;
    }
}
