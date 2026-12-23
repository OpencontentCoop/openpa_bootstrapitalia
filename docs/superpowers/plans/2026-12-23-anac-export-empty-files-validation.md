# Export ANAC: niente CSV vuoti, JSON sempre validati, URL schema in ini

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Comportamento uniforme di tutti gli export ANAC: nessun CSV senza righe, ogni JSON validato prima di essere scritto, URL degli schemi in `openpa.ini`.

**Architecture:** Le due regole (CSV vuoto, validazione JSON) stanno in un solo punto, `ExportPublisher`, così valgono anche per gli schemi futuri. Una nuova classe `AnacSchema` risolve identificativo → URL (ini) → file locale.

**Tech Stack:** PHP 7.4, eZ Publish Legacy, `justinrainbow/json-schema` ^5.2.

**Spec:** sezione "Decisioni" qui sotto (decise il 2026-12-23).

## Decisioni

1. Il cron non scrive mai un CSV con la sola intestazione. `-latest` e la pagina continuano a mostrare l'ultimo file con dati.
2. JSON: si scrive ogni volta che supera la validazione dello schema, anche senza dati.
3. Si eliminano `HideExportIfEmpty` e `isAnacSchemaSourceEmpty()`. Non si crea nessun ini per nascondere lo storico.
4. Dataset nascosto: si toglie il file corrente, restano le versioni precedenti. Vale per tutti i dataset, atti di concessione compresi.
5. `art.12-rif`, `art.12-atti-gen`, `art.12-statuti` entrano in `DatasetVisibility`.
6. Tutti i JSON vengono validati. L'URL di ogni schema è in `openpa.ini`.
7. Nessuna bonifica dei file già pubblicati.

## Global Constraints

- PHP 7.4: niente sintassi PHP 8; proprietà dichiarate.
- Nessuna richiesta HTTP a runtime per gli schemi: si valida contro i file in `classes/anac/schema/`, salvati **senza BOM**.
- Il nome del file locale è il `basename` dell'URL in ini. Cambiare versione = aggiungere il file e cambiare l'ini, senza toccare il PHP (se la struttura dei dati resta compatibile).
- CSV e JSON di uno stesso `publish()` sono "tutto o niente": se il JSON non valida non si scrive neanche il CSV (come oggi per art.32 e art.42).
- Se uno schema reale rifiuta un JSON prodotto oggi, ci si ferma e si segnala: non si modifica lo schema.
- Branch nuovo da `master`: `feature/anac-uniform-empty-and-validation`. **Nessun commit né push senza richiesta esplicita di Marco**: i passi "Commit" si eseguono solo dopo il suo ok.
- Dopo aver aggiunto classi: `php bin/php/ezpgenerateautoloads.php -e` e `php bin/php/ezcache.php --clear-all` nel container.
- Test: `docker exec cms-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/<file>.php` (i wiring con `-s backend`). Atteso: nessuna riga `FAIL`.

## Review Focus

1. Un JSON oggi pubblicato e mai validato (4-bis, 13, 20, 26-27, 31, 36, scadenzario) viene rifiutato con dati reali: l'export si ferma. Coperto dal Task 5.
2. `publish()` con CSV vuoto e JSON valido: il link al CSV precedente non deve sparire dal tracking (Task 2).
3. Schema mai pubblicato e sorgente vuota: nessun errore PHP nel cron, che legge `$tracking['dataUltimaModifica']` (Task 2).
4. Dataset nascosto con una sola versione storica: la versione deve comunque comparire (Task 4).
5. `const` in art.4-bis: la libreria deve applicarlo davvero, non ignorarlo (Task 1).

---

### Task 1: URL degli schemi in ini e file locali mancanti

**Files:**
- Create: `classes/anac/AnacSchema.php`, `tests/anac_ini_stub.php`, `tests/test_anac_schema_registry.php`
- Create: `classes/anac/schema/art.{4-bis,13,20,26-27,31,36}-v1.0.schema.json`
- Modify: `settings/openpa.ini.append.php` (`[Trasparenza]`), `classes/anac/JsonSchemaValidator.php`, tutti i `classes/anac/Serializer/*.php` con `SCHEMA_URL`

