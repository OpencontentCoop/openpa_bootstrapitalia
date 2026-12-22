# Controllo delle date negli export ANAC: analisi e piano di uniformazione

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** avere poche regole uguali per tutti gli schemi ANAC su date e anni (formato, esistenza, anno minimo, cosa succede a una riga sbagliata), con eccezioni solo dove lo schema ANAC lo richiede davvero.

**Architecture:** una classe pura `Anac\DateRules` (nessun kernel eZ) diventa l'unico punto che legge, valida e formatta date e anni. I serializer la chiamano al posto delle loro funzioni `normalizeData`/`normalizeAnno`. Le righe da escludere passano da un solo raccoglitore, che produce il messaggio per il banner dei redattori. Le specificità (campo obbligatorio o no, ordinamento, vincoli tra due date) restano nel serializer, come parametri.

**Tech Stack:** PHP 7.4 (niente sintassi PHP 8), test CLI in `tests/` (logica pura, senza kernel dove possibile), `classes/anac/schema/commons-v1.0.schema.json` come fonte delle regole ANAC.

**Spec:** non c'è una spec separata. La fonte sono gli schemi ANAC in `classes/anac/schema/` e la sezione "Analisi: come stanno le cose oggi" qui sotto.

## Global Constraints

- Formato di uscita: `Data` = `GG/MM/AAAA` con due cifre (commons `#/definitions/Data`, pattern `^(0[1-9]|[12][0-9]|3[01])\/(0[1-9]|1[0-2])\/([2-9]\d{3})$`); `Anno` = intero da 2000 a 9999 (commons `#/definitions/Anno`).
- PHP 7.4: niente sintassi PHP 8, proprietà dichiarate (regole PHPStan del progetto).
- Riga con data o anno sbagliato: **sempre esclusa dal file e segnalata nel banner**, in ogni schema (decisione di Marco, 2026-12-16). Prima del rilascio si misura su QA quante righe sono coinvolte (Task 5).
- Nessun nome di comune o dominio reale in file versionati, test, commit.
- Testi per i redattori in italiano semplice (skill `linguaggio-pa`).
- Niente `dev` come fonte e niente merge di `dev` in questo branch.

## Review Focus

- Data `29/02/2100` (anno non bisestile) e `29/02/2024`: la prima non esiste, la seconda sì.
- Data in formato `g/m/aaaa` (`1/7/2024`): oggi alcuni schemi la accettano, altri la scartano. Atteso: accettata ovunque. Data ISO (`2024-07-01 10:00`): oggi accettata da art.32 e art.42, atteso: esclusa ovunque.
- Valore di sole cifre come `20250610` o `45000`: non deve mai diventare una data del 1970.
- Anno `1999`, `0`, `-3`, `20255`, `2025.0`, `" 2025 "`: atteso lo stesso esito per tutti gli schemi.
- Una riga sbagliata tra molte buone: atteso che le altre si pubblichino e che il redattore sappia quale riga è stata scartata e perché.

---

## Analisi: come stanno le cose oggi

### Cosa dice ANAC (commons)

