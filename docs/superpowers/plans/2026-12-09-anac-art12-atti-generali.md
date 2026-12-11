# ANAC art.12 (co. 1 e 2) - Atti generali: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pubblicare lo schema ANAC art.12 per le PA (`art.12-pa`: riferimenti normativi, atti generali, codice disciplinare, documenti di programmazione, atti OIV, statuti) con export JSON + 6 CSV, accanto allo scadenzario (`art.12-pa-1bis`, cms#485) già esistente.

**Architecture:** Tre blocchi vengono da dataset bloccati (riferimenti normativi, atti generali, statuti: stesso pattern di `Art12Serializer`). Due vengono da `document` filtrati per tag `document_type` (codice disciplinare, documenti di programmazione: stesso pattern di `Art31Serializer`). Uno è l'URL della pagina OIV già presente nell'albero (nessun dato nuovo). Un unico cron job assembla il JSON; i blocchi vuoti sono omessi.

**Tech Stack:** PHP 7.4 (eZ legacy, openpa_bootstrapitalia), ocinstaller YAML (installer), test PHP "pure-logic" in `tests/`.

**Spec:** conversazione con Marco del 2026-12-09 (decisioni sotto); schema reale `https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.12-v1.0.schema.json`; guida `https://guida-servizi.anticorruzione.it/it/help/trasparenza/schemi/art.12/`. Issue GitLab: da aprire (nessun numero ancora).

## Decisioni (Marco, 2026-12-09)

