# Art. 13 — rifacimento per i comuni (organi, articolazione degli uffici) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Adattare l'export e le tabelle di art. 13 ai comuni, che non hanno organi amministrativi: organi di gestione solo se configurati, nuova tabella ed export "Articolazione degli uffici" con tutte le aree e gli uffici, organi politici visibili anche senza uffici.

**Architecture:** Due interruttori indipendenti in `openpa.ini` `[Trasparenza]`. (1) `Art13OrganiGestioneTagRemoteId[]` (default vuoto): `art.13-oa` esiste solo se l'elenco di tag non è vuoto, e gli organi sono gli `organization` con uno di quei tag. (2) `EnableArt13ArticolazioneUffici` (default `enabled`): tabella e CSV `articolazione-uffici`, uno "schema virtuale" ancorato alla pagina che dichiara `art.13-as`, senza nuova opzione in `schema_pubblicazione` (nessuna modifica all'installer). Un solo punto (`SchemaPubblicazioneLookup`) decide quali schemi una pagina espone, così tabelle, link e cache seguono da soli.

**Tech Stack:** PHP 7.4 (niente sintassi PHP 8), eZ Publish legacy, Solr (ezfind), template `.tpl`, DataTables, test PHP stile `tests/test_*.php` lanciati nel container `sito-comunale-dev-app-1`.

**Spec:** richiesta di Marco del 2026-12-18 (nella conversazione) + schema reale `art.13-v1.0.schema.json` scaricato il 2026-12-18: `Organo.uffici` è obbligatorio con `minItems: 0`, quindi `"uffici": []` è valido.

## Global Constraints

- Branch `feature/anac-art13-schema-rework` (da `origin/master`). Mai push senza conferma di Marco; nessun commit senza richiesta; nessun bump di versione.
- Nome del file di export: `articolazione-uffici-AAAAMMGG-AAAAMMGG.csv` (+ `articolazione-uffici-latest.csv`), identificativo `articolazione-uffici`. Non è uno schema ANAC: adattamento per gli enti locali, da dichiarare nella documentazione.
- Nessun nuovo valore in `schema_pubblicazione`: `SchemaPubblicazioneLookup::OPTION_IDS` e il repo `installer` non cambiano.
- `art.13-rif` resta com'è come formato e pubblica i contatti di **tutte** le unità organizzative.
- Nel CSV ANAC (`art.13-op`/`art.13-oa`) un organo senza uffici non ha righe. Nel JSON ANAC compare con `"uffici": []`.
- La tabella "Articolazione degli uffici" non ha l'etichetta "organi". Colonne, nello stesso ordine della tabella degli organi: Struttura di appartenenza, Competenze (struttura di appartenenza), Ufficio, Tipologia, Competenze (ufficio), Responsabile, Telefono, Email. Una riga per coppia struttura padre → struttura figlia (padre da `hold_employment`; un ufficio con più padri compare una volta per padre); le strutture senza padre hanno le prime due colonne vuote. Stesso schema delle colonne nel CSV `articolazione-uffici` (decisione di Marco, 2026-12-18).
- **JSON `art.13-pa`/`art.13-se` (deciso da Marco il 2026-12-18):** resta conforme ANAC e contiene solo organi: politici (con `"uffici": []` se non ne hanno) e di gestione se configurati. Aree e uffici dell'articolazione NON entrano nel JSON (lo schema li accetta solo dentro un organo, `additionalProperties: false`; niente organo sintetico). Un ente C2 senza tag configurati non ha organi: il JSON `art.13-se` non si pubblica (`EmptyExportException`, già nascosta nel banner da `HideExportErrors`). Il CSV e la tabella `articolazione-uffici` sono l'unico posto dove compare l'elenco completo.
- Stringhe i18n nel contesto `bootstrapitalia/anac_export`, sorgente inglese; traduzioni IT, DE, EN nei `.ts` e su POEditor (tag `openpa_bootstrapitalia`); controllare `git diff --stat` dopo ogni pull (vedi CLAUDE.md root).
- Nomi di classi, file e branch in inglese; testi per il cittadino in italiano semplice.
- Una classe nuova in `classes/anac/` richiede `php bin/php/ezpgenerateautoloads.php -e` nel container.

## Review Focus