- `Data`: stringa `GG/MM/AAAA`, anno da 2000 (il pattern accetta `[2-9]\d{3}`). Il pattern **non** controlla che il giorno esista (`31/02/2025` passa il pattern).
- `Anno`: intero, minimo 2000, massimo 9999.
- `DataOra`: `GG/MM/AAAA HH:MM`, stesso vincolo sull'anno.
- **Verificato sugli schemi JSON ufficiali scaricati il 2026-12-16** (`guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/`): ogni campo data o anno di ogni schema pubblicato come JSON usa `Data` o `Anno` di commons, quindi **anno minimo 2000 ovunque**: art.4-bis, 12, 20, 23, 26-27, 31, 32, 39, 42. Art.36 ha una data propria (`adesionePagoPA`, formato `gg.mm.aaaa`) con lo stesso limite (`[2-9]\d{3}`). Art.13 e art.35 non hanno campi data o anno. **Art.29 non ha un JSON schema pubblicato** (la pagina dell'URL risponde con HTML): per l'anno minimo dell'art.29 non c'è conferma diretta, va letta la guida CSV.

### Da dove arrivano le date

1. **Campi dei dataset** (`csv_resource`): il tipo `date` salva una **stringa** nel formato del campo (`DD/MM/YYYY`). Dal `occustomfind` 2.10.1 l'import e l'API rifiutano le date inesistenti (`OpendataDatasetDateValidator`). Il campo `anno` invece è di tipo diverso da dataset a dataset: `integer` (premi, costi, servizi), `string` (atti di concessione), nessun controllo di intervallo.
2. **Attributi dei contenuti** (`ezdate`/`ezdatetime`, `publication_start_time`, `start_time`, `act_date`): timestamp, sempre esistenti. Si convertono con `date('d/m/Y')`.
3. **Date di sistema** (`dataPrimaPubblicazione`, `dataUltimaModifica`, tracking in `ezsite_data`): le genera `ExportPublisher`, formato `d/m/Y`, sempre valide.

### Cosa fa ogni schema con le date del dataset

| Schema | Funzione | Timestamp numerico | `g/m/aaaa` | ISO | `checkdate` | Anno minimo 2000 | Riga sbagliata | JSON validato contro lo schema |
|---|---|---|---|---|---|---|---|---|
| art.32 (anno, data sentenza) | `normalizeAnno`, `normalizeData` | no | sì | sì | sì | sì | anno mancante o <2000: riga esclusa; data impossibile: **fallisce tutto lo schema** | sì |
| art.42 (6 date) | `normalizeData` | no | sì | sì | sì | sì | data <2000 o campo obbligatorio vuoto: riga esclusa; data impossibile: **fallisce tutto lo schema** | sì |
| art.39 (atti, varianti) | `normalizeData`, `isDataValida` | sì | **no** (solo 2 cifre) | no | sì | sì | riga esclusa, con messaggio | sì |
| art.12 atti generali | `data()` | sì | sì | no | sì | **no** | **fallisce tutto lo schema** | no |
| art.12 scadenzario | `normalizeData` | sì | non controllato | non controllato | **no** | **no** | passa tutto così com'è | no |
| art.31 (Corte dei conti) | `normalizeData` | sì | non controllato | non controllato | **no** | **no** | passa tutto così com'è | no |
| art.26-27 (anno) | `normalizeAnno` | n/a | n/a | n/a | n/a | sì (esclude <2000) | riga esclusa | no |
| art.20, art.29, art.4-bis (anno) | cast `(int)` | n/a | n/a | n/a | n/a | **no** | `abc` diventa 0 e si pubblica | no |
| art.23, 13, 36, 35 | date da attributi di contenuto | n/a | n/a | n/a | n/a | n/a | n/a (timestamp) | art.23 e art.35 sì |

Costanti `ANNO_MINIMO = 2000` duplicate in 4 classi (art.26-27, 32, 39, 42). Meccanismo `righeEscluse` + messaggio per il banner scritto 4 volte (art.26-27, 32, 39, 42), con testi diversi.

### Problemi che ne derivano

1. **Lo stesso dato ha esiti diversi.** `1/7/2024` si pubblica in art.32 e art.42, si scarta in art.39. Una data del 1999 si pubblica in art.12 e art.31 (e ANAC la rifiuta a valle), si scarta in art.26-27, 32, 39, 42.
2. **Due schemi non controllano niente** (art.12 scadenzario, art.31): una data inesistente arriva fino al file.
3. **Tre schemi trasformano un anno sbagliato in 0** (art.20, art.29, art.4-bis).
4. **Gravità incoerente.** Una data impossibile in art.32 o art.42 blocca l'intero file per tutti i dati, una riga con anno 1999 no. Per il redattore non è prevedibile.
5. **Ramo "timestamp numerico" probabilmente morto** per i dataset (il campo salva una stringa), ma ancora presente in art.12, 31, 39: va verificato prima di toglierlo. Per gli attributi di contenuto invece serve.
6. **Solo 5 serializer su 15 validano il JSON** contro lo schema ANAC: gli altri scoprono l'errore solo quando ANAC lo rifiuta.

### Cosa è generalizzabile e cosa no

**Uguale per tutti:** formato di uscita, formati di ingresso ammessi, esistenza (`checkdate`), intervallo dell'anno (2000-9999), trattamento del valore sbagliato, messaggio al redattore.

**Specifico per schema, come parametro:**
- campo obbligatorio o opzionale (art.42: `proroga_termine` opzionale, `data_adozione` obbligatoria);
- ordinamento (art.12 crescente per efficacia, art.39 e art.42 decrescente per adozione);
- vincoli tra più campi (art.42: termine finale non prima del termine iniziale, se lo schema ANAC lo richiede: da verificare sul testo dello schema);
- art.39: data a cui ancorare il tracking, solo se serve.

---

## Decisioni di prodotto (con proposta)

1. **Riga con data o anno sbagliato: si esclude la riga o si blocca lo schema?**
   **Deciso (Marco, 2026-12-16): si esclude la riga e si avvisa il redattore** (banner), in tutti gli schemi. Una riga sbagliata non deve togliere dal file anche i dati corretti degli altri.
2. **Formati accettati in ingresso.**
   **Deciso (Marco, 2026-12-16): `g/m/aaaa` e `gg/mm/aaaa`** (giorno e mese a una o due cifre). Niente date ISO (`aaaa-mm-gg`) e niente timestamp o numeri di sole cifre per i campi dei dataset. Art.32 e art.42 oggi accettano anche l'ISO: quel ramo si toglie (i campi `date` dei dataset salvano già `gg/mm/aaaa`, quindi non cambia nulla per i dati reali; da verificare con l'audit del Task 5).
