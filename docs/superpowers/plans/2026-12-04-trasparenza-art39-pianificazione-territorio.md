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

Decisioni prese con Marco (2026-12-04):

1. **Modello ibrido per le varianti**: un CT `urban_variant` con campi propri per i dati scalari e relazioni ai `document` esistenti per i file; **un solo** CT figlio `urban_proposal` (le proposte hanno dati strutturati propri). Niente classi figlie per adozione/avviso/approvazione/atto istruttorio (scartata l'ipotesi "un CT per blocco": 6 classi, più clic, più manutenzione sui ~600 enti).
2. **`attiDiGoverno`: niente nuovo `document_type`** (sono delibere, e `document_type` ammette un solo valore) e niente tag sull'argomento "Pianificazione del territorio" (tema, non tipo). **Punto aperto**, vedi §4.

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

**`urban_variant` — Variante urbanistica**

| Identificatore | Tipo | Note |
|---|---|---|
| `title` | ezstring | nome interno/titolo (anche `contentobject_name`) |
| `act_type` | ezstring | `tipoAtto` (es. "Delibera") |
| `subject` | eztext | `oggetto` |
| `adoption_number` | ezstring | `deliberaAdozione.numero` |
| `adoption_date` | ezdate | `deliberaAdozione.dataApprovazione` |
| `adoption_document` | ezobjectrelationlist → `document` (max 1) | url da `DocumentFileResolver` |
| `notice_document` | ezobjectrelationlist → `document` (max 1) | `avviso.urlDocumento` |
| `submission_mode` | ezselection (3 opzioni, id 0-2) | `avviso.modalita` |
| `submission_deadline` | ezdate | `avviso.termine` |
| `proposals` | ezobjectrelationlist → `urban_proposal` (N) | default placement: cartella "Proposte di trasformazione urbanistica" |
| `approval_reason` | eztext | `deliberaApprovazione.motivazione` |
| `approval_document` | ezobjectrelationlist → `document` (max 1) | |
| `preparatory_acts` | ezobjectrelationlist → `document` (N) | `tipoAtto` = nome del `document_type`, `oggetto` = nome del documento |

Modellato sul pattern già in uso: `itinerary` → `itinerary_stage` (`ezobjectrelationlist` con `default_placement` su cartella dedicata + `class_constraint_list`). `MaxRelations[...]` in `openpa.ini` come per art.35.

**Campi `is_required` nel form**, in linea con lo schema: `act_type`, `subject`, `adoption_number`, `adoption_date`, `adoption_document`, `notice_document`, `submission_mode`, `submission_deadline`, `proposals` (almeno 1), `approval_reason`, `approval_document`. `preparatory_acts` facoltativo. La variante si crea solo a procedimento concluso, con tutti i documenti già sul sito: così non esistono varianti che l'export scarterebbe. All'export resta solo il controllo sugli errori veri (documento collegato senza file), come `validateProcedimento()` di art.35. I procedimenti ancora in corso si pubblicano come normali `document`: da scrivere nella guida alla compilazione della pagina.

**`urban_proposal` — Proposta di trasformazione urbanistica**: `title`, `proponent` (ezselection: Privato cittadino/Società/Impresa — etichetta con accento, il serializer mappa su `Societa`), `subject` (eztext), `document` (relazione a `document`, max 1).

Per ogni classe: `classextra` (`attribute_group`, `sort::<gruppo>`, `table_view.show`, `show_link`, `show_label`) con gruppi tipo "Dati generali", "Adozione", "Avviso e proposte", "Approvazione", "Atti istruttori"; nomi IT/DE/EN.

### 2.2 Contenuti, permessi, binding

- Cartelle di appoggio (`contents/`): "Varianti urbanistiche" e "Proposte di trasformazione urbanistica", `lock: true`.
- Ruolo editor dedicato `Editor-Urbanistica` (stesso schema di `Editor-Itinerari`: permessi create/edit/remove sulle due classi; **attenzione**: i ruoli installer riscrivono le policy, verificare di non azzerare quelle esistenti).
- `pagina_trasparenza.schema_pubblicazione`: nuove opzioni **42 `art.39-piani`**, **43 `art.39-varianti`**, **44 `art.39`** (JSON unico, come `art.35` = 40). 36-41 sono occupati da art.35/art.42.
- Pagina "Pianificazione e governo del territorio": **non** modificare `remoteId 47b6cf9a…` (contenuto già pubblicato negli enti); aggiungere il binding via `--update` di un'estensione del contenuto, solo ai tenant che aderiscono (**non adesione**: binding facoltativo, come art.32, l'export si ancora al nodo del dataset).
- Bump versione del modulo: **solo su richiesta di Marco**.

## 3. Repo `openpa_bootstrapitalia`

### 3.1 Export (`classes/anac/`)