- Elenco di tag con un `remote_id` che non esiste su quel tenant: si salta con un warning nel log del cron, senza far fallire l'export (e senza far credere che l'elenco sia valido).
- Un organo di gestione che è anche figlio di un altro organo con lo stesso tag: compare due volte (come organo e come ufficio). Va documentato; la scelta dei tag è dell'amministratore.
- Elenco vuoto dopo che `art.13-oa` era già stato pubblicato: i file storici restano (immutabili), il link sparisce dalla pagina, il cron non scrive più nulla.
- Ordine delle righe di `articolazione-uffici`: deve essere deterministico (struttura, denominazione, poi id), altrimenti l'ordine di Solr cambia l'hash e genera versioni datate spurie.
- Pagina con migliaia di unità (un tenant QA: 6201 `organization`): la tabella nuova non deve peggiorare il tempo di rendering misurato oggi (circa 22 ms per ufficio).

## File Structure

- Create `classes/anac/Art13Settings.php`: lettura delle due impostazioni INI (tag di gestione risolti in id, interruttore articolazione).
- Modify `classes/anac/Serializer/Art13Serializer.php`: organi di gestione per tag, righe ufficio estratte in un metodo riusabile, tutte le strutture amministrative, contatti di tutte le unità, CSV `articolazione-uffici`.
- Modify `classes/anac/PageArticolazioneUfficiProvider.php`: organi senza uffici in tabella, nuovo `getArticolazioneUfficiRowsJson()`.
- Modify `classes/SchemaPubblicazioneLookup.php`: schemi virtuali, filtro degli schemi disattivati, etichetta.
- Modify `classes/anac/LiveRenderingRegistry.php`: provider e classe sostituita per `articolazione-uffici`.
- Modify `classes/services/content_trasparenza.php`: titoli delle tabelle, colonne.
- Modify `cronjobs/anac_export.php` (`publishArt13()`): organi di gestione condizionati, nuovo export.
- Modify `design/bootstrapitalia2/templates/openpa/full/parts/amministrazione_trasparente/live_rendering_blocks.tpl`: intestazioni e colonne della tabella nuova, riga organo senza ufficio.
- Modify `settings/openpa.ini.append.php`, `classes/anac/CLAUDE.md`, `translations/*/translation.ts`.
- Create `classes/anac/schema/art.13-v1.0.schema.json` (senza BOM) per i test.
- Tests in `tests/`: vedi i singoli task.

---

### Task 0: Verifiche in sola lettura (due tenant QA)

**Files:** nessuno (note nel piano a fine task).

- [ ] **Step 1:** Elencare i tag figli di "Struttura amministrativa" realmente usati su QA (Area `bd177d06…`, Ufficio `ffa0db96…` da `tagtree_csv/organizzazione.csv`; "Ente" sta in un altro ramo, `/891/1265/1270/1274/`). Esito atteso: solo Area e Ufficio. Se compaiono altri tag, decidere se la tabella nuova li include (di default sì: tutto il ramo).
- [ ] **Step 2:** Contare gli `organization` per ramo (politica / amministrativa) su QA e annotare il tempo attuale della pagina "Articolazione degli uffici" come base per il confronto del Task 7.
- [ ] **Step 3:** Verificare quali tenant hanno `art.13-oa` già legato (`trasparenza-c1/installer.yml` lo elenca oggi tra gli schemi della pagina): con il default vuoto la sua tabella sparisce. Marco ha confermato che nessun ente lo pubblica in produzione; qui si controlla solo su QA.

### Task 1: Impostazioni e schema virtuale

**Files:**
- Create: `classes/anac/Art13Settings.php`, `classes/anac/schema/art.13-v1.0.schema.json`
- Modify: `classes/SchemaPubblicazioneLookup.php`, `settings/openpa.ini.append.php`
- Test: `tests/test_art13_settings.php`, `tests/test_schema_pubblicazione_lookup_art13_virtual.php`

