# Trasparenza art. 39 — Pianificazione e governo del territorio

> Stato: **piano**, nessun codice scritto. Sostituisce l'analisi della issue cms#531, obsoleta (prima lettura incompleta): la issue va riscritta su questo piano.
> Branch: `openpa_bootstrapitalia` → `trasparenza-additional-scheme-39` (da `origin/master`); `installer` → `feature/anac-art39-urban-planning` (da `origin/main`).
> Schema reale: `art.39-v1.0.schema.json` + `commons-v1.0.schema.json` (scaricati da guida-servizi.anticorruzione.it, non dalla guida: regola "schema reale").

## 0. Sintesi

Lo schema ANAC ha **due blocchi indipendenti** nello stesso file `art.39-YYYYMMDD-YYYYMMDD.json`:

| Blocco | Contenuto | Obbligatorio |
|---|---|---|
| `attiDiGoverno[]` | piani, strumenti urbanistici e varianti: `tipoAtto`, `oggetto`, `dataApprovazione`, `urlDocumento` | no (minItems 1 se presente) |
| `variantiUrbanistiche[]` | procedimento di variante: `tipoAtto`, `oggetto`, `deliberaAdozione`, `avviso`, `proposte[]`, `deliberaApprovazione`, `attiIstruttori[]` | no (minItems 1 se presente) |

**Ambito: solo C1 e solo lingua italiana** (decisione Marco, 2026-12-04): niente C2, niente DE/EN, niente traduzioni.

Decisioni prese con Marco (2026-12-04):