| Blocco | Sorgente |
|---|---|
| `riferimentiNormativi` | Dataset bloccato: `riferimento`, `link` (link validato solo come URL http/https) |
| `attiGenerali` | Dataset bloccato: `tipoAtto` (10 valori ANAC, menu chiuso), `denominazione`, `data`, `link` incollato |
| `codiceDisciplinare` | `document` con il tag il cui remote_id è in INI (default: nuovo tag **"Codice di comportamento"**, `remote_id 2c19db3c687c55e7a5b08ae9499279d9`). Si prende il documento con `start_time` più recente. Solo tag, nessun ripiego. `dataAdozione` = `start_time` ("Data di inizio validità/efficacia", obbligatorio) |
| `documentiProgrammazione` | `document` con tag DUP, PEG, Linee programmatiche di mandato, PIAO (nuovo), Obiettivo strategico (nuovo). Data = `start_time`. `TIPO_ATTO`: DUP, PEG, Linee di mandato e PIAO → "Documento di programmazione"; Obiettivo strategico → "Obiettivo strategico". "Direttiva" non coperto (deciso: ignorato) |
| `attiOrganismiIndipendentiDiValutazione` | URL della pagina OIV esistente (art.31, C1); omesso se la pagina non c'è |
| `statuti` | Dataset bloccato: `tipoAtto` (3 valori), `numero`, `data`, `link` |
| ambito soggettivo (`art.12-as`, solo CSV, non è un blocco del JSON) | Costante come `art.13-as` per C1: una riga `AMBITO_SOGGETTIVO` con il valore `Pubbliche amministrazioni` (confermato da Marco; coerente con `Art13Serializer::AMBITO_C1`) |
| `scadenzario` | Già fatto (cms#485), non si tocca |

Tag: i tre tag nuovi (Codice di comportamento, Obiettivo strategico, PIAO) vanno nel **modulo base** (`tagtree_csv/documenti.csv`), come i tag ANAC già esistenti dell'art.31; visibili in tutti i tenant (decisione Marco). Il resto è nel modulo opzionale `trasparenza-additional-anac-schemes`; le otto opzioni di `schema_pubblicazione` stanno nella classe `pagina_trasparenza` del modulo `trasparenza`, come per gli schemi precedenti.

Fuori scope: tedesco e profilo C2 (decisione Marco). Atti OIV/codice/programmazione: nessun dataset.

## Global Constraints

- **Solo italiano, solo C1.** Nessun `ger-DE`, nessuna traduzione `.ts`/POEditor in questo giro (esplicito: "non mi interessa del tedesco, né del C2").
- Schema reale, non la pagina guida: `SchemaPubblicheAmministrazioni` è un `oneOf` (6 blocchi **oppure** `scadenzario`): due file distinti, `art.12-pa` e `art.12-pa-1bis`. Ogni array ha `minItems: 1`: un blocco vuoto **non** si emette.
- CSV: separatore `;`, date `GG/MM/AAAA`. `art.12-as`: intestazione `AMBITO_SOGGETTIVO` e una riga costante (stesso schema di `Art29Serializer::toCsvAmbitoSoggettivo`). Intestazioni: `art.12-rif` `RIFERIMENTO_NORMATIVO;LINK`; `art.12-atti-gen` e `art.12-prog` `TIPO_ATTO;DENOMINAZIONE;DATA;LINK`; `art.12-cod` `DATA_ADOZIONE;LINK`; `art.12-atti-val` `LINK`; `art.12-statuti` `TIPO_ATTO;NUMERO;DATA;LINK`.
- Enum `tipoAtto`: atti generali = Direttiva, Atto di indirizzo, Circolare, Programma, Istruzione, Decreto, Determinazione, Nota, Provvedimento, Altro; programmazione = Direttiva, Documento di programmazione, Obiettivo strategico; statuti = Statuto, Legge regionale, Atto organizzativo.
- Dataset: `lock: true`, `apiEnabled: true`, `itemName` per il pulsante "Aggiungi <itemName>" (cms#558).
- Nome file JSON: `art.12-pa-YYYYMMDD-YYYYMMDD.json`, **senza** suffisso di versione (come gli altri schemi), non `...v1.0.json` degli esempi ANAC.
- Nessun nome di cliente/dominio reale in file versionati.
- Branch `feature/anac-art12-atti-generali` da `master` (openpa) e da `main` (installer). Bump versioni installer solo su richiesta di Marco. Nessun commit/push senza richiesta.
- Tag nuovi (tre): "Codice di comportamento" con `remote_id 2c19db3c687c55e7a5b08ae9499279d9`, fratello di "Disciplinare" sotto "Documenti funzionamento interno" (parent_id 30); PIAO con `remote_id 4c92d73d5bbab8969ea94a8c8f43375a`; Obiettivo strategico con `remote_id 5568b13ae63b2e5bd4c8a2f17d447cd4`; entrambi fratelli di DUP sotto "Documenti di programmazione e rendicontazione" (parent_id 41).
- Guida al redattore: come art.29, testo in `guida_alla_compilazione` della pagina con "Accedi al template" e rimando al foglio "Leggimi". Link template per tutti i dataset: `https://docs.google.com/spreadsheets/d/1Nj7BO_2Fq3yJsQKyw8RXtvJhY28Q7ZQi5p9lalSiffQ/edit?gid=1573061966#gid=1573061966`.

## Review Focus

- Più documenti con lo stesso tag codice disciplinare: si esporta quello con `start_time` più recente, non il primo a caso.
- Documento senza file allegato né link esterno: scartato e segnalato (`ExportErrorTracker`), non esportato con `link` vuoto.
- Documento con due tag di programmazione (es. DUP + Obiettivo strategico): una sola riga, `tipoAtto` = "Obiettivo strategico" se ha quel tag, altrimenti "Documento di programmazione".
- INI vuoto, o remote_id di un tag che non esiste nell'albero del tenant: il blocco `codiceDisciplinare` è omesso, non errore (nessun ripiego).
- Tutti i blocchi vuoti: il JSON `art.12-pa` resta valido (`"attiPubblicheAmministrazioni": {}` come per 1bis), nessun CSV vuoto pubblicato.
- Enti con documenti già taggati "Disciplinare" (vecchio tag, in albero significa anche disciplinare di gara): non escono più nell'export finché non li ritaggano "Codice di comportamento"; chi vuole il vecchio comportamento punta l'INI al remote_id `f42fbbdc5916c4d7c3e58979e524bf77`. Da scrivere nel CLAUDE.md.

## Testi

I testi delle pagine (padre e rimandi nelle sottopagine) e le `description` dei campi dei tre dataset sono quelli della sezione **"Testi proposti"** della issue cms#484, una volta revisionati da Federica: sono la fonte, non vanno riscritti qui. Se cambiano nella issue, vince la issue.

## File Structure

- Create `classes/anac/Serializer/Art12AttiGeneraliSerializer.php` - mapping + CSV/JSON dei tre blocchi da dataset e assemblaggio `art.12-pa`.
- Create `classes/anac/Serializer/Art12DocumentiSerializer.php` - blocchi da `document` (codice, programmazione) e URL OIV.
- Modify `classes/SchemaPubblicazioneLookup.php` - nuovi identificativi.
- Modify `cronjobs/anac_export.php` - `publishArt12AttiGenerali()`.
- Modify `settings/openpa.ini.append.php` - chiave INI codice disciplinare.
- Modify `classes/anac/CLAUDE.md` - sezione art.12 co.1-2.
- Create `tests/test_art12_atti_generali.php`.
- Installer: `tagtree_csv/documenti.csv`, `modules/trasparenza-additional-anac-schemes/installer.yml` + `contents/` (3 dataset), pagine C1 (patch), `modules/trasparenza/classes/pagina_trasparenza.yml` (opzioni `schema_pubblicazione`), CLAUDE.md di modulo.

---

### Task 1: Blocchi da dataset (riferimenti, atti generali, statuti)

**Files:**
- Create: `classes/anac/Serializer/Art12AttiGeneraliSerializer.php`
- Test: `tests/test_art12_atti_generali.php`

**Interfaces:**
- Produces: `Art12AttiGeneraliSerializer::mapRiferimento(array $row): array` → `['riferimento'=>string,'link'=>string]`; `mapAttoGenerale(array $row): array` → `['tipoAtto','denominazione','data','link']`; `mapStatuto(array $row): array` → `['tipoAtto','numero','data','link']`; `toCsvRif(array $mapped): string`, `toCsvAttiGen(array): string`, `toCsvStatuti(array): string`; `fetchRighe(\eZContentObjectAttribute $csvResource): array` (stessa lettura paginata a 200 di `Art12Serializer::fetchRigheGrezze`, senza toccare quella classe).
- Consumes: `CsvLineBuilder::line(array): string`, `InvalidVocabolarioException`.

- [ ] **Step 1: Test che falliscono** in `tests/test_art12_atti_generali.php` (stile pure-logic di `test_anac_dataset_legacy_defaults.php`):
  - `mapRiferimento(['riferimento'=>' D.lgs. 267/2000 ','link'=>'https://www.normattiva.it/x'])` → `riferimento` `'D.lgs. 267/2000'`.
  - `mapRiferimento` con `link` `'ftp://x'` o vuoto lancia `InvalidVocabolarioException`.
  - `mapAttoGenerale` con `tipoAtto` `'circolare'` (minuscolo) → `'Circolare'`; con `'Regolamento'` lancia eccezione; `data` timestamp numerico → `'dd/mm/YYYY'`.
  - `mapStatuto` con `tipoAtto` `'legge regionale'` → `'Legge regionale'`; `numero` vuoto lancia eccezione.
  - `toCsvRif` produce prima riga esatta `RIFERIMENTO_NORMATIVO;LINK`; `toCsvStatuti` `TIPO_ATTO;NUMERO;DATA;LINK`.
- [ ] **Step 2:** `php tests/test_art12_atti_generali.php` → FAIL (classe non definita).
- [ ] **Step 3: Implementare** i metodi sopra. Normalizzazione enum case-insensitive come `Art12Serializer::normalizeDestinatario`; `normalizeData` identica a quella di `Art12Serializer` (copiata, la privata non è riusabile).
- [ ] **Step 4:** stesso comando → tutti PASS.

### Task 2: Blocchi da `document` (codice, programmazione) e URL OIV

**Files:**
- Create: `classes/anac/Serializer/Art12DocumentiSerializer.php`
- Modify: `settings/openpa.ini.append.php` (blocco `[Trasparenza]`)
- Test: `tests/test_art12_atti_generali.php`

**Interfaces:**
- Produces: `selectCodice(array $docs): ?array` (puro: `$docs` = lista di `['start_time'=>int,'url'=>string]`; ritorna il più recente per `start_time`, `null` se vuota) → `['dataAdozione'=>'dd/mm/YYYY','link'=>string]`; `mapProgrammazione(array $tagRemoteIds, array $doc): array` (puro) → `['tipoAtto','denominazione','data','link']`; `fetchCodice(): ?array`, `fetchProgrammazione(): array`, `fetchOivUrl(): ?string`; `toCsvCod`, `toCsvProg`, `toCsvAttiVal`.
- Consumes: `DocumentFileResolver::resolveUrl(\eZContentObject)`, `SolrQueryReader::fetchObjects`, pattern di `Art31Serializer::fetchDocumentsByKeys`.
- INI: `[Trasparenza] Art12CodiceDisciplinareTagRemoteId=2c19db3c687c55e7a5b08ae9499279d9` (default popolato; valore vuoto = blocco omesso).

- [ ] **Step 1: Test che falliscono:**
  - `selectCodice([])` → `null`; con due doc (`start_time` 2020 e 2024) → quello del 2024.
  - `mapProgrammazione` con tag `[DUP]` → `tipoAtto` `'Documento di programmazione'`; con tag `[DUP, ObiettivoStrategico]` → `'Obiettivo strategico'`.
  - `toCsvCod` intestazione `DATA_ADOZIONE;LINK`; `toCsvAttiVal` intestazione `LINK`.
- [ ] **Step 2:** run → FAIL.
- [ ] **Step 3: Implementare.** `fetchCodice`: legge l'INI; se valorizzato cerca i documenti con quel tag in tutto il sito (come Art31), ordinati per `start_time` decrescente, e `selectCodice` tiene il primo; se l'INI è vuoto o il tag non dà risultati ritorna `null` (nessun ripiego). `fetchOivUrl`: URL assoluto del nodo con remote_id della pagina OIV C1 (`d20a1b517d9c0cba06af6b6b345f6c0e`), `null` se non esiste. Link documento = `DocumentFileResolver::resolveUrl`, ripiego sul link esterno; nessuno dei due → scartato e segnalato.
- [ ] **Step 4:** run → PASS.

### Task 3: Assemblaggio JSON `art.12-pa` e validazione

**Files:**
- Modify: `classes/anac/Serializer/Art12AttiGeneraliSerializer.php`
- Test: `tests/test_art12_atti_generali.php`

**Interfaces:**
- Produces: `Art12AttiGeneraliSerializer::toJsonPa($dataPrimaPubblicazione, $dataUltimaModifica, array $blocchi): string`; `$blocchi` = chiavi opzionali `riferimentiNormativi`, `attiGenerali`, `codiceDisciplinare`, `documentiProgrammazione`, `attiOrganismiIndipendentiDiValutazione`, `statuti`. Costante `SCHEMA_IDENTIFIER_JSON = 'art.12-pa'`.
- Consumes: `IntestazioneProvider::getAmministrazione()`, `JsonSchemaValidator`.

- [ ] **Step 1: Test:** blocchi vuoti/assenti non compaiono nel JSON; nessun blocco → `"attiPubblicheAmministrazioni": {}` (oggetto, non `[]`); con tutti i blocchi il JSON valida contro `schema/art.12-v1.0.schema.json` (scaricato in `classes/anac/schema/` come gli altri, uno `$ref` per volta: usare il file reale).
- [ ] **Step 2:** run → FAIL.
- [ ] **Step 3: Implementare**, stesso `json_encode` flags di `toJsonPa1Bis`.
- [ ] **Step 4:** run → PASS.

### Task 4: Cablaggio export (cron, identificativi, INI, doc)

**Files:**
- Modify: `classes/SchemaPublicazioneLookup.php`, `cronjobs/anac_export.php`, `settings/openpa.ini.append.php`, `classes/anac/CLAUDE.md`

**Interfaces:**
- Produces: identificativi `art.12-rif`=45, `art.12-atti-gen`=46, `art.12-cod`=47, `art.12-prog`=48, `art.12-atti-val`=49, `art.12-statuti`=50, `art.12-pa`=51, `art.12-as`=52 (**prima di assegnare, controllare i branch attivi** per collisioni, come successo per art.29); `publishArt12AttiGenerali(eZCLI $cli, array $schemaBindings)` in `anac_export.php`, chiamata subito dopo `publishArt12()`.

- [ ] **Step 1:** estendere `test_anac_dataset_visibility.php` o aggiungere un test di `SchemaPubblicazioneLookup` (id unici, nessuno riusato).
- [ ] **Step 2:** implementare cron. **Se nessuna pagina ha un `schema_pubblicazione` art.12-* (modulo additional non attivo), `publishArt12AttiGenerali` esce subito senza pubblicare nulla** (i tenant senza il modulo non cambiano). Altrimenti per ogni CSV non vuoto `publishWithDates`; JSON sempre; `art.12-as` (CSV costante, metodo `toCsvAmbitoSoggettivo()` in `Art12AttiGeneraliSerializer`, con test sull'intestazione e sulla riga); errori via `ExportErrorTracker`; dataset nascosti saltati (`isDatasetHiddenSoSkip`, `art.12`).
- [ ] **Step 3:** sezione "art.12 co. 1 e 2" in `classes/anac/CLAUDE.md`: sorgenti dei sei blocchi, INI (default tag "Codice di comportamento", alternativa il vecchio "Disciplinare"), `oneOf` 1bis/pa.
- [ ] **Step 4:** `php cronjobs/anac_export.php` in locale (ambiente container) → nessun errore, file pubblicati.

### Task 5: Tag nuovi nell'albero (installer)

**Files:**
- Modify (installer): `tagtree_csv/documenti.csv`

- [ ] **Step 1:** capire come `path_string` e `id` si legano nel CSV (le righe esistenti hanno `id` ≠ ultimo elemento del path) e come l'import tratta tag nuovi su un albero già installato (aggiunge o ignora?). Leggere il codice di `tagtree_csv` in vendor, **non** scrivere script ad hoc.
- [ ] **Step 2:** aggiungere tre righe, solo `keyword_it`. Parent 30 ("Documenti funzionamento interno", fratello di "Disciplinare"): "Codice di comportamento" (`remote_id 2c19db3c687c55e7a5b08ae9499279d9`, id 256). Parent 41: "Obiettivo strategico" (`remote_id 5568b13ae63b2e5bd4c8a2f17d447cd4`) e "Piano integrato di attività e organizzazione (PIAO)" (`remote_id 4c92d73d5bbab8969ea94a8c8f43375a`). Id nuovi 254 e 255 per questi due (max attuale 253). Tedesco e inglese vuoti.
- [ ] **Step 3:** applicare in locale, verificare via DB (SELECT) che i tre tag esistano sotto il parent corretto e che gli esistenti non cambino.

### Task 6: Dataset, pagine e guida al redattore (installer)

**Files:**
- Create (installer): `modules/trasparenza-additional-anac-schemes/contents/{Riferimenti-normativi,Atti-generali,Statuti}-Dataset.yml`
- Modify: `modules/trasparenza-additional-anac-schemes/installer.yml`, `modules/trasparenza/classes/pagina_trasparenza.yml`, CLAUDE.md del modulo

**Interfaces:**
- Consumes: identificativi del Task 4 (opzioni `schema_pubblicazione`). Pagina padre C1 **"Atti generali"** (`c3dfcd9435bd41fb254e5d6c0993de78`, oggi senza testi né blocchi) e le sue 5 sottopagine, remote_id: `2d50574a2347cd161456505aab978fe3` (Riferimenti normativi), `fef099acb76c58c50c820c95882601f2` (Atti amministrativi generali), `d774ce1cf50f57929cb1756ae2f5fa49` (Codice disciplinare), `0fda52626f36e65ee7632dd90fa72c86` (Documenti di programmazione), `4a8a56a94e7454a8313f2292c64313cc` (Statuti e leggi regionali).

**Principio (Marco):** le cinque sottopagine sono accorpate nella pagina **Atti generali**, che mostra tutto: i tre dataset come blocchi `Singolo` (come "Bilanci" per i bilanci, art.29) e le liste di documenti con tag. Le sottopagine restano, con un trafiletto di rimando per pubblico e redattore.

- [ ] **Step 1:** i tre dataset con step `content` `lock: true`, `apiEnabled: true`, `itemName` Riferimento / Atto / Statuto, solo `ita-IT`, colonne come da Task 1 (tipoAtto a menu chiuso con i valori ANAC), **ogni campo con una `description` che guida il redattore** (stile "Inserisci …" come in `Scadenzario-Obblighi-Amministrativi-Dataset.yml`); nessun suggerimento sulle leggi provinciali (la scelta del tipo atto è del redattore) **sotto la pagina "Atti generali"** (non sotto le sottopagine), con `condition: $has_atti_generali_c1_page` (variabile nuova, stesso idioma di `$has_bilanci_c1_page`).
- [ ] **Step 1b: Righe precompilate nei Riferimenti normativi.** Il dataset parte con due righe valide per tutti i Comuni: "Decreto legislativo 18 agosto 2000, n. 267 - Testo Unico delle leggi sull'ordinamento degli enti locali" (`https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2000-08-18;267`) e "Decreto legislativo 30 marzo 2001, n. 165 - Norme generali sull'ordinamento del lavoro alle dipendenze delle amministrazioni pubbliche" (`https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2001-03-30;165`). Nuovo `php_callable` in `BootstrapItaliaInstallerUtils` (stesso pattern di `fixAnacDatasetLegacyDefaults`, openpa), signature `seedDatasetRows(AbstractStepInstaller $step): void` con `remote_id` del dataset e `rows` nello step; inserisce con `OpendataDatasetStorageInterface::createDataset()` (storage a catena DB + Solr, `OpendataDatasetProvider`). **Idempotente per link:** una riga si aggiunge solo se nel dataset non ce n'è già una con lo stesso `link`, quindi rilanciare il modulo non crea duplicati. Test pure-logic della sola selezione "righe mancanti" (`missingRows(array $existing, array $seed): array`): dataset vuoto → 2 righe; una già presente (stesso link, anche con spazi/maiuscole diverse) → 1; entrambe presenti → 0. Verifica locale: due righe visibili in pagina e nel CSV `art.12-rif`, secondo `apply` senza nuove righe.
- [ ] **Step 2: Pagina padre "Atti generali"** (`patch_content`, `ignore_error: true`, solo italiano, `condition: $has_atti_generali_c1_page`):
  - `schema_pubblicazione`: tutti e otto gli identificativi (art.12-rif, art.12-atti-gen, art.12-cod, art.12-prog, art.12-atti-val, art.12-statuti, art.12-pa, art.12-as), come "Bilanci" per i tre art.29. Le sottopagine **non** hanno `schema_pubblicazione`.
  - `fields_blocks`: tre blocchi `Singolo` (`zone_layout: desItaGlobal`, `zone_id: atti-generali.c1.zone`), uno per dataset, con `intro_text` "Riferimenti normativi su organizzazione e attività", "Atti amministrativi generali", "Statuti e leggi regionali".
  - `fields`: un solo filtro che unisce i documenti con tag: `parent:2|filters:document_type in ['Codice di comportamento','Documento unico di programmazione','Piano Esecutivo di Gestione','Linee programmatiche di mandato','Obiettivo strategico','Piano integrato di attività e organizzazione (PIAO)']|document|name,file,document_type` (la colonna tipo li distingue). **Da verificare in locale:** che `fields` e `fields_blocks` coesistano sulla stessa pagina; se no, si ripiega su un blocco/elenco alternativo e si torna da Marco.
  - Testi, **composti da quelli delle cinque sottopagine** (non inventati): `contenuto_obbligo` = elenco puntato dei cinque contenuti (riferimenti normativi con link Normattiva; atti amministrativi generali: direttive, circolari, programmi, istruzioni e atti che dispongono in generale sull'organizzazione; codice disciplinare e codice di condotta; documenti di programmazione strategico-gestionale; statuti e regolamenti); `riferimenti_normativi` = testo identico delle sottopagine ("Ai sensi della l.r. n. 10/2014 e ss.mm., art.12, co.1 e co.2, d.lgs. n. 33/2013 e ss.mm."); `messaggio_di_consiglio` = quello di "Atti amministrativi generali" (esempi: direttive/circolari di carattere generale, manuale di gestione del protocollo informatico, dei flussi documentali e degli archivi); `decorrenza_di_pubblicazione` Tempestiva, `aggiornamento` Tempestivo, `termine_pubblicazione` Non specificato (uguali nelle sottopagine).
  - `guida_alla_compilazione` (redattore), come art.29: per ciascun blocco dice dove si compila (dataset → pulsanti "Aggiungi Riferimento", "Aggiungi Atto", "Aggiungi Statuto"; codice e programmazione → creare un documento con il tag indicato e la **data di inizio validità/efficacia**, obbligatoria per l'export; **chi ha già documenti col vecchio tag "Disciplinare" per il codice di condotta li deve ritaggare "Codice di comportamento"**, altrimenti non escono nell'export) e chiude con "Accedi al template" (`https://docs.google.com/spreadsheets/d/1Nj7BO_2Fq3yJsQKyw8RXtvJhY28Q7ZQi5p9lalSiffQ/edit?gid=1573061966#gid=1573061966`) e il rimando al foglio "Leggimi". Le schede per Atti generali e Statuti saranno aggiunte da Marco nel foglio: nel testo non si descrivono schede che oggi non ci sono.
- [ ] **Step 2b: Trafiletto di rimando sulle 5 sottopagine** (stesso pattern di "Bilancio preventivo/consuntivo"): `patch_content` con `condition: $has_atti_generali_c1_page`, `ignore_error: true`, solo italiano, riscrive l'intero campo (testo originale + nuovo paragrafo) quindi idempotente.
  - `contenuto_obbligo` (pubblico): testo originale + paragrafo del tipo "I contenuti di questa sezione sono consultabili nella pagina Atti generali." con link.
  - `guida_alla_compilazione` (redattore): testo originale + paragrafo che dice che i dati **non si inseriscono più qui** ma nel blocco corrispondente (o con il tag indicato) nella pagina Atti generali, con link. Per Riferimenti, Atti amministrativi generali e Statuti: "dataset X"; per Codice disciplinare e Documenti di programmazione: i tag.
  - Link: percorso fisso della pagina Atti generali, da verificare sul tenant locale (il pattern di Bilanci usa `/Amministrazione-Trasparente/Bilanci`; Atti generali sta sotto Disposizioni generali).
  - **Codice disciplinare: `fields` svuotato** (stesso `patch_content`, `fields: ''`), perché la lista dei documenti vive ora in "Atti generali" e quella qui sarebbe un duplicato sul tag vecchio. Vale solo con la pagina padre presente (stessa `condition`): senza, la sottopagina conserva la sua lista.
  - Il `fields` già presente su Riferimenti normativi e Statuti (lista Statuto/Regolamento) resta com'è: non si tocca in questo giro.
- [ ] **Step 3:** aggiungere in `pagina_trasparenza.yml` le otto opzioni `ezselection` ai valori 45-52 (data_text5), stesso id del Task 4.
- [ ] **Step 4:** validare i YAML col parser Symfony; applicare il modulo in locale con `--ignore-conflicts --ignore-requires`.

### Task 7: Verifica locale e checklist

- [ ] Redattore (non admin) aggiunge righe ai tre dataset con "Aggiungi Riferimento/Atto/Statuto"; non può modificarne la struttura (lock).
- [ ] Creare documenti con tag Codice di comportamento (due, con date diverse: esce il più recente), DUP, Obiettivo strategico, PIAO: compaiono in `art.12-cod` e `art.12-prog`.
- [ ] Il JSON `art.12-pa` valida contro lo schema reale e i 6 CSV hanno le intestazioni attese; blocchi vuoti omessi.
- [ ] INI vuoto per il codice disciplinare: il primo documento elencato in pagina è quello esportato.
- [ ] Pagina "Atti generali": mostra i tre dataset (con le due righe precompilate nei Riferimenti normativi) e l'elenco dei documenti con tag; testi pubblici e guida al redattore con il link al template.
- [ ] Le 5 sottopagine mostrano il trafiletto di rimando (pubblico e redattore) e il link porta ad "Atti generali"; rilanciare il modulo non duplica il paragrafo. Su un tenant senza la pagina padre le sottopagine restano invariate.
- [ ] Codice disciplinare: con INI vuoto il blocco `codiceDisciplinare` non compare nel JSON.
- [ ] Ripetere su QA dopo deploy (richiede conferma esplicita di Marco per ogni azione remota).

## Punti aperti

1. **Dipendenza da #558 (lock):** `Editor Dataset` e `lock: true` sono oggi in `dev`, non in `master`/`main`. Il branch si mergia dopo, oppure il `lock` si verifica al momento del merge (Marco: "ne terremo conto").
2. **`fields` + `fields_blocks` sulla stessa pagina:** da verificare in locale (Step 2 del Task 6).
3. **Template Google:** le schede per Atti generali e Statuti non ci sono ancora; le aggiungerà Marco. Nessuna azione nostra.