**Interfaces:**
- Produces: `Art13Settings::organiGestioneTagIds(): int[]` (id numerici risolti da `eZTagsObject::fetchByRemoteID`, remote_id non risolti scartati con `eZDebug::writeWarning`), `Art13Settings::hasOrganiGestione(): bool`, `Art13Settings::isArticolazioneUfficiEnabled(): bool`.
- Produces: `SchemaPubblicazioneLookup::SCHEMA_ARTICOLAZIONE_UFFICI = 'articolazione-uffici'`, `isSchemaEnabled(string $schema): bool` (vero per tutti gli schemi tranne `art.13-oa` senza tag e `articolazione-uffici` disattivato).
- Produces: `schemasForObject()` ora esclude gli schemi non attivi e, per una pagina che dichiara `art.13-as`, aggiunge `articolazione-uffici` se attivo; `fetchAllBindings()` aggiunge `articolazione-uffici` => lo stesso oggetto di `art.13-as`.

- [ ] **Step 1: Write the failing tests.** `test_art13_settings.php`: con INI vuoto `hasOrganiGestione()` è `false`; con un `remote_id` reale di tag (creato nel test e rimosso a fine test) `organiGestioneTagIds()` restituisce quell'id; con un `remote_id` inesistente restituisce `[]` e non lancia. `test_schema_pubblicazione_lookup_art13_virtual.php`: su una pagina con `schema_pubblicazione` = `art.13-as` + `art.13-oa` e INI default, `schemasForObject()` contiene `articolazione-uffici` e NON `art.13-oa`; con un tag configurato contiene `art.13-oa`; con `EnableArt13ArticolazioneUffici=disabled` non contiene `articolazione-uffici`.
- [ ] **Step 2:** Lanciare i due test nel container: FAIL (classe e costanti non definite).
- [ ] **Step 3: Implement** `Art13Settings` e le modifiche a `SchemaPubblicazioneLookup`. Le INI sono in `[Trasparenza]`: `Art13OrganiGestioneTagRemoteId[]` (vuoto) e `EnableArt13ArticolazioneUffici=enabled`, con commento in `openpa.ini.append.php` che spiega i due interruttori. Aggiungere la voce `'articolazione-uffici' => 'Office structure'` a `LABELS`.
- [ ] **Step 4:** Copiare lo schema ANAC senza BOM in `classes/anac/schema/` (scaricato in `/private/tmp/claude-501/s/125573708307/scratchpad/art13dl/art13.json`, rimuovere i primi tre byte).
- [ ] **Step 5:** Rigenerare gli autoload, rilanciare i test e `php tests/test_schema_pubblicazione_lookup_art12.php` (regressione): PASS.
- [ ] **Step 6:** Commit (solo su richiesta di Marco).

### Task 2: Serializer — organi di gestione per tag, strutture, contatti

**Files:**
- Modify: `classes/anac/Serializer/Art13Serializer.php`
- Test: `tests/test_art13_fetch_organi_gestione_by_tag.php` (sostituisce `test_art13_fetch_organi_amministrativi_vertice.php`, da rimuovere), `tests/test_art13_fetch_strutture_amministrative.php`, aggiornare `tests/test_art13_fetch_riferimenti_contatti_organization_scope.php`

**Interfaces:**
- Consumes: `Art13Settings::organiGestioneTagIds()`.
- Produces: `fetchOrganiAmministrativi(): array` mantiene firma e forma (`denominazione`, `competenze`, `uffici`) ma le radici sono gli `organization` taggati con uno dei tag configurati (query `raw[subattr_type___tag_ids____si] in [...]`, letta con `SolrQueryReader::fetchObjects`); elenco di tag vuoto => `[]` senza interrogare Solr. Il vincolo "hold_employment vuoto" sparisce; `fetchVerticeAmministrativi()` si elimina.
- Produces: `fetchStruttureAmministrative(): array` — righe piatte `[struttura, competenzeStruttura, tipologia, denominazione, competenze, nominativo, qualifica, contatti, url]` (`struttura`/`competenzeStruttura` = padre via `hold_employment`, stringhe vuote se manca) per ogni `organization` sotto "Struttura amministrativa" (`TAG_REMOTE_ID_STRUTTURA_AMMINISTRATIVA`, comprende Area e Ufficio), una riga per coppia padre-figlio (la mappa è `getChildIdsByParent()`, già costruita una volta per istanza), ordinate per `struttura`, `denominazione`, poi `id`; stesso costruttore di riga di `fetchUfficiFigli()`, estratto in un metodo privato `buildUfficioRow(\eZContentObject $o): array`, con `preloadResponsabili()` su tutti gli oggetti.
- Produces: `toCsvArticolazioneUffici(array $strutture): string` — intestazione `DENOMINAZIONE_STRUTTURA_DI_APPARTENENZA;COMPETENZE_STRUTTURA_DI_APPARTENENZA;DENOMINAZIONE_UFFICIO_DIRIGENZIALE;DENOMINAZIONE_UFFICIO_NON_DIRIGENZIALE;COMPETENZE_UFFICIO;NOMINATIVO_DIRIGENTE;QUALIFICA_DIRIGENTE;RECAPITO_TELEFONICO;POSTA_ELETTRONICA_ORDINARIA;POSTA_ELETTRONICA_CERTIFICATA` (come `art.13-op`, con `ORGANO` sostituito da `STRUTTURA_DI_APPARTENENZA`).
- Produces: `fetchRiferimentiContatti()` legge i contatti di tutti gli `organization` delle due strutture (politica e amministrativa) con una query piatta, deduplicati per id di `online_contact_point`, senza dipendere dalla configurazione degli organi di gestione.