- `Serializer/Art39Serializer.php` con `publishArt39()`:
  - `attiDiGoverno`: sorgente da decidere (§4.1).
  - `variantiUrbanistiche`: lettura via Solr per classe `urban_variant` (stesso approccio di `Art31Serializer::fetchDocumentsByKeys()`: query mirata, non scan PHP; `dataMap` solo sugli oggetti trovati). Mappatura enum: `submission_mode` e `proponent` → valori schema.
  - `urlDocumento`: `DocumentFileResolver::resolveUrl()` (file o `attachments`); documento senza file ⇒ errore bloccante esplicito (messaggio con link all'oggetto), niente URL inventati.
  - Date: `gg/mm/aaaa`.
  - Validazione: `JsonSchemaValidator` con fixture locale `classes/anac/schema/art.39-v1.0.schema.json` (+ commons già presente). Test ANAC reali (`example.json`) come caso positivo.
- Output: JSON `art.39-YYYYMMDD-YYYYMMDD.json`; CSV `art.39-piani-…csv` e `art.39-varianti-…csv` (formato righe in §4.3).
- `ExportPublisher`/`SchemaPubblicazioneLookup`: registrare i tre schema (`art.39-piani`, `art.39-varianti`, `art.39`), `HideExportIfEmpty` (niente file se non ci sono dati), `ExportErrorTracker` per il banner errori (solo errori veri, es. documento collegato senza file).
- Cron `anac_export.php`: nessuna modifica attesa oltre alla registrazione.

### 3.2 Tabella live in pagina

`PagePianificazioneProvider` registrato in `LiveRenderingRegistry`, due tabelle (atti di governo, varianti) con le stesse colonne dell'export; la tabella dichiarativa resta come fallback.

### 3.3 Import

**Fuori scopo v1.** Le varianti sono contenuti relazionali (documenti, proposte): l'import sicuro CSV (`occsvimport`, `[SafeImport]`) non copre le relazioni a oggetti. Da rivalutare solo per `attiDiGoverno` se si sceglie un'opzione tabellare.

### 3.4 Traduzioni

Nuove stringhe con IT+DE (e EN dove già presente); file `.ts` + push/pull POEditor.

## 4. Decisioni aperte

1. **Sorgente di `attiDiGoverno` (punto aperto, Marco: "tienilo come punto aperto")**. Vincoli: sono delibere già esistenti come `document`; `document_type` è uno solo; né un tag di tipo né l'argomento sono accettati. Opzioni rimaste:
   - **A. CT "Atto di governo del territorio"** (proposta): piccolo CT con relazione a un `document` (max 1) + tipo atto (selezione: piano territoriale, piano di coordinamento, piano paesistico, strumento urbanistico generale, strumento attuativo, variante, altro) + oggetto + data approvazione definitiva. Non tocca `document`, riusa le delibere già caricate, coerente con le varianti. Costo: una classe in più e un gesto in più per il redattore.
   - **B. Attributo sul `document`** (flag + tipo): zero oggetti nuovi ma cambia il form di tutti i documenti di ~600 enti (UX, manuali, formazione): sconsigliata dal vincolo di continuità.
   - **C. Dataset tabellare con link** (proposta di Marco, stile art.4-bis / Corte dei conti): dataset reale (`opendatadataset`, remote_id dedicato, es. `atti_governo_territorio`) nella pagina "Pianificazione e governo del territorio", con colonne `tipo_atto`, `oggetto`, `data_approvazione`, `documento` (link). Nessuna nuova classe e nessun CT: si riusa il meccanismo dataset già in produzione (serializer sul modello di `Art4BisSerializer`, contenuto dataset nel modulo installer come `Corte-dei-conti-Dataset.yml`, `HideExportIfEmpty` se vuoto).
     - Pro: zero classi nuove, nessun impatto su `document`, import massivo da Google Sheet già disponibile (import sicuro CSV, `[SafeImport]`, `EnabledClasses`) per caricare in blocco i piani storici; coerente con il CSV `art.39-piani` ANAC, che è già una tabella a 4 colonne.
     - Contro: il documento è solo linkato (URL), non una relazione a `document`: se la delibera esiste già sul sito il redattore ne incolla l'indirizzo a mano e, se il documento cambia posizione, il link non si aggiorna. `tipo_atto` è testo libero (o vocabolario controllato da definire).
     - Da definire se si sceglie questa strada: vocabolario di `tipo_atto`, formato data (`gg/mm/aaaa`), validazione URL assoluto https, id binding 42 `art.39-piani`.
2. ~~Varianti non ancora approvate~~ **Deciso (Marco)**: non si inseriscono. Campi obbligatori nel form (§2.1), nessuno stato "in corso", nessuna logica di esclusione nel banner errori.
3. **Forma righe del CSV varianti**: proposta, una riga per proposta con i dati della variante ripetuti; l'`atto ulteriore` i-esimo sulla riga i-esima, righe aggiuntive se gli atti superano le proposte. Da confrontare con la specifica CSV ufficiale prima di implementare; codifica (UTF-8 vs Windows-1252) da verificare.
4. **Ambito C1/C2**: proposta come art.35, nessun gate sul tipo di pagina, decide il binding reale su `schema_pubblicazione`.

## 5. Test

- Unit: `tests/test_art39_serializer.php` (variante completa, senza file, enum non valido, date, un solo/più proposte, atti istruttori assenti), validazione contro lo schema reale con l'esempio ANAC.
- Locale: installare le classi con `ocinstall`, creare 2 varianti complete con documenti reali (verificare anche che il form impedisca di salvarne una incompleta), lanciare `anac_export.php`, validare il JSON su https://www.jsonschemavalidator.net/ (lo usano i colleghi non tecnici) e controllare i CSV.
- QA (`buglianoqa`): ripercorrere punto per punto la checklist della issue riscritta, locale e QA prima di consegnare; installer lanciato col siteaccess corretto, non backend.
- Checklist nuovo schema: IT+DE, traduzioni `.ts` + POEditor, export testato in locale.

## 6. Ordine di lavoro

1. Chiudere §4 (almeno 2 e 3; 1 anche dopo, v1 può partire dalle sole varianti).
2. Installer: classi `urban_variant`/`urban_proposal` + classextra + cartelle + ruolo + opzioni binding.
3. `openpa_bootstrapitalia`: serializer, fixture schema, registrazione, banner errori, tabella live, traduzioni.
4. Test locali, poi QA.
5. Riscrivere la issue cms#531 su questo piano.