**Interfaces:**
- Produces, in `OpenPABootstrapItalia\Anac\AnacSchema`:
  - `static keyForIdentifier(string $identifier): string` (es. `art.26-27-atti` → `art.26-27`)
  - `static url(string $key): string`
  - `static file(string $key): string` (nome file, `basename` dell'URL)
  - `static validate(string $identifier, string $json): void`, lancia `InvalidAnacSchemaException`

- [ ] **Step 1: scaricare i sei schemi** da `https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/<nome>`, rimuovere il BOM, salvarli in `classes/anac/schema/`. Le sette copie già presenti risultano identiche a quelle online al 2026-12-23.
- [ ] **Step 2: test che fallisce** (`test_anac_schema_registry.php`):
  - `keyForIdentifier`: `art.4-bis`→`art.4-bis`, `art.12-pa-1bis`→`art.12`, `art.13-se`→`art.13`, `art.20-c2`→`art.20`, `art.26-27-criteri`→`art.26-27`, `art.31-oiv`→`art.31`, `art.32-cc`→`art.32`.
  - Identificativo sconosciuto → `InvalidAnacSchemaException`.
  - Per ognuna delle 12 chiavi (`4-bis,12,13,20,23,26-27,31,32,35,36,39,42`): `url()` non vuoto, `file()` esiste, è JSON valido e il suo `$id` è uguale all'URL.
  - Ini con URL che punta a un file assente → `InvalidAnacSchemaException` con il nome del file nel messaggio.
  - art.4-bis: un JSON con un valore diverso da quello richiesto da `const` viene rifiutato. Se la libreria ignora `const`, fermarsi e segnalare.
- [ ] **Step 3: eseguirlo**, atteso FAIL (classe mancante).
- [ ] **Step 4: implementare.** In ini: `AnacSchemaUrl[]` e una riga `AnacSchemaUrl[art.X]=<URL>` per ognuna delle 12 chiavi. `AnacSchema` legge con `\OpenPAINI::variable('Trasparenza', 'AnacSchemaUrl', [])`. `anac_ini_stub.php` definisce `OpenPAINI` leggendo quel file, per i test senza kernel.
- [ ] **Step 5:** `JsonSchemaValidator` registra ogni `schema/commons-*.schema.json` sotto il proprio `$id` (via la costante `COMMONS_ID`).
- [ ] **Step 6:** nei serializer sostituire `self::SCHEMA_URL` con `AnacSchema::url('art.X')` ed eliminare `SCHEMA_URL`, `SCHEMA_FILE`, `SCHEMA_FILENAME`; aggiornare i test che le usano.
- [ ] **Step 7:** eseguire il nuovo test e tutti i `tests/test_*art*.php` e `test_anac_*.php`: nessun `FAIL`.
- [ ] **Step 8: Commit** `feat(anac): URL degli schemi in openpa.ini`

### Task 2: regole uniformi in ExportPublisher

**Files:**
- Modify: `classes/anac/ExportPublisher.php` (`resolveAndPublish()`), `cronjobs/anac_export.php`
- Modify: i serializer e `publishArt12AttiGenerali()` che oggi chiamano `JsonSchemaValidator::validate()`
- Test: `tests/test_anac_export_publisher_rules.php` (wiring, modello `test_art32_wiring.php`)

**Interfaces:**
- Consumes: `AnacSchema::validate()`
- Produces: `publish()`, `publishSingle()`, `publishWithDates()` con firme invariate. Se non c'è niente da scrivere restituiscono il tracking precedente, oppure `['dataUltimaModifica' => null]` senza salvarlo.

- [ ] **Step 1: test che fallisce**, con identificativi reali salvando e ripristinando la riga `eZSiteData`:
  - `publishSingle("A;B\n", 'csv')` mai pubblicato → nessun file, `getTracking() === null`.
  - Dopo una pubblicazione con dati, CSV di sola intestazione → tracking identico, `urlLatestCsv` invariato.
  - `publish()` con CSV di sola intestazione e JSON valido, dopo una pubblicazione con dati → JSON aggiornato; `pathCsv`, `urlCsv`, `urlLatestCsv` conservati.
  - `publish()` con CSV con righe e JSON non conforme → eccezione, né CSV né JSON scritti, tracking invariato.
  - `publishWithDates()` con JSON non conforme → eccezione, tracking invariato.
  - CSV costante di due righe (es. `AMBITO_SOGGETTIVO\nX\n`) → scritto.
- [ ] **Step 2: eseguirlo**, atteso FAIL.
- [ ] **Step 3: implementare** in `resolveAndPublish()`, in quest'ordine: togliere da `$files` il CSV di una sola riga; se non resta nulla, uscire; validare il JSON **prima** di scrivere qualunque file; per l'estensione non riscritta copiare `path*`, `url*`, `urlLatest*` dal tracking precedente.
- [ ] **Step 4:** rimuovere le chiamate a `JsonSchemaValidator::validate()` da serializer e cron (un solo punto). I test che si aspettavano l'eccezione da `toJson*()` chiamano `AnacSchema::validate()`.
- [ ] **Step 5:** nel cron, i messaggi "ok, ultima modifica" diventano "senza righe, file non pubblicato" quando la data è `null`.
- [ ] **Step 6:** eseguire tutti i test ANAC: nessun `FAIL`.
- [ ] **Step 7: Commit** `feat(anac): nessun CSV vuoto e validazione di tutti i JSON`

### Task 3: eliminare HideExportIfEmpty

**Files:**
- Modify: `classes/services/content_trasparenza.php`, `settings/openpa.ini.append.php`, `classes/anac/CLAUDE.md`
- Test: `tests/test_art32_wiring.php`, `test_art39_serializer.php`, `test_art42_wiring.php` e gli altri che citano la chiave

- [ ] **Step 1: test** in `test_anac_export_publisher_rules.php`: `HideExportErrors` contiene `art.35-proc`, `art.35-uff`, `art.35-uff-istanze`, `art.35-uff-sost`, `art.35`. Atteso FAIL.
- [ ] **Step 2:** aggiungere le cinque voci a `HideExportErrors`; eliminare `HideExportIfEmpty` dall'ini, `isAnacSchemaSourceEmpty()` e i metodi e le proprietà usati solo da lì. Prima di eliminare `describeSource()`, `countVariantiPubbliche()` e `hasRevoca()`, verificare con `grep` che non abbiano altri usi.
- [ ] **Step 3:** togliere dai test le asserzioni su chiave e "sorgente vuota"; aggiornare `classes/anac/CLAUDE.md`.
- [ ] **Step 4:** eseguire i test: nessun `FAIL`.
- [ ] **Step 5: Commit** `refactor(anac): rimuove HideExportIfEmpty`

### Task 4: dataset nascosto, resta lo storico

**Files:**
- Modify: `classes/anac/DatasetVisibility.php`, `classes/services/content_trasparenza.php` (`getAnacExports()`), `design/bootstrapitalia2/templates/openpa/full/parts/amministrazione_trasparente/anac_export.tpl`
- Test: `tests/test_anac_dataset_visibility.php`

**Interfaces:**
- Produces: con dataset nascosto, voce export con `latest_urls = []`, `last_modified = null`, `versions` senza quella `isLatest`.

- [ ] **Step 1: test che fallisce:** `art.12-rif` → non pubblico se `riferimenti_normativi` è privato; lo stesso per `art.12-atti-gen`/`atti_amministrativi_generali` e `art.12-statuti`/`statuti_leggi_regionali`. Con dataset privato e due pubblicazioni, `getAnacExports()` restituisce la voce con `latest_urls` vuoto e una versione; con una sola pubblicazione, nessuna voce.
- [ ] **Step 2: eseguirlo**, atteso FAIL.
- [ ] **Step 3: implementare.** Aggiungere i tre schemi alla mappa. In `getAnacExports()` sostituire il `continue` sul dataset nascosto con il filtro descritto in Interfaces.
- [ ] **Step 4: template:** `$has_history` diventa vero se esiste almeno una versione non `isLatest` (oggi richiede più di una versione e nasconderebbe l'unica storica).
- [ ] **Step 5:** test senza `FAIL`; controllo nel browser con dataset pubblico e privato.
- [ ] **Step 6: Commit** `fix(anac): a dataset nascosto resta solo lo storico`

### Task 5: prova su dati reali

Nessuna modifica al codice. Serve a scoprire JSON rifiutati prima del rilascio.

- [ ] **Step 1:** in locale, con `EnableAnacExport=enabled` e dati in tutti i dataset, lanciare `php runcronjobs.php -sbackend anac_export`. Atteso: nessun `fallito`.
- [ ] **Step 2:** annotare per ciascuno dei 12 schemi JSON l'esito (validato / non scritto perché senza dati / rifiutato). Gli schemi non provati vanno elencati come tali.
- [ ] **Step 3:** ripetere su QA solo su richiesta di Marco (comando letto dallo stack, come da memoria "Rilanciare un cron su Boat").
- [ ] **Step 4:** se un JSON è rifiutato, fermarsi e riportare il messaggio a Marco.