- [ ] **Step 1: Write the failing tests** con oggetti reali creati e rimossi a fine test (stile dei test `art13_*` esistenti):
  - `organi_gestione_by_tag`: con un tag configurato, `fetchOrganiAmministrativi()` restituisce solo gli `organization` con quel tag, anche se hanno `hold_employment` valorizzato; senza tag restituisce `[]`.
  - `strutture_amministrative`: due Aree (una di vertice) e tre Uffici (uno con due padri), un oggetto taggato "Ente" e uno sotto "Struttura politica": il risultato contiene solo le strutture amministrative; l'area di vertice ha struttura vuota; l'ufficio con due padri compare due volte; il CSV ha 1 intestazione + 1 riga per coppia e la colonna dirigenziale/non dirigenziale segue `incaricoDirigenziale`.
  - `riferimenti_contatti`: un organo politico, un'area e un ufficio con contatto proprio compaiono tutti; un `online_contact_point` di un evento no; due unità con lo stesso contatto producono un solo riferimento.
- [ ] **Step 2:** Lanciare i test: FAIL.
- [ ] **Step 3: Implement** i metodi sopra. Per l'ordine usare `usort` con tie-break su id (PHP 7.4 non ha sort stabile).
- [ ] **Step 4:** Rilanciare i tre test e `test_art13_fetch_ufficio_figli_duplicate_roots_memoization.php`, `test_art13_ufficio_bulk_loading.php`: PASS.
- [ ] **Step 5:** Commit (solo su richiesta di Marco).

### Task 3: Organi senza uffici — JSON ANAC e tabella

**Files:**
- Modify: `classes/anac/PageArticolazioneUfficiProvider.php`
- Test: `tests/test_art13_organi_senza_uffici.php`

**Interfaces:**
- Produces: `PageArticolazioneUfficiProvider::flattenRows()` aggiunge, per un organo senza uffici, una riga con `organo`, `competenzeOrgano` valorizzati e le colonne dell'ufficio vuote (`denominazione` stringa vuota, `url` null).
- Produces: `PageArticolazioneUfficiProvider::getArticolazioneUfficiRowsJson(): string` — righe piatte `{struttura, competenzeStruttura, denominazione, url, tipologia, competenze, nominativo, telefono, email}` (le prime due corrispondono a `organo`/`competenzeOrgano` della tabella degli organi) da `fetchStruttureAmministrative()`, stesso `toSafeJson()`.

- [ ] **Step 1: Write the failing test.** (a) `toCsvOrganiUffici()` con due organi, uno senza uffici: nessuna riga per quello senza uffici. (b) `toJson()` con gli stessi organi: l'organo senza uffici ha `"uffici": []`; l'output, validato con `JsonSchemaValidator` contro `art.13-v1.0.schema.json`, è conforme (la validazione serve solo al test, non va aggiunta a `toJson()`). (c) `flattenRows` produce una riga per l'organo senza uffici, con `denominazione` vuota.
- [ ] **Step 2:** Lanciare il test: (a) e (b) passano già, (c) FAIL. Se (b) fallisce, correggere `filtraUfficiValidiPerJsonSchema()`.
- [ ] **Step 3: Implement** `flattenRows` e `getArticolazioneUfficiRowsJson`.
- [ ] **Step 4:** Rilanciare: PASS. Aggiornare l'intestazione della sezione "Cosa manca" di `classes/anac/CLAUDE.md` (la scelta su CSV e JSON è ora verificata sullo schema reale).