3. **Anno minimo.** Proposta: 2000 ovunque (è il minimo di commons). Una norma o una sentenza anteriore al 2000 non entra nell'export ANAC ma resta sul sito.
4. **Controllo a monte, nel dataset.** **Deciso (Marco, 2026-12-16): non si tocca.** `occustomfind` e i tipi di campo dei dataset restano come sono; il lavoro riguarda solo gli export.
5. **Rollout.** **Deciso (Marco, 2026-12-16): si escludono subito le righe sbagliate anche negli schemi che oggi non controllano** (art.12 scadenzario, art.31, art.20, art.29, art.4-bis), con avviso al redattore. Niente fase di solo avviso e niente parametro `DateRulesMode`. Motivo: ANAC rifiuta comunque anni prima del 2000, quindi le righe escluse sono righe che rendevano il file non valido.

## Rischio di rollout

Art.12 scadenzario, art.31, art.20, art.29, art.4-bis oggi pubblicano qualunque valore. Se un ente ha righe con anno 1999 o date impossibili, dopo il cambio quelle righe **spariscono dal file ANAC** (era già un file che ANAC avrebbe rifiutato) e il redattore vede l'avviso. Resta il rischio che un ente non legga il banner: lo si misura con lo script del Task 5 prima del rilascio, solo per avere i numeri (non blocca il rilascio).

---

## File Structure

- Create `classes/anac/DateRules.php`: lettura, validazione e formato di date e anni (logica pura).
- Create `classes/anac/InvalidDateException.php`: eccezione con campo, valore e motivo (estende `Exception`).
- Create `classes/anac/ExcludedRows.php`: raccoglitore delle righe escluse e messaggio unico per il banner.
- Modify i serializer elencati nei task 3-5.
- Modify `classes/anac/CLAUDE.md`: sezione "Regole per date e anni", al posto dei paragrafi sparsi.
- Create `tests/test_anac_date_rules.php`, `tests/test_anac_excluded_rows.php`, `tests/test_anac_date_uniformity.php`.

---

### Task 1: `DateRules` (regole uniche, logica pura)

**Files:**
- Create: `classes/anac/DateRules.php`, `classes/anac/InvalidDateException.php`
- Test: `tests/test_anac_date_rules.php`

**Interfaces:**
- Produces:
  - `DateRules::ANNO_MINIMO = 2000`, `DateRules::ANNO_MASSIMO = 9999`
  - `DateRules::parseData($raw): string` → `GG/MM/AAAA` (ingresso: `g/m/aaaa` o `gg/mm/aaaa`); lancia `InvalidDateException` se vuota, non leggibile, inesistente o con anno < `ANNO_MINIMO`
  - `DateRules::tryParseData($raw): ?string` → come sopra, `null` se non valida (non lancia)
  - `DateRules::parseAnno($raw): int` → lancia `InvalidDateException` se non è un intero di 4 cifre tra 2000 e 9999 (accetta spazi attorno e `2025.0`? no: solo cifre)
  - `DateRules::fromTimestamp(int $ts): string` → `GG/MM/AAAA` (per attributi di contenuto)
  - `DateRules::sortKey(string $data): int` → `aaaammgg`, per ordinare
  - `InvalidDateException::getReason(): string` (`vuota`, `formato`, `inesistente`, `anno_minimo`) e `getValue(): string`

