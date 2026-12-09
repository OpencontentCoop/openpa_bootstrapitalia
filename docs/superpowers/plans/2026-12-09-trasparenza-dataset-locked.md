# Dataset della trasparenza locked: i redattori gestiscono le righe, non la struttura

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** un redattore con il ruolo Editor Dataset non può cambiare la struttura (le colonne) dei dataset della trasparenza, che alimentano gli export ANAC, ma continua a gestirne le righe.

**Architecture:** lo stato `opencity_lock/locked` e la regola "su un dataset locked chi ha `opendatadataset/edit` gestisce le righe" esistono già (`OpendataDatasetEditPolicy` in occustomfind, PR #13 del 2026-11-16, in produzione con occustomfind 2.9.1). Mancano tre pezzi, tutti nel repo `installer`: (1) il ruolo Editor Dataset con `content/edit` e `content/remove` limitati ai dataset `not_locked` e `state/assign` limitato ai soli stati privacy (si può nascondere, non sbloccare), (2) i dataset della trasparenza installati con `lock: true`, (3) lo stesso `lock: true` che sui tenant già installati porta in `locked` i dataset esistenti alla riapplicazione del modulo. Nessun codice nuovo in PHP.

**Tech Stack:** installer YAML (`ocinstaller`), eZ Publish legacy (limitazioni di ruolo `StateGroup_*`), `ocinstall`.

**Spec:** issue [cms#558](https://gitlab.com/opencity-labs/sito-istituzionale/cms/-/work_items/558). Lato estensione già fatto: `occustomfind/datatypes/opendatadataset/OpendataDatasetEditPolicy.php`.

## Global Constraints

- Repo da modificare: solo `installer`. Branch da `origin/main` (l'installer non ha `master`): `feature/lock-trasparenza-datasets`. Nomi di branch in inglese.
- Nessun commit senza richiesta esplicita di Marco; nessun push senza la sua conferma dopo aver visto il diff.
- Nessun bump di versione dei moduli finché Marco non lo chiede (la versione 4.0.1 della base, 0.4.0 di c1, 0.4.1 di c2, 0.2.1 di additional restano invariate nel branch).
- Mai installare o aggiornare il modulo base `opencity` su un tenant fork. In locale e su QA (non fork) si può.
- Mai script ad hoc per l'installer: si copia il file modificato nel container e si usa `ocinstall` vero. Siteaccess locale: `backend` (non `opencity_backend`, non esiste in locale).
- Nessun nome di comune o dominio reale in file versionati.
- Perimetro: solo i dataset presenti su `main`. I 5 dataset ancora su `dev` (Atti governo territorio, Class action, Costi contabilizzati, Provvedimenti straordinari, Servizi in rete) avranno `lock: true` nei loro branch, a funzionamento verificato.

## Review Focus

1. Un dataset `not_locked` (creato a mano da un redattore) resta modificabile nella struttura come oggi.
2. Un amministratore (`content/edit` senza limite di stato) può ancora modificare la struttura di un dataset locked.
3. Il redattore non può sbloccare un dataset locked (`state/assign` con `NewState` ristretto a privato e pubblico) né cancellarlo (`content/remove` limitato come `content/edit`), nemmeno aprendo l'URL a mano.
3b. Il redattore può ancora rendere privato e pubblico un dataset locked (nascondere quando serve): il limite `NewState` non deve negarlo anche se il form invia lo stato attuale `locked`.
4. Su un dataset locked il redattore continua a creare, modificare ed eliminare righe, comprese quelle create da altri, e a importarle.
4b. Sui dataset locked l'inserimento righe dal sito (`apiEnabled`) è attivo: una volta locked il redattore non può più accenderlo dalle impostazioni del dataset, quindi senza non potrebbe più inserire righe. Oggi è `false` in Dati sui pagamenti e Corte dei conti (c1 e c2); sui tenant esistenti lo assicura la patch del Task 2b, senza `update: true` su c2 e senza toccare viste e utenti aggiuntivi.
4d. La "Data di rilascio" dei dataset non viene più riscritta a ogni riapplicazione del modulo (`update: true` tolto da c1 per Dati sui pagamenti e Corte dei conti).
4c. Il periodo di riferimento inserito da un ente (inizio diverso dalla fine) non viene toccato dalla patch: si svuotano solo inizio e fine valorizzati nello stesso giorno, il segno del vecchio default "data odierna".
5. Riapplicare il modulo due volte non cambia nulla (idempotenza), e riblocca un dataset che un amministratore avesse sbloccato a mano: va saputo.

Ordine di rilascio indifferente: ruolo nuovo con dataset non ancora locked, o dataset locked con ruolo vecchio, non cambiano il comportamento.

---

### Task 1: Ruolo Editor Dataset limitato ai dataset non locked

**Files:**
- Modify: `roles/Editor-Dataset.yml` (installer, branch `feature/lock-trasparenza-datasets`)

**Interfaces:**
- Consumes: variabile `$state_opencity_lock_not_locked`, creata dallo step `states` (`opencity_lock`) che in `installer.yml` precede lo step dei ruoli (stesso uso di `roles/Editor-Homepage.yml`).
- Consumes anche: `$state_privacy_private` e `$state_privacy_public` (step `states` privacy, già usati dai ruoli Editor Trasparenza e Admin Trasparenza con `NewState`).
- Produces: il ruolo Editor Dataset dove `content/edit` e `content/remove` sulla classe `dataset` valgono solo per oggetti in `opencity_lock/not_locked`, e `state/assign` sulla classe `dataset` può assegnare solo gli stati privacy (privato/pubblico), anche su un dataset locked. `content/create` e `opendatadataset/*` restano invariati.

- [ ] **Step 1: Creare il branch**

```bash
cd /Volumes/Repos/sviluppo-sito-comunale/installer
git fetch origin && git checkout -b feature/lock-trasparenza-datasets origin/main
```
Verifica: `git branch --show-current` stampa `feature/lock-trasparenza-datasets`.

- [ ] **Step 2: Limitare le tre policy**

`content/edit` e `content/remove`, aggiungere:
```yaml
        Limitation:
            Class:
                - $class_dataset
            StateGroup_opencity_lock:
                - $state_opencity_lock_not_locked
```
(forma di `roles/Editor-Homepage.yml`; il kernel accetta `StateGroup_*` in `kernel/content/module.php` righe 642 e 681).

`state/assign`, **senza** limite di stato (così si può nascondere anche un dataset locked) ma con:
```yaml
        Limitation:
            Class:
                - $class_dataset
            NewState:
                - $state_privacy_private
                - $state_privacy_public
```
(forma di `modules/trasparenza-c1/roles/Editor-Trasparenza.yml`). Effetto: il redattore non può assegnare `not_locked`, quindi non può sbloccare.

- [ ] **Step 3: Provare il ruolo in locale**

Copiare il file nel container e riapplicare la base:
```bash
docker cp roles/Editor-Dataset.yml sito-comunale-dev-app-1:/var/www/html/vendor/opencity-labs/opencity-installer/roles/Editor-Dataset.yml
docker exec sito-comunale-dev-app-1 bash -lc 'cd /var/www/html; php vendor/bin/ocinstall -sbackend --no-interaction --trash-purge opencity --update'
```
Atteso: uscita 0, nessun errore. Se la base risponde "No update needed" (versione invariata), usare `--force` sul solo locale. Poi, dal backend, il ruolo "Editor Dataset" mostra le tre policy con il limite di stato.

---

### Task 2: `lock: true` sui dataset di trasparenza-c1 e trasparenza-c2

**Files:**
- Modify: `modules/trasparenza-c1/installer.yml`, `modules/trasparenza-c2/installer.yml`
- Modify: `modules/trasparenza-c1/contents/Dati-sui-pagamenti-Dataset.yml`, `modules/trasparenza-c1/contents/Corte-dei-conti-Dataset.yml` e i due omonimi in `modules/trasparenza-c2/contents/`

**Interfaces:**
- Consumes: `lockContentByRemoteId()` di `AbstractStepInstaller`, che assegna `opencity_lock/locked` anche se il contenuto esiste già (`Content.php` riga 132, eseguito comunque dopo "already exists").
- Produces: dopo l'applicazione del modulo, i dataset `Dati sui pagamenti` e `Corte dei conti` sono in stato `locked`, su installazioni nuove e su quelle esistenti.

- [ ] **Step 1: In ciascun modulo aggiungere `lock: true` agli step `type: content` di `Dati-sui-pagamenti-Dataset` e `Corte-dei-conti-Dataset`**

Risultato dopo il Task 2 (in c1 `update: true` va tolto, vedi Step 1c; in c2 non c'è):
```yaml
    -   type: content
        identifier: Dati-sui-pagamenti-Dataset
        lock: true
```
Sono 4 step in tutto (2 per modulo). Il parametro `lock` è già usato da howto, history, insight, itinerary.

- [ ] **Step 1b: Portare `apiEnabled: false` a `true` nei 4 file `contents/` elencati sopra** (compare due volte per file, una per lingua). L'opzione abilita l'inserimento, la modifica e l'eliminazione delle singole righe dal sito; va accesa prima del lock perché dopo il redattore non può più cambiarla. Così le installazioni nuove nascono giuste. Sui tenant esistenti il valore arriva dalla patch mirata del Task 2b: né c1 (dove si toglie, Step 1c) né c2 hanno `update: true`, che riscriverebbe tutta la definizione del dataset, viste e utenti aggiuntivi compresi. Verifica: `grep -c "apiEnabled: true"` dà 2 in ciascuno dei 4 file e nessun `apiEnabled: false`.

- [ ] **Step 1c: togliere `update: true` dagli step `content` di `Dati-sui-pagamenti-Dataset` e `Corte-dei-conti-Dataset` in `trasparenza-c1`; NON aggiungerlo in `trasparenza-c2`.** Era un'eredità del vecchio modulo `anac-495-2024` (copiato con la fusione del 14/09/2026), non una scelta per questi dataset. A ogni riapplicazione riscriveva dal file titolo, descrizione, viste, filtri, `extraUsers`, `issued` e copertura geografica, azzerando personalizzazioni degli enti. Senza `update`, lo step logga `already exists` e il `lock` si applica comunque (`Content.php`, dopo la verifica dell'esistenza). Conseguenza accettata: una modifica futura ai testi o alle viste nell'installer non arriva più ai tenant esistenti. Ciò che serviva ai dati già distribuiti lo fanno la patch del Task 2b, il fix della copertura geografica già presente e il lock.

- [ ] **Step 1d: nessuna modifica a `issued`.** Senza `update: true` la riga `issued: $now` dei file agisce solo alla creazione, dove è giusta. Verifica in locale allo Step 2: riapplicare `trasparenza-c1` non cambia `issued` del dataset.

- [ ] **Step 2: Provare in locale su un dataset esistente**

Prima: leggere lo stato del dataset `dati_sui_pagamenti` con `curl -s https://opencity.localtest.me/api/opendata/v2/content/read/dati_sui_pagamenti | python3 -c "import sys,json;print(json.load(sys.stdin)['metadata'].get('stateIdentifiers'))"`: non deve contenere `opencity_lock.locked`.
```bash
docker cp modules/trasparenza-c1/installer.yml sito-comunale-dev-app-1:/var/www/html/vendor/opencity-labs/opencity-installer/modules/trasparenza-c1/installer.yml
docker exec sito-comunale-dev-app-1 bash -lc 'cd /var/www/html; php vendor/bin/ocinstall -sbackend --no-interaction --trash-purge opencity::trasparenza-c1 --force'
```
Atteso: uscita 0, nel log `-> locked` per i due dataset; la stessa `curl` ora contiene `opencity_lock.locked`, e nel backend l'opzione "Enable create/edit/remove single item?" del dataset è spuntata. Ripetere il comando: nessun errore (idempotenza). Controllare anche che la riapplicazione non azzeri personalizzazioni utili del dataset (viste, utenti aggiuntivi): lo step `update: true` riscrive la definizione dal file, comportamento già presente oggi.

---

### Task 3: `lock: true` sui dataset di trasparenza-additional-anac-schemes

**Files:**
- Modify: `modules/trasparenza-additional-anac-schemes/installer.yml`

**Interfaces:**
- Consumes: come Task 2.
- Produces: i 9 dataset del modulo presenti su `main` sono `locked` dopo l'applicazione.

- [ ] **Step 1: Individuare gli step e aggiungere `lock: true`**

I contenuti sono i file `modules/trasparenza-additional-anac-schemes/contents/*Dataset*.yml` su `main`: Ammontare-Complessivo-Premi, Atti-Concessione, Bilancio-consuntivo, Bilancio-preventivo, Criteri-Modalita-Concessione, Dati-Relativi-Ai-Premi, Iban-Pagamenti-C1, Iban-Pagamenti-C2, Scadenzario-Obblighi-Amministrativi. Per ciascuno, nello step `type: content` con quel `identifier` aggiungere `lock: true`, lasciando intatta la `condition` esistente. Verifica: `grep -c "lock: true" modules/trasparenza-additional-anac-schemes/installer.yml` ≥ 9 e ogni file `*Dataset*.yml` ha il suo step. Verificare anche che in tutti questi file `contents/` ci sia `apiEnabled: true` (oggi c'è, nessuna modifica attesa).

- [ ] **Step 2: Validare il file con il parser dell'installer**

Il file deve passare il parser Symfony YAML, lo stesso che l'installer usa (il merge dell'art. 39 si era rotto proprio qui):
```bash
docker cp modules/trasparenza-additional-anac-schemes/installer.yml sito-comunale-dev-app-1:/tmp/additional.yml
docker exec sito-comunale-dev-app-1 bash -lc 'cd /var/www/html; php -r "require \"vendor/autoload.php\"; echo count(Symfony\Component\Yaml\Yaml::parseFile(\"/tmp/additional.yml\")[\"steps\"]);"'
```
Atteso: stampa il numero di step senza eccezioni.

- [ ] **Step 3: Provare in locale**

Copiare il file nel container e lanciare `opencity::trasparenza-additional-anac-schemes --force` come in Task 2 (con `--ignore-requires` solo se serve per la versione di `trasparenza`). Atteso: uscita 0, `-> locked` per i dataset il cui step è attivo sul tenant locale; gli altri (condizione non soddisfatta) non vengono creati, e non c'è niente da bloccare.

---

### Task 4: Prova dei permessi con un redattore

**Files:** nessuno (verifica). Dati di prova: un utente di prova con il solo ruolo Editor Dataset, creato dal backend locale, più un dataset creato a mano nella cartella Dataset (resta `not_locked`).

**Interfaces:**
- Consumes: Task 1, 2 applicati in locale.
- Produces: esito di ogni riga della tabella, da riportare nella issue.

- [ ] **Step 1: Accedere come l'utente di prova ed eseguire**

| # | Azione | Esito atteso |
|---|---|---|
| 1 | Aprire `/content/edit/<id>` del dataset locked "Dati sui pagamenti" | accesso negato |
| 2 | Aprire `/state/assign/<id>/<id stato not_locked>` sullo stesso dataset | accesso negato; lo stato resta `locked` |
| 2b | Rendere privato e poi di nuovo pubblico il dataset locked, dalla toolbar/menu di stato | consentito; il dataset resta `locked` |
| 3 | Eliminare il dataset locked (`/content/removeobject` o dal menu) | non consentito |
| 4 | Sul dataset locked: aggiungere, modificare, eliminare una riga (anche creata da un altro utente), importare righe | consentito |
| 5 | Sul dataset di prova `not_locked`: modificare la struttura (aggiungere una colonna) | consentito, come oggi |
| 6 | Come amministratore: modificare la struttura del dataset locked | consentito |
| 7 | Aprire la pagina pubblica del dataset locked ("Dati sui pagamenti", già con l'inserimento righe acceso da Task 2) come redattore | compaiono i comandi per aggiungere, modificare ed eliminare righe dal sito |

- [ ] **Step 2: Se la riga 2 risulta consentita** (il limite `NewState` non ha effetto) **o la riga 2b negata** (il form invia anche lo stato attuale `locked`, che il limite rifiuta): fermarsi e riportare a Marco con l'esito esatto. Nel secondo caso il ripiego è aggiungere `$state_opencity_lock_locked` ai `NewState` ammessi e impedire lo sblocco in altro modo; da decidere con Marco, non da improvvisare.

---

### Task 5: Documentazione e chiusura

**Files:**
- Modify: `CLAUDE.md` dell'installer (sezione Workflow States / ruoli): una frase su Editor Dataset e sul `lock: true` dei dataset di trasparenza.
- Modify: `modules/trasparenza-c1/CLAUDE.md` e `modules/trasparenza-additional-anac-schemes/CLAUDE.md`: l'elenco dei dataset locked.

- [ ] **Step 1: Aggiornare i tre file** descrivendo: dataset della trasparenza installati locked; il redattore gestisce le righe, non la struttura; per un nuovo dataset con export ANAC va aggiunto `lock: true` allo step `content`.

- [ ] **Step 2: Mostrare a Marco il diff completo** e fermarsi: commit e push solo su sua richiesta.

- [ ] **Step 3 (solo se Marco lo chiede): completare la issue cms#558** con una sezione di test (la tabella del Task 4 con le caselle `- [ ]`) e i criteri di accettazione, e togliere `health::fixme` solo a lavoro finito. Titolo suggerito dal bot di revisione: "La struttura dei dataset della trasparenza è protetta da modifiche accidentali dei redattori".

### Task 2b: Patch mirata dei dati già distribuiti (periodo di riferimento, inserimento righe)

Contesto: la classe `dataset` aveva come default, a campo vuoto, la data odierna per `start_date` ("Inizio del periodo di riferimento") e `end_date` ("Fine del periodo di riferimento"), ed è già stata corretta. I dataset già distribuiti hanno però il valore sbagliato (inizio e fine uguali al giorno di distribuzione). I contenuti sono stati popolati e modificati dagli enti: niente `reset` né `update: true` (tolto da c1, Step 1c del Task 2), solo una patch che interviene sul dato sbagliato. La stessa patch assicura `apiEnabled: true` (inserimento righe dal sito) sui dataset che si bloccano, anche dove lo step non ha `update`. La copertura geografica "Roma" è già sistemata da `fixAnacDatasetSpatialDefault` (step esistente in c1 e c2, che non dipende da `update`), che parte alla stessa riapplicazione del modulo: nessun codice nuovo.

**Files:**
- Modify (repo `openpa_bootstrapitalia`, branch `fix/anac-dataset-legacy-defaults` da `master`): `classes/BootstrapItaliaInstallerUtils.php` (accanto a `fixAnacDatasetSpatialDefault`)
- Test: `tests/test_anac_dataset_legacy_defaults.php`
- Modify (repo `installer`): `modules/trasparenza-c1/installer.yml`, `modules/trasparenza-c2/installer.yml` (step `php_callable` accanto a quello di `fixAnacDatasetSpatialDefault`)

**Interfaces:**
- Produces: `BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod(?int $startTimestamp, ?int $endTimestamp): bool` (pura): vero solo se entrambe le date sono valorizzate e cadono nello stesso giorno di calendario.
- Produces: `BootstrapItaliaInstallerUtils::enableDatasetApi(array $definition): array` (pura): restituisce la definizione del `csv_resource` con `apiEnabled` a `true`, senza toccare altro.
- Produces: `BootstrapItaliaInstallerUtils::fixAnacDatasetLegacyDefaults(AbstractStepInstaller $step): void`, con `remote_ids` letti da `$step->getStep()['remote_ids']`; per ogni dataset esistente: svuota `start_date`/`end_date` (per lingua) se `shouldClearDefaultPeriod()`; porta `apiEnabled` a `true` se è `false`. Logga ogni intervento (`- Patch periodo su <remote_id>`, `- Patch apiEnabled su <remote_id>`); non lancia se un dataset manca.

- [ ] **Step 1: Test delle funzioni pure** in `tests/test_anac_dataset_legacy_defaults.php` (stile di `tests/test_art39_serializer.php`). `shouldClearDefaultPeriod`: stesso giorno con orari diversi → `true`; giorni diversi → `false`; una sola data → `false`; entrambe vuote → `false`. `enableDatasetApi`: `apiEnabled` da `false` a `true`, ogni altra chiave (viste, `extraUsers`, campi) identica; già `true` → invariata.
- [ ] **Step 2: Eseguirlo, deve fallire** (`php tests/test_anac_dataset_legacy_defaults.php`).
- [ ] **Step 3: Implementare i tre metodi.** La data è `data_int` dell'attributo `ezdate`, confrontata come giorno nel fuso del sito; lo svuotamento imposta `data_int` a 0 e salva ogni versione di lingua. La definizione del dataset è il JSON in `data_text` dell'attributo `csv_resource`: leggerlo, applicare `enableDatasetApi`, risalvarlo; chiedere a Marco se emerge un modo preferibile per scrivere la definizione.
- [ ] **Step 4: Rieseguire il test, deve passare.**
- [ ] **Step 5: Aggiungere in c1 e c2, subito dopo lo step esistente di `fixAnacDatasetSpatialDefault`:**

```yaml
    -   type: php_callable
        identifier: 'BootstrapItaliaInstallerUtils::fixAnacDatasetLegacyDefaults'
        remote_ids:
            - dati_sui_pagamenti
            - corte_dei_conti
```
- [ ] **Step 6: Provare in locale.** Il dataset locale `dati_sui_pagamenti` ha inizio e fine nello stesso giorno (28/09/2026) e `apiEnabled: false`: dopo la riapplicazione di `trasparenza-c1` i due campi sono vuoti (italiano e tedesco) e `apiEnabled` è `true`; viste e utenti aggiuntivi sono invariati. Riapplicando ancora, nessun cambiamento. Poi impostare a mano un periodo vero (inizio diverso dalla fine) e riapplicare: deve restare. Provare anche una definizione con una vista personalizzata e verificare che resti.

Dipendenza di rilascio: l'installer chiama un metodo che esiste solo nella nuova versione di openpa; i due vanno pinnati insieme in cms, altrimenti lo step fallisce.

---

## Rilascio (decisioni di Marco, non eseguite da questo piano)

- Bump di versione: base `opencity` (ruolo) e i tre moduli (c1, c2, additional) per far arrivare il `lock: true` ai tenant già installati con il loro aggiornamento.
- Prima su QA (non fork), poi i tenant; sui fork il base non si aggiorna senza richiesta esplicita, quindi lì il ruolo resta com'è. Per i fork i dataset possono essere locked ugualmente dai moduli c1/c2/additional, senza effetto finché il ruolo non cambia.
- Voce di changelog del CMS al rilascio (procedura: changelog e publiccode su master).