1. **Modello ibrido per le varianti**: un CT `urban_variant` con campi propri per i dati scalari e relazioni ai `document` esistenti per i file; **un solo** CT figlio `urban_proposal` (le proposte hanno dati strutturati propri). Niente classi figlie per adozione/avviso/approvazione/atto istruttorio (scartata l'ipotesi "un CT per blocco": 6 classi, più clic, più manutenzione sui ~600 enti).
2. **`attiDiGoverno` = dataset** "Atti di governo del territorio" (**proposta preferita da Marco, non ancora approvata**) (colonne `tipo_atto`, `oggetto`, `data_approvazione`, `documento`), sul modello Corte dei conti / art.4-bis. Niente nuovo `document_type` (sono delibere e `document_type` ammette un solo valore), niente tag sull'argomento, niente CT dedicato, niente attributo sul `document`. Dettaglio in §4.1.

## 1. Cosa dice lo schema (verificato sul JSON reale)

`VarianteUrbanistica` (`additionalProperties: false`, required: `tipoAtto`, `oggetto`, `deliberaAdozione`, `avviso`, `deliberaApprovazione`):

| Chiave JSON | Tipo | Vincoli |
|---|---|---|
| `tipoAtto` | Denominazione | |
| `oggetto` | Descrizione | |
| `deliberaAdozione` | `{numero, dataApprovazione, urlDocumento}` | tutti obbligatori |
| `avviso` | `{urlDocumento, modalita, termine}` | tutti obbligatori; `modalita` enum `Trasmissione online (pec)` / `A mano e protocollata` / `Altro` |
| `proposte[]` | `{proponente, oggetto, urlDocumento}` | minItems 1; `proponente` enum `Privato cittadino` / `Societa` / `Impresa` (senza accento nello schema) |
| `deliberaApprovazione` | `{motivazione, urlDocumento}` | obbligatori |
| `attiIstruttori[]` | `{tipoAtto, oggetto, urlDocumento}` | minItems 1 |

Date nel formato `gg/mm/aaaa` (già emerso con art.35: `2026-12-04` viene respinto). `urlDocumento` = `Url` di commons.

**Conseguenza importante**: una variante **in corso** (adottata, avviso aperto, nessuna approvazione) **non è valida** per lo schema, perché `deliberaApprovazione` è obbligatoria. Decisione (Marco, 2026-12-04): **le varianti non approvate non esistono nel sito come `urban_variant`**, vedi §2.1.

CSV (due file, non uno): `art.39-piani-…csv` (`TIPO_ATTO;OGGETTO;DATA_APPROVAZIONE;LINK_ATTO`) e `art.39-varianti-…csv` (15 colonne, una riga per proposta con i dati della variante ripetuti, più una coppia "atto ulteriore" tipo+link). L'esempio ANAC è in codifica Windows-1252 (il carattere `à` arriva come `�`): **da verificare** la codifica attesa prima di fissarla (oggi gli altri export CSV sono UTF-8, vedi `CsvLineBuilder`).

## 2. Repo `installer`

### 2.1 Classi (nel modulo `trasparenza-additional-anac-schemes`, stesso modulo di art.35)

Identificatori in inglese, etichette e descrizioni in italiano. La colonna "Descrizione per il redattore" è il testo da usare come `serialized_description_list` della classe (mostrato sotto il campo nel form di creazione) e come guida nel template di dettaglio.

**`urban_variant` — Variante urbanistica**

*Descrizione della classe:* "Procedimento di variante allo strumento urbanistico generale, o di proposta di trasformazione urbanistica, concluso con la delibera di approvazione definitiva. Si crea a procedimento concluso, con tutti i documenti già pubblicati sul sito."

| Identificatore | Etichetta italiana | Tipo | Obbl. | Descrizione per il redattore | Effetto sull'export |
|---|---|---|---|---|---|
| `title` | Titolo | ezstring | sì | Nome con cui la variante è riconoscibile dal cittadino (es. "Variante al PGT per l'ambito stazione"). | solo titolo in pagina |
| `act_type` | Tipologia di atto | ezstring | sì | Tipo di atto con cui si approva la variante: di solito "Delibera". | `tipoAtto` |
| `subject` | Oggetto | eztext | sì | Descrizione sintetica della variante: cosa modifica e di quale strumento urbanistico vigente. | `oggetto` |
| `adoption_number` | Numero della delibera di adozione | ezstring | sì | Numero identificativo interno della delibera con cui la variante è stata adottata (es. "Delibera n. 12/2025"). | `deliberaAdozione.numero` |
| `adoption_date` | Data di adozione | ezdate | sì | Data in cui la delibera di adozione è stata approvata in via definitiva. | `deliberaAdozione.dataApprovazione` (gg/mm/aaaa) |
| `adoption_document` | Delibera di adozione | relazione → `document` (1) | sì | Il documento già pubblicato sul sito con il testo della delibera di adozione. Se non c'è ancora, crearlo prima con "Crea…". | `deliberaAdozione.urlDocumento` (link al file) |
| `notice_document` | Avviso di invito a presentare proposte | relazione → `document` (1) | sì | Il documento dell'avviso pubblico con cui si invitano i soggetti interessati a presentare proposte. | `avviso.urlDocumento` |
| `submission_mode` | Modalità di presentazione | selezione (3) | sì | Come potevano essere presentate le proposte: trasmissione online (PEC), a mano con protocollo, altro. | `avviso.modalita` |
| `submission_deadline` | Termine ultimo per le proposte | ezdate | sì | Ultimo giorno utile indicato nell'avviso per trasmettere le proposte. | `avviso.termine` |
| `proposals` | Proposte ricevute | relazione → `urban_proposal` (almeno 1) | sì | Le proposte di trasformazione urbanistica ricevute a seguito dell'avviso: una scheda per ogni proposta, anche se è una sola (anche quella poi scelta). Si crea con "Crea…". | `proposte[]` |
| `approval_reason` | Motivazione della scelta | eztext | sì | Perché è stata approvata la variante o la proposta prescelta (sintesi di quanto scritto nella delibera). | `deliberaApprovazione.motivazione` |
| `approval_document` | Delibera di approvazione definitiva | relazione → `document` (1) | sì | Il documento già pubblicato con la delibera di approvazione definitiva della variante o della proposta prescelta. | `deliberaApprovazione.urlDocumento` |
| `preparatory_acts` | Altri atti istruttori | relazione → `document` (N) | no | Altri documenti ritenuti utili per capire il procedimento (approfondimenti progettuali, pareri, integrazioni). Il tipo di atto è il tipo del documento, l'oggetto è il suo titolo. | `attiIstruttori[]` |

**`urban_proposal` — Proposta di trasformazione urbanistica**

*Descrizione della classe:* "Proposta ricevuta da un soggetto privato o pubblico a seguito dell'avviso di una variante urbanistica. Si collega alla variante dal campo "Proposte ricevute"."

| Identificatore | Etichetta italiana | Tipo | Obbl. | Descrizione per il redattore | Effetto sull'export |
|---|---|---|---|---|---|
| `title` | Titolo | ezstring | sì | Nome breve della proposta (es. "Proposta area ex magazzini"). | solo titolo in pagina |
| `proponent` | Soggetto proponente | selezione (3) | sì | Chi ha presentato la proposta: privato cittadino, società, impresa. | `proponente` (la voce "Società" esce come "Societa", come da schema) |
| `subject` | Oggetto della proposta | eztext | sì | Area di riferimento, tipo di intervento proposto e di quale strumento urbanistico vigente è variante. | `oggetto` |
| `document` | Documento della proposta | relazione → `document` (1) | sì | Il documento già pubblicato con la proposta presentata. | `urlDocumento` |

Pattern: come `itinerary` → `itinerary_stage` (`ezobjectrelationlist` con `default_placement` su cartella dedicata e `class_constraint_list`), tranne che la proposta ha dati strutturati propri. `MaxRelations[...]` in `openpa.ini` come per art.35.

**Campi `is_required` nel form**, in linea con lo schema (tutti quelli marcati "sì" sopra, `proposals` con almeno 1). `preparatory_acts` è facoltativo. La variante si crea solo a procedimento concluso, con tutti i documenti già sul sito: così non esistono varianti che l'export scarterebbe. All'export resta solo il controllo sugli errori veri (documento collegato senza file), come `validateProcedimento()` di art.35. I procedimenti ancora in corso si pubblicano come normali `document`: da scrivere nella guida alla compilazione della pagina.

#### Collocazioni predefinite (`default_placement`)

| Campo | Collocazione predefinita |
|---|---|
| `urban_variant.proposals` | cartella `urban_proposals` (Media) |
| `urban_variant.adoption_document`, `notice_document`, `approval_document`, `preparatory_acts` | `$documents_node` (`node_id_from_remote_id(cb945b1cdaad4412faaa3a64f7cdd065)`, lo stesso già usato dalle classi del modulo `trasparenza`; variabile da dichiarare in `installer.yml`) |
| `urban_proposal.document` | `$documents_node` |

Tutte con `selection_type: '0'` (browse), `type: '2'`, `class_constraint_list` sulla classe di destinazione, come le altre relazioni.

#### Raggruppamenti nella vista del singolo (`classextra`)

`attribute_group` (anche per `urban_proposal`, con un solo gruppo):

| Gruppo | Campi |
|---|---|
| Panoramica | `subject`, `act_type` |
| Adozione | `adoption_number`, `adoption_date`, `adoption_document` |
| Avviso e proposte | `notice_document`, `submission_mode`, `submission_deadline`, `proposals` |
| Approvazione | `approval_reason`, `approval_document` |
| Atti istruttori | `preparatory_acts` |

`sort::<gruppo>` nell'ordine sopra; `table_view.show` su tutti i campi; `show_link` sulle relazioni (`adoption_document`, `notice_document`, `proposals`, `approval_document`, `preparatory_acts`, `urban_proposal.document`) così nella vista del singolo si naviga ai documenti e alle proposte; `show_label` su date, modalità, motivazione. Da verificare sul template di dettaglio della trasparenza (`attributes_flat.tpl`) come per art.35.

#### Permessi e stato (nascondere una variante)

Ruolo `Editor-Urbanistica` sul modello di `Editor-Itinerari`, per entrambe le classi: `content/create` (con `Subtree`: pagina C1 per `urban_variant`, cartella `urban_proposals` per `urban_proposal`), `content/edit`, `content/remove`, `section/assign` e **`state/assign`**. Con `state/assign` il redattore può portare la variante nello stato privacy "privato" (stato 11) per **nasconderla**: una variante nascosta non compare né in pagina né nell'export (verificare nel serializer che esegua il filtro sullo stato pubblico, come gli altri export).


### 2.2 Contenuti, permessi, binding

- Cartella delle proposte (come `Itinerary-Stages`): `folder`, sezione `media`, sotto il nodo 43 (Media), remoteId `urban_proposals`, nome "Proposte di trasformazione urbanistica". Non è un contenuto pubblico: serve solo da `default_placement` di `proposals`. Nessuna cartella per le varianti (si creano sotto la pagina C1 "Pianificazione e governo del territorio"). Niente `lock: true`.
- Dataset `atti_governo_territorio` (`opendatadataset`) nella pagina "Pianificazione e governo del territorio", sul modello di `Corte-dei-conti-Dataset.yml`: colonne `tipo_atto`, `oggetto`, `data_approvazione`, `documento` (link). Abilitato all'import sicuro CSV (`EnabledClasses`/`ImportKey`/`TemplateUrl`) con foglio modello.
  Descrizione delle colonne (testo per l'intestazione del dataset e per il foglio modello):
  - `tipo_atto` — *Tipo di atto*: che atto è (es. "Delibera", "Piano territoriale", "Piano regolatore"). Testo libero. → `tipoAtto`
  - `oggetto` — *Oggetto*: cosa approva o disciplina l'atto, in una frase chiara. → `oggetto`
  - `data_approvazione` — *Data di approvazione*: data di approvazione definitiva dello strumento urbanistico o della variante, formato gg/mm/aaaa. → `dataApprovazione`
  - `documento` — *Link al documento*: indirizzo completo (https) del documento pubblicato sul sito. → `urlDocumento`
- Ruolo editor dedicato `Editor-Urbanistica` (stesso schema di `Editor-Itinerari`: permessi create/edit/remove sulle due classi; **attenzione**: i ruoli installer riscrivono le policy, verificare di non azzerare quelle esistenti).
- `pagina_trasparenza.schema_pubblicazione`: nuove opzioni **42 `art.39-piani`**, **43 `art.39-varianti`**, **44 `art.39`** (JSON unico, come `art.35` = 40). 36-41 sono occupati da art.35/art.42.
- Pagina "Pianificazione e governo del territorio": **non** modificare `remoteId 47b6cf9a…` (contenuto già pubblicato negli enti); aggiungere il binding via `--update` di un'estensione del contenuto, solo ai tenant che aderiscono (**non adesione**: binding facoltativo, come art.32, l'export si ancora al nodo del dataset).
- Bump versione del modulo: **solo su richiesta di Marco**.

## 3. Repo `openpa_bootstrapitalia`

### 3.1 Export (`classes/anac/`)

- `Serializer/Art39Serializer.php` con `publishArt39()`:
  - `attiDiGoverno`: righe del dataset `atti_governo_territorio` (pattern `Art4BisSerializer`); `data_approvazione` → `gg/mm/aaaa`, `documento` → `urlDocumento` (https assoluto, validato).
  - `variantiUrbanistiche`: lettura via Solr per classe `urban_variant` (stesso approccio di `Art31Serializer::fetchDocumentsByKeys()`: query mirata, non scan PHP; `dataMap` solo sugli oggetti trovati). Mappatura enum: `submission_mode` e `proponent` → valori schema.
  - `urlDocumento`: `DocumentFileResolver::resolveUrl()` (file o `attachments`); documento senza file ⇒ errore bloccante esplicito (messaggio con link all'oggetto), niente URL inventati.
  - Date: `gg/mm/aaaa`.
  - Validazione: `JsonSchemaValidator` con fixture locale `classes/anac/schema/art.39-v1.0.schema.json` (+ commons già presente). Test ANAC reali (`example.json`) come caso positivo.
- Output: JSON `art.39-YYYYMMDD-YYYYMMDD.json`; CSV `art.39-piani-…csv` e `art.39-varianti-…csv` (formato righe in §4.3).
- `ExportPublisher`/`SchemaPubblicazioneLookup`: registrare i tre schema (`art.39-piani`, `art.39-varianti`, `art.39`), `HideExportIfEmpty` (niente file se non ci sono dati), `ExportErrorTracker` per il banner errori (solo errori veri, es. documento collegato senza file).
- Cron `anac_export.php`: nessuna modifica attesa oltre alla registrazione.

### 3.2 Tabella live in pagina

`PagePianificazioneProvider` registrato in `LiveRenderingRegistry`, due tabelle (atti di governo, varianti) con le stesse colonne dell'export; **nessun filtro sulla tabella live-render** (Marco, 2026-12-04); la tabella dichiarativa resta come fallback.

### 3.3 Import

**Dataset `attiDiGoverno` (se confermato): in scope**, con l'import sicuro CSV già esistente (caricamento massivo dei piani storici da foglio Google, tutto-o-niente). **Varianti: fuori scopo v1**, sono contenuti relazionali (documenti, proposte) e l'import non copre le relazioni a oggetti.

### 3.4 Traduzioni

**Solo italiano** (Marco, 2026-12-04): nessuna traduzione DE/EN, niente `.ts` né POEditor per questo schema.

## 4. Decisioni aperte

1. **Sorgente di `attiDiGoverno`: proposta preferita da Marco (2026-12-04) = opzione C, dataset tabellare con link.** Non è una decisione approvata: resta da confermare.
   - **Proposta**: dataset reale (`opendatadataset`, remote_id `atti_governo_territorio`) nella pagina "Pianificazione e governo del territorio", colonne `tipo_atto`, `oggetto`, `data_approvazione`, `documento` (link). Nessuna nuova classe, nessun impatto su `document`; si riusa il meccanismo dataset in produzione (`HideExportIfEmpty` se vuoto) e l'import massivo da foglio Google.
   - **Compromesso**: il documento è solo linkato (URL), non una relazione a `document`: se cambia posizione il link non si aggiorna. `tipo_atto` testo libero, salvo un vocabolario da definire.
   - **Da definire in implementazione**: vocabolario di `tipo_atto`, formato data `gg/mm/aaaa`, validazione URL assoluto https, binding 42 `art.39-piani`.
   - **Scartate**: (A) CT "Atto di governo del territorio" con relazione a `document` — una classe in più per un dato tabellare; (B) attributo/flag sul `document` — cambia il form dei documenti di ~600 enti (UX, manuali, formazione), contro il vincolo di continuità; tassonomia `document_type`/argomento — `document_type` è unico e le delibere ne hanno già uno.
2. ~~Varianti non ancora approvate~~ **Deciso (Marco)**: non si inseriscono. Campi obbligatori nel form (§2.1), nessuno stato "in corso", nessuna logica di esclusione nel banner errori.
3. **Forma righe del CSV varianti**: proposta, una riga per proposta con i dati della variante ripetuti; l'`atto ulteriore` i-esimo sulla riga i-esima, righe aggiuntive se gli atti superano le proposte. Da confrontare con la specifica CSV ufficiale prima di implementare; codifica (UTF-8 vs Windows-1252) da verificare.
4. ~~Ambito C1/C2~~ **Deciso (Marco): solo C1**, nessun lavoro su C2. Il binding `schema_pubblicazione` va dichiarato sulla pagina C1 "Pianificazione e governo del territorio".

## 5. Test

- Unit: `tests/test_art39_serializer.php` (variante completa, senza file, enum non valido, date, un solo/più proposte, atti istruttori assenti), validazione contro lo schema reale con l'esempio ANAC.
- Locale: installare le classi con `ocinstall`, creare 2 varianti complete con documenti reali (verificare anche che il form impedisca di salvarne una incompleta), lanciare `anac_export.php`, validare il JSON su https://www.jsonschemavalidator.net/ (lo usano i colleghi non tecnici) e controllare i CSV.
- QA (`buglianoqa`): ripercorrere punto per punto la checklist della issue riscritta, locale e QA prima di consegnare; installer lanciato col siteaccess corretto, non backend.
- Checklist nuovo schema: solo italiano (niente DE, niente `.ts`/POEditor), solo C1, export testato in locale.

## 6. Ordine di lavoro

1. Chiudere §4: restano 1 (conferma del dataset) e 3 (CSV varianti). La 2 e la 4 (solo C1) sono decise.
2. Installer: classi `urban_variant`/`urban_proposal` + classextra + cartelle + ruolo + opzioni binding.
3. `openpa_bootstrapitalia`: serializer, fixture schema, registrazione, banner errori, tabella live, traduzioni.
4. Test locali, poi QA.
5. Riscrivere la issue cms#531 su questo piano.