- [ ] **Step 1: Write the failing test** `tests/test_anac_date_rules.php`: casi della sezione Review Focus. Valori esatti: `parseData('1/7/2024') === '01/07/2024'`; `tryParseData('2024-07-01 10:00') === null` (motivo `formato`); `tryParseData('29/02/2100') === null`; `tryParseData('29/02/2024') === '29/02/2024'`; `tryParseData('20250610') === null`; `tryParseData('31/12/1999') === null` con motivo `anno_minimo`; `parseAnno('1999')`, `parseAnno('abc')`, `parseAnno('20255')`, `parseAnno('')` lanciano; `parseAnno(' 2025 ') === 2025`; `fromTimestamp(1719828000) === '01/07/2024'`.
- [ ] **Step 2: Run** `docker exec sito-comunale-dev-app-1 sh -c 'cd /var/www/html/extension/openpa_bootstrapitalia && php tests/test_anac_date_rules.php'`. Expected: FAIL (classe non definita).
- [ ] **Step 3: Implement** le due classi come da Interfaces. Una sola espressione regolare per `g/m/aaaa` e `gg/mm/aaaa`, poi `checkdate`.
- [ ] **Step 4: Run** lo stesso comando. Expected: tutti i controlli ok, 0 falliti.
- [ ] **Step 5: Commit** (solo su richiesta di Marco).

### Task 2: `ExcludedRows` (un solo meccanismo per le righe escluse)

**Files:**
- Create: `classes/anac/ExcludedRows.php`
- Test: `tests/test_anac_excluded_rows.php`

**Interfaces:**
- Consumes: `InvalidDateException` (Task 1)
- Produces:
  - `ExcludedRows::add(string $dataset, string $rigaLabel, string $motivo): void` (nessun duplicato tra CSV e JSON)
  - `ExcludedRows::count(): int`, `ExcludedRows::isEmpty(): bool`
  - `ExcludedRows::message(): ?string` → testo unico per il banner (singolare/plurale, elenco delle righe, motivo), `null` se vuoto

- [ ] **Step 1: Write the failing test**: due `add()` con la stessa chiave contano una riga; `message()` con 1 riga usa il singolare, con 3 il plurale; `message()` su vuoto è `null`; il messaggio contiene etichetta e motivo di ogni riga.
- [ ] **Step 2: Run** il test. Expected: FAIL.
- [ ] **Step 3: Implement** `ExcludedRows`. Il testo si ispira a quello attuale di `Art32Serializer::messaggioRigheEscluse()`, in italiano semplice.
- [ ] **Step 4: Run** il test. Expected: ok.
- [ ] **Step 5: Commit.**

### Task 3: migrare i serializer che controllano già (art.32, 42, 39, 26-27, 12 atti generali)

**Files:**
- Modify: `classes/anac/Serializer/Art32Serializer.php`, `Art42Serializer.php`, `Art39Serializer.php`, `Art2627Serializer.php`, `Art12AttiGeneraliSerializer.php`
- Test: i test esistenti `tests/test_art32_serializer.php`, `test_art42_serializer.php`, `test_art39_serializer.php`, `test_art12_atti_generali.php` + nuovo `tests/test_anac_date_uniformity.php`

**Interfaces:**
- Consumes: `DateRules::parseData`, `parseAnno`, `sortKey`; `ExcludedRows`

- [ ] **Step 1: Write the failing test** `tests/test_anac_date_uniformity.php`: per ciascuno dei 5 serializer, la stessa tabella di valori (`1/7/2024` ok, `29/02/2100` esclusa, `31/12/1999` esclusa, `20250610` esclusa) produce lo stesso esito (riga pubblicata o esclusa) e il banner contiene il motivo.
- [ ] **Step 2: Run.** Expected: FAIL su art.32/42 (data impossibile oggi blocca lo schema), su art.39 (`1/7/2024` oggi scartata), su art.12 atti generali (anno 1999 oggi passa).
- [ ] **Step 3: Implement** in ciascun serializer: togliere `ANNO_MINIMO`, `normalizeData`, `isDataValida`, `chiaveData`, `righeEscluse` privati; usare `DateRules` e `ExcludedRows`. Il comportamento specifico (campi obbligatori, ordinamento) resta dov'è. `Art2627Serializer`: solo `normalizeAnno`.
- [ ] **Step 4: Run** i test elencati. Expected: tutti ok. I messaggi di errore dei test esistenti cambiano nel testo: aggiornare le asserzioni solo su quelle stringhe, non sulla logica.
- [ ] **Step 5: Commit.**