- [ ] **Step 5 (JSON, caso comune):** aggiungere al test un comune senza organi di gestione: `toJson()` contiene solo gli organi politici, nessuna chiave con aree/uffici dell'articolazione, ed è valido contro lo schema reale. Aggiungere un caso C2 senza organi: `toJson()` lancia `EmptyExportException`.

### Task 4: Registro delle tabelle live e titoli

**Files:**
- Modify: `classes/anac/LiveRenderingRegistry.php`, `classes/services/content_trasparenza.php`
- Test: `tests/test_live_rendering_registry.php` (estendere), `tests/test_content_trasparenza_art13_titles.php`

**Interfaces:**
- Produces: `LiveRenderingRegistry::PROVIDERS['articolazione-uffici'] = [PageArticolazioneUfficiProvider::class, 'getArticolazioneUfficiRowsJson']`; `REPLACES_CLASS_IDENTIFIER['articolazione-uffici'] = 'organization'`.
- Produces: `getLiveRenderingBlockTitle()` — per `art.13-op`/`art.13-oa` il titolo torna ad essere l'etichetta dello schema, senza il prefisso "Uffici degli"; per `articolazione-uffici` l'etichetta "Office structure". La stringa `Offices of %label` non si usa più: toglierla dai `.ts` solo se nessun altro codice la usa (controllare con grep).
- `HideLiveRenderingBlockIfEmpty[]=art.13-oa` in `openpa.ini.append.php` (un elenco di tag senza organi corrispondenti non mostra una tabella vuota).

- [ ] **Step 1: Write the failing tests:** `hasProvider('articolazione-uffici')` vero con `EnableAnacLiveRendering=enabled`; il titolo di `art.13-op` non contiene più "Uffici degli"; `getLiveRenderingReplacedClasses()` contiene `organization` per una pagina con solo `articolazione-uffici`.
- [ ] **Step 2:** FAIL. **Step 3:** implementare. **Step 4:** PASS, più `test_live_rendering_registry.php` e `test_live_rendering_provider_error_isolated.php` invariati.

### Task 5: Template della tabella e riga organo senza ufficio

**Files:**
- Modify: `design/bootstrapitalia2/templates/openpa/full/parts/amministrazione_trasparente/live_rendering_blocks.tpl`
- Test: verifica manuale in locale (Task 7), nessun test automatico per il template.

- [ ] **Step 1:** Aggiungere il ramo `articolazione-uffici` nelle intestazioni (Struttura di appartenenza, Competenze (struttura di appartenenza), Ufficio, Tipologia, Competenze (ufficio), Responsabile, Telefono, Email: "Body"/"organ" della tabella degli organi diventano le due etichette nuove, le altre sono già presenti) e nelle `columns` DataTables (testo via `render.text()`, denominazione come link se `url`), con `order: [[0, 'asc']]`.
- [ ] **Step 2:** Nel ramo di default (organi) le celle dell'ufficio vuote restano vuote: nessun "undefined" e nessun link vuoto. Verificare nel JS che il rendering gestisca `denominazione === ''` e `url === null`.
- [ ] **Step 3:** Titolo e `id` dell'ancora: `live-rendering-articolazione-uffici-title` (il link `#live-rendering-art-13-rif-title` dell'installer non cambia).

### Task 6: Cron — organi di gestione condizionati e nuovo export