### Task 4: schemi che oggi non controllano (art.12 scadenzario, art.31, art.20, art.29, art.4-bis)

**Files:**
- Modify: `classes/anac/Serializer/Art12Serializer.php`, `Art31Serializer.php`, `Art20Serializer.php`, `Art29Serializer.php`, `Art4BisSerializer.php`
- Test: estendere `tests/test_anac_date_uniformity.php`

**Interfaces:**
- Consumes: `DateRules::parseData`, `parseAnno`; `ExcludedRows`

- [ ] **Step 1: Write the failing test**: per ciascuno dei 5 serializer, una riga con anno 1999, o con data `31/02/2025`, o con anno `abc` è esclusa dal CSV e dal JSON, le altre righe escono, e `ExcludedRows::message()` indica la riga. `(int)'abc'` non deve più produrre una riga con anno 0.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** la chiamata a `DateRules` e `ExcludedRows` nei 5 serializer. Se tutte le righe vengono escluse, il comportamento è quello già previsto per lo schema vuoto (nessun file pubblicato, avviso al redattore).
- [ ] **Step 4: Run** i test dei 5 schemi (`test_art12_*`, `test_art20_*`, `test_art4bis_*`, `test_art29_*` se esistono, art.31). Expected: nessuna regressione.
- [ ] **Step 5: Commit.**

### Task 5: misura su QA prima del rilascio (solo per avere i numeri)

**Files:**
- Create: `tests/anac_date_audit.php` (script di sola lettura: conta le righe che `DateRules` scarterebbe, per schema e per dataset, nessun dato dell'ente nell'output salvo conteggi)

- [ ] **Step 1: Implement** lo script: per ogni dataset ANAC, carica le righe, applica `DateRules`, stampa solo conteggi e id delle righe.
- [ ] **Step 2: Run** in locale e su QA (accesso in sola lettura). Annotare i conteggi nella issue.
- [ ] **Step 3:** riportare i numeri a Marco prima del merge. Non blocca il rilascio, serve a sapere cosa aspettarsi.

### Task 6: validare il JSON contro lo schema ANAC anche negli altri serializer

**Files:**
- Modify: `Art12Serializer.php`, `Art12AttiGeneraliSerializer.php`, `Art12DocumentiSerializer.php`, `Art13Serializer.php`, `Art20Serializer.php`, `Art31Serializer.php`, `Art36Serializer.php`, `Art4BisSerializer.php` (chiamata a `JsonSchemaValidator::validate`, dove lo schema esiste in `classes/anac/schema/`)

Da fare solo per gli schemi che hanno già il file JSON schema; per gli altri, aggiungere lo schema ufficiale è un lavoro a parte (vedi la regola "verifica schema ANAC reale").

- [ ] **Step 1: Write the failing test** per `art.12`: un JSON con data `31/12/1999` oggi non fallisce, deve fallire.
- [ ] **Step 2-4:** implementare, eseguire i test, controllare che i test esistenti restino ok.
- [ ] **Step 5: Commit.**

### Task 7: documentazione e pulizia

**Files:**
- Modify: `classes/anac/CLAUDE.md` (una sola sezione "Regole per date e anni", con la tabella finale; eliminare i paragrafi duplicati sulle date dei singoli schemi, lasciando solo le eccezioni)
- Modify: eventuali `CLAUDE.md` di installer che citano il vecchio comportamento (da verificare)

- [ ] **Step 1:** riscrivere la sezione. **Step 2:** `grep -rn "ANNO_MINIMO\|checkdate" classes/anac` deve restituire solo `DateRules.php`. **Step 3: Commit.**

---

## Fuori da questo piano

- Date visualizzate nelle tabelle di pagina (`PageVariantiProvider`, `PageProvvedimentiProvider`, ecc.): è solo formato di visualizzazione; si può far passare da `DateRules::fromTimestamp` in un secondo momento.
- Controlli a monte nei dataset e nel tipo di campo `anno`: decisione presa di non toccarli (`occustomfind` resta com'è).
- Date di sistema di `ExportPublisher` (tracking e pubblicazione al massimo una volta al giorno): non cambiano. Se il tema "controllo date" che avevamo rimandato era un problema preciso su queste, va aggiunto qui.