**Files:**
- Modify: `cronjobs/anac_export.php` (`publishArt13()`)
- Test: `tests/test_art13_cron_wiring.php` (kernel; il cron non è includibile, quindi si verifica lo stato dopo l'esecuzione reale su QA, come per art.42)

**Interfaces:**
- `art.13-oa` si pubblica solo se `Art13Settings::hasOrganiGestione()`; altrimenti `$organiAmministrativi = []`, nessun file, nessun errore. `$organi` per il JSON resta `array_merge(politici, amministrativi)`.
- `articolazione-uffici`: se `Art13Settings::isArticolazioneUfficiEnabled()`, `ExportPublisher('articolazione-uffici', $asRootNodeId)` con `publishSingle($serializer->toCsvArticolazioneUffici($strutture), 'csv')`, stesso `try/catch`, `ExportErrorTracker` e liste `$ownedIdentifiers`/`$succeeded`/`$identifierObjects` di tutti gli altri schemi di art.13. Ancoraggio: `$asRootObject` (pagina di `art.13-op`, in mancanza di `art.13-oa`), come `art.13-as`.
- `HideExportErrors[]` per `art.13-se` resta: un C2 senza tag configurati produce `EmptyExportException` sul JSON, non segnalata nel banner.

- [ ] **Step 1:** Implementare le due modifiche.
- [ ] **Step 2:** Eseguire il cron nel container locale (`runcronjobs.php … changesection`) con elenco vuoto: nessun file `art.13-oa`, presente `articolazione-uffici-*.csv`. Poi con un tag configurato: presente `art.13-oa`. Poi con `EnableArt13ArticolazioneUffici=disabled`: nessun nuovo file `articolazione-uffici`.
- [ ] **Step 3:** Verificare che il CSV `articolazione-uffici` raggiunga l'url pubblico `…/Articolazione-degli-uffici/articolazione-uffici-AAAAMMGG-AAAAMMGG.csv` e che un secondo run con dato invariato non pubblichi una nuova versione.

### Task 7: Documentazione, traduzioni, verifica finale

**Files:**
- Modify: `classes/anac/CLAUDE.md` (sezioni art.13: organi di gestione per tag, schema virtuale, `articolazione-uffici` non ANAC, "Cosa manca"), `translations/{untranslated,ita-IT,ger-DE,eng-GB}/translation.ts`

- [ ] **Step 1:** Nuove stringhe (contesto `bootstrapitalia/anac_export`): `Office structure` → IT "Articolazione degli uffici", DE "Ämtergliederung", EN "Office structure". Aggiungere a mano il blocco nei `.ts` e i term su POEditor (API dirette, vedi CLAUDE.md root); controllare `git diff --stat`.
- [ ] **Step 2:** Test in locale, uno per punto: tabella organi politici con un organo senza uffici; tabella "Articolazione degli uffici" senza etichetta "organi"; con tag configurato compaiono la tabella organi di gestione e `art.13-oa`; con `EnableArt13ArticolazioneUffici=disabled` la tabella e il link spariscono; JSON `art.13-pa` valido contro lo schema reale; CSV con le stesse intestazioni dell'esempio ANAC per `art.13-op`/`art.13-oa`.
- [ ] **Step 3:** Tempo di rendering su un tenant QA (6201 `organization`): non peggiore della base misurata nel Task 0.
- [ ] **Step 4:** Eseguire tutti i test `tests/test_art13_*`, `tests/test_live_rendering_*`, `tests/test_schema_pubblicazione_lookup_*`: PASS. PHPStan (regole PHP 7.4 della memoria) sui file toccati.
- [ ] **Step 5:** Aggiornare la descrizione dell'issue cms#478 con le scelte (su richiesta di Marco).

## Self-review

- Copertura: organi senza uffici in tabella (T3), JSON `uffici: []` verificato sullo schema reale (T3), CSV senza riga (T3), organi di gestione da tag con default vuoto (T1-T2), tabella ed export articolazione (T2-T6), `art.13-rif` su tutte le unità (T2), nessun cambio installer (T1), titoli senza "uffici" (T4).
- Tipi: `Art13Settings::organiGestioneTagIds(): int[]`, `fetchStruttureAmministrative(): array` e `toCsvArticolazioneUffici(array)` sono usati con questi nomi in T2, T3 e T6.
- Proporzione: il piano descrive interfacce e test, non il codice.

## Decisioni ancora aperte per Marco

0. Chiusa: JSON solo con organi (vedi Global Constraints).
1. Chiusa: la struttura di appartenenza c'è, con le sue competenze, nello stesso ordine della tabella degli organi.
2. **Un organo di gestione che è anche figlio di un altro organo con lo stesso tag** compare due volte: propongo di accettarlo e di documentarlo.
