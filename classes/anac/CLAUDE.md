# Export ANAC (namespace `OpenPABootstrapItalia\Anac`)

Sistema per produrre export CSV/JSON conformi agli schemi ANAC per la sezione
Amministrazione Trasparente (Guida Online ANAC, `guida-servizi.anticorruzione.it`),
a partire dai contenuti già pubblicati sul sito. Nasce dalle issue GitLab
opencity-labs/sito-istituzionale/cms#475 (art. 4-bis, "Dati sui pagamenti"),
#477 (art. 31), #478 (art. 13), con requisiti trasversali di naming/versionamento
in #479. Vedi anche `installer/modules/trasparenza-c1/CLAUDE.md` per la parte
di content model/binding schema↔pagina.


## Regole uniformi di pubblicazione (2026-12-23)

Valgono per tutti gli schemi e prevalgono su quanto scritto nelle sezioni successive, che in parte descrivono
il comportamento precedente (`HideExportIfEmpty`, CSV di sola intestazione, validazione nei serializer).

- **Mai CSV di sola intestazione** (`ExportPublisher`): resta pubblicato l'ultimo file con dati, `-latest` compreso.
- **Ogni JSON e' validato** in `ExportPublisher` prima di scrivere qualunque file (`AnacSchema::validate()`);
  i serializer non validano piu'. Un identificativo senza schema non puo' produrre JSON. Se il JSON non e'
  valido non si scrive neanche il CSV della stessa pubblicazione.
- **URL degli schemi** in `openpa.ini [Trasparenza] AnacSchemaUrl[]`; il file con lo stesso nome deve essere in
  `schema/` (senza BOM, si valida senza rete). La libreria e' draft-04: `const` viene tradotto in `enum`.
- **`HideExportIfEmpty` non esiste piu'**: la pagina mostra l'ultimo file pubblicato.
- **Dataset nascosto**: in pagina sparisce il file corrente, restano le versioni precedenti.
- **Riga incompleta o scritta male** (art.26-27, art.36, uffici di art.13): esclusa da CSV e JSON (art.13: solo dal
  JSON) e segnalata nel banner. Il controllo e' `AnacSchema::rowProblem()` sulla definizione dello schema ANAC,
  non regole scritte a mano. Un anno mancante in art.26-27 non e' piu' ammesso. Altrove (es. art.35, art.4-bis)
  un valore errato blocca ancora il file intero.

## Fonte di verità: gli schemi JSON sono scaricabili direttamente

La guida online ANAC pubblica i JSON Schema reali, scaricabili direttamente
via HTTP (non serve un browser, `curl` basta), a un path prevedibile:

```
https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/<schema>-v1.0.schema.json
https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/commons-v1.0.schema.json
```

dove `<schema>` è `art.4-bis`, `art.13`, `art.31`, ecc. `commons-v1.0.schema.json`
contiene le definizioni condivise (`Intestazione`, `Amministrazione`, `Data`,
`Url`, `Importo`, `Riferimenti`, ecc.) referenziate da tutti gli schemi
specifici. **Usare questi file, non riassunti della pagina guida**
(`guida-servizi.anticorruzione.it/it/help/...`) per vocabolari/enum/campi
obbligatori: un riassunto impreciso della pagina guida può introdurre errori
(vedi sotto, vocabolario di categoria per art. 4-bis) che il file schema
avrebbe evitato.

**Stato**: art. 4-bis completo (cron incluso). Art. 13 (#478), profili
**C1 e C2**: `art.13-as`/`art.13-op`/`art.13-oa`/`art.13-pa` (C1) e
`art.13-as`/`art.13-oa`/`art.13-se` (C2), più `art.13-org` (organigramma,
CSV standalone + campo nel JSON, solo C1) e `art.13-rif` (riferimenti e
contatti, solo CSV, C1 e C2) scritti e collegati al cron, la tipologia si
deriva dal binding reale (vedi "SchemaPubblicazioneLookup" sotto). Art. 31 (#477), profili **C1 e C2**: `art.31-oiv`
(Organismi indipendenti di valutazione), `art.31-or` (Organi di revisione),
`art.31-cc` (Corte dei conti), ciascuno con CSV+JSON indipendenti scritti e
collegati al cron (nessun JSON "file unico" condiviso, abbandonato il
2026-10-21 - vedi sotto) - nessun fork di codice per tipologia qui, solo la
pagina che ciascuno schema usa cambia. Meccanismo di pubblicazione URL generico, condiviso da
tutti gli schemi, esteso per supportare anche schemi a file singolo (vedi
"ExportPublisher — publishSingle()/publishWithDates()" sotto) e per lo
storico versioni (#479, vedi "ExportPublisher — storico versioni e
discoverability" sotto). Art. 20 (#486, ad adesione volontaria, **solo
C1**): `art.20-premi`/`art.20` (co.1, Ammontare complessivo dei premi) e
`art.20-dirig`/`art.20-non-dirig`/`art.20-c2` (co.2, Dati relativi ai
premi), scritti e collegati al cron (`Art20Serializer`, vedi sezione
dedicata sotto). Binding pagina↔schema formalizzato (vedi
"SchemaPubblicazioneLookup" sotto): il cron non ha remote_id ANAC-specifici
hardcoded (a parte i due schemi ancorati a un dataset), e una UI di
download+storico è live su `pagina_trasparenza.tpl`.

## Architettura

```
classes/
  SchemaPubblicazioneLookup.php        globale (non nel namespace Anac):
                                        binding pagina<->schema ANAC, letto
                                        sia dal cron sia dal template
  services/content_trasparenza.php     service esistente (openpa.ini
                                        [Services]) esteso con
                                        anac_exports/has_anac_exports
  anac/
    ExportPublisher.php              generico, per tutti gli schemi: scrive su
                                      cluster storage + espone url pubblico
                                      + storico versioni (#479)
    IntestazioneProvider.php         blocco "intestazione" comune a tutti gli
                                      schemi (codice fiscale + denominazione ente)
    MissingCodiceFiscaleException.php
    InvalidVocabolarioException.php
    Serializer/
      Art4BisSerializer.php          art. 4-bis (Dati sui pagamenti) - completo
      Art13Serializer.php            art. 13 (Organizzazione)
      Art31Serializer.php            art. 31 (Controlli e rilievi)
modules/anac_export/
  module.php                       registra la view "file"
  file.php                         streama il file dal cluster storage
design/bootstrapitalia2/templates/openpa/full/
  pagina_trasparenza.tpl           include il blocco download+storico se
                                    $trasparenza.has_anac_exports
  parts/amministrazione_trasparente/anac_export.tpl  il blocco stesso
```

### `ExportPublisher` — versionamento e pubblicazione (comune a tutti gli schemi)

Per ogni schema (`$schemaIdentifier`, es. `art.4-bis`):

1. Calcola l'hash del solo CSV (non del JSON — vedi sotto perché). Se
   identico all'ultima pubblicazione, non fa nulla (tracking già a posto,
   nessuna riscrittura inutile, date invariate).
2. **Una pubblicazione avviene al massimo una volta al giorno**: se il
   tracking dice che oggi è già stato pubblicato (`dataUltimaModifica ==
   oggi`), un ulteriore cambiamento rilevato nello stesso giorno non genera
   una nuova pubblicazione — viene colto dalla prossima esecuzione, il
   giorno dopo (vedi "Immutabilità e -latest" sotto per il perché).
3. Altrimenti risolve `dataUltimaModifica = oggi` e `dataPrimaPubblicazione`
   (invariata se già pubblicato in passato, oggi se prima pubblicazione),
   POI chiede al chiamante di costruire il JSON finale con quelle date (vedi
   "Perché il JSON si costruisce con una callback" sotto), poi scrive
   insieme, stesso contenuto, su cluster storage (`eZClusterFileHandler`, NON
   filesystem diretto — necessario perché in produzione SaaS si usa quasi
   certamente `--embed-dfs-schema`, cluster DB/S3, non disco locale):
   - `{schema}-{dataPrimaPubblicazione}-{dataUltimaModifica}.csv`
   - `{schema}-{dataPrimaPubblicazione}-{dataUltimaModifica}.json`
   - `{schema}-latest.csv` (stesso contenuto del file datato appena scritto)
   - `{schema}-latest.json` (idem)
4. Traccia lo stato in `eZSiteData` (`anac_export_<schema>`, JSON: dataHash,
   dataPrimaPubblicazione, dataUltimaModifica, pathCsv, pathJson) — stesso
   pattern già usato dall'installer per il version-tracking dei moduli.
5. Pubblica un url pubblico per ogni file scritto via `eZURLAliasML::storePath()`
   (vedi sotto).

Trigger: **non** `post_publish`. Un dataset (classe `dataset`, datatype
`opendatadataset`/`csv_resource`) può cambiare contenuto senza mai passare da
`onPublish()` di una versione (l'inserimento riga nel dataset è un INSERT
diretto in tabella, non un publish). Il chiamante di `publish()` deve quindi
essere un cron periodico che rigenera ogni schema attivo confrontando
l'hash — non un webhook/trigger sull'evento di pubblicazione contenuto.

#### Perché il JSON si costruisce con una callback, non una stringa già pronta

`publish($csv, callable $jsonBuilder)`, non `publish($csv, $json)`. Se il
chiamante serializzasse il JSON PRIMA di chiamare `publish()`, dovrebbe già
conoscere `dataUltimaModifica` — ma quel valore dipende dal confronto che
`publish()` fa internamente ("il dato è cambiato rispetto a ieri?"). Se il
chiamante mettesse sempre "oggi" a priori, il JSON cambierebbe ad ogni
esecuzione del cron anche quando il dato è identico (perché la data
cambia comunque), quindi l'hash del JSON cambierebbe sempre, e
`dataUltimaModifica` si aggiornerebbe ad ogni run — violando il requisito
ANAC che deve aggiornarsi solo quando il dato cambia davvero. Per questo
l'hash è calcolato solo sul CSV (che non contiene mai le date), e il JSON si
costruisce tramite callback **dopo** che `publish()` ha già deciso le date
giuste. Vale solo per il JSON: il CSV non ha questo problema perché non
incorpora `intestazione` con le date.

A hash invariato il JSON può comunque venire diverso (regole di serializzazione
nuove, `AnacSchemaUrl`, dati dell'ente): `isPublishedJsonOutdated()` lo rigenera
con le date della pubblicazione corrente e lo confronta byte per byte con quello
online; se differisce si ripubblica la coppia CSV+JSON. Il builder JSON deve
quindi essere deterministico, altrimenti si riscrive ogni giorno. Un JSON che il
serializer non produce più non conta: resta l'ultimo pubblicato.

#### Immutabilità e "-latest"

Il cron (`[CronjobPart-changesection]`) gira più volte al giorno (1:00 e
15:00). Se `publish()` pubblicasse ad ogni cambiamento rilevato senza
limiti, un secondo cambiamento nello stesso giorno sovrascriverebbe
silenziosamente un url datato già pubblicato e potenzialmente già
scaricato/citato da qualcuno — il naming a due date esiste apposta per
garantire che un url, una volta pubblicato, non cambi mai più.

`-latest` è un **alias sempre puntato all'ultima versione pubblicata**, non
un mirror indipendente in tempo reale: deve restare sincronizzato col file
datato, altrimenti i due potrebbero divergere (dato più recente in
`-latest`, dato meno recente nel file datato di quel giorno) — due fonti di
verità diverse per "lo stato attuale".

Per questo una pubblicazione avviene al massimo una volta al giorno (vedi
punto 2 sopra): quando succede, datato e `-latest` si scrivono insieme,
stesso contenuto, nello stesso momento — non possono mai divergere per
costruzione, perché non esiste un percorso di codice che aggiorni l'uno
senza l'altro. Un secondo cambiamento nello stesso giorno non viene
pubblicato affatto (né datato né `-latest`): resta quello di stamattina
finché il giorno dopo non arriva una nuova pubblicazione con lo stato
cumulativo.

#### Latenza: quando un redattore vede il proprio dato pubblicato

`[CronjobPart-changesection]` gira alle **1:00 e alle 15:00**. Punto
importante da non fraintendere (non è "il dato del giorno non finisce mai
nel file di quel giorno" — è più sottile):

- **La guardia "una pubblicazione al massimo al giorno" (vedi sopra) dipende
  da se quel giorno ha GIÀ avuto una pubblicazione, non dall'orario
  dell'edit.** Un redattore che modifica il dataset a mezzogiorno, se quel
  giorno non è ancora stata fatta nessuna pubblicazione (es. il run
  dell'1:00 non aveva trovato nulla di cambiato), viene tranquillamente
  catturato dal run delle 15:00 e finisce nel file datato di **oggi**.
- Il caso che resta davvero scoperto fino al giorno dopo è un **secondo
  cambiamento nello stesso giorno DOPO che una pubblicazione è già
  avvenuta** (es. qualcosa cambia già all'1:00 e viene pubblicato, poi il
  redattore modifica di nuovo a mezzogiorno) — quel secondo cambiamento non
  compare da nessuna parte (né datato né `-latest`) fino al run dell'1:00
  del giorno successivo.
- Una modifica fatta **dopo il run delle 15:00** (es. alle 18:00) viene vista
  solo al run dell'1:00 del giorno dopo, e finisce quindi nel file datato di
  **domani**, non di oggi — anche se per il redattore "l'ha fatto oggi". La
  data nel nome del file riflette **quando il cron se ne accorge**, non
  quando il dato è stato effettivamente scritto.
- Latenza massima nel caso peggiore: circa mezza giornata (dal run delle
  15:00 al run dell'1:00 del giorno dopo, se il cambiamento arriva subito
  dopo le 15:00) o un giorno intero (se cade nel caso del secondo punto).
  Non eliminabile aumentando la frequenza del cron, per via del vincolo
  "una pubblicazione al massimo al giorno" richiesto dalla granularità delle
  date ANAC (YYYYMMDD, non un timestamp) — un cron più frequente
  ridurrebbe solo la finestra di rilevazione del PRIMO cambiamento del
  giorno, non risolverebbe il caso del secondo cambiamento stesso giorno.
  L'unica soluzione strutturale sarebbe un trigger event-driven invece di un
  cron periodico, ma i dataset non passano da `post_publish` (vedi sopra) —
  richiederebbe agganciarsi a un altro punto del ciclo di vita
  (`OpendataDatasetSearchableRepository`/l'insert diretto in tabella), non
  ancora esplorato.

#### Schemi a file singolo: `publishSingle()` e `publishWithDates()`

`publish($csv, $jsonBuilder)` assume sempre una coppia CSV+JSON sotto lo
stesso `$schemaIdentifier` (il caso di art. 4-bis). Art. 13 non ci sta:
`art.13-as`/`art.13-op` sono CSV a se stanti senza un JSON gemello, e il
JSON è un "file unico" (`art.13-pa`) con un identificativo proprio che copre
insieme ambito soggettivo + organi. Due metodi aggiuntivi, stesso nucleo
condiviso (`resolveAndPublish()`, hash + "una pubblicazione al massimo al
giorno" invariati):

- `publishSingle($content, $extension)` — per un file il cui contenuto NON
  incorpora le date (es. `art.13-as`/`art.13-op`: pure righe di dato, hash
  diretto sul contenuto).
- `publishWithDates($dataHashSource, callable $contentBuilder, $extension)` —
  per un file singolo il cui contenuto DIPENDE dalle date risolte (es.
  `art.13-pa`, che ha comunque un blocco `intestazione` con le date, stesso
  problema di `publish()` ma senza un CSV gemello su cui calcolare l'hash):
  il chiamante passa a parte una rappresentazione del solo dato, senza date
  (per art.13-pa: `json_encode($organi)`, lo stesso array già passato a
  `Art13Serializer::toJson()`/`toCsvOrganiUffici()` per evitare di
  ricalcolarlo tre volte nello stesso cron).

### Node id da passare a `ExportPublisher`: NON la radice dell'alberatura

Il secondo parametro del costruttore (`$rootNodeId`) è il nodo della
**pagina/oggetto specifico dello schema**, non la radice di "Amministrazione
Trasparente" o "Società trasparente" - vale per ogni schema, mai un'eccezione.
(Corrisponde al pattern richiesto da ANAC in #479:
`<alberatura>/art.<N>[-suffisso]-YYYYMMDD-YYYYMMDD.<ext>` + alias
`-latest.<ext>`, dove `<alberatura>` è il path reale della pagina che mostra
quel dato, non un prefisso fisso per tutto il sito.)

**Da dove viene quel nodo**, per ciascuno schema (vedi
`SchemaPubblicazioneLookup` sotto per il meccanismo):

- **Schemi ancorati a `pagina_trasparenza`** (`art.13-as/op/pa`,
  `art.31-oiv/or`, `art.31`): il nodo si risolve leggendo l'attributo
  `schema_pubblicazione` sulle pagine reali - `SchemaPubblicazioneLookup::fetchAllBindings()`.
  Nessun remote_id ANAC-specifico hardcoded nel cron.
- **Schemi ancorati a un `dataset`** (`art.4-bis`, `art.31-cc`): il dato
  sorgente viene sempre letto dall'oggetto `dataset` per remote_id fisso
  (`dati_sui_pagamenti`, `corte_dei_conti` - la classe `dataset` non ha
  `schema_pubblicazione`, quel dato non cambia), ma il **nodo passato a
  `ExportPublisher` preferisce la pagina di trasparenza reale** quando
  esiste un binding (`$schemaBindings['art.4-bis']`/`['art.31-cc']`, popolato
  da `patch_content` in `trasparenza-c1`), con fallback al nodo del dataset
  stesso solo se quel binding manca (tenant più vecchi, vedi
  `hasAnyAnacExportActive()`). Senza questo fallback alla pagina reale,
  l'url pubblico di art.4-bis finirebbe sotto il nodo tecnico del dataset
  (es. `Amministrazione/Documenti-e-dati/Dataset/Dati-sui-pagamenti/`, non
  visibile nell'albero di trasparenza) invece che sotto la pagina che il
  cittadino vede davvero (es.
  `Amministrazione-Trasparente/Pagamenti-dell-amministrazione/Dati-sui-pagamenti/`)
  — per questo il nodo della pagina ha sempre la precedenza quando il
  binding esiste.

**Corte dei conti, stesso principio**: esistono DUE oggetti concettualmente
"Corte dei conti" - la pagina di trasparenza (classe `pagina_trasparenza`,
dichiara `schema_pubblicazione: [art.31-cc]`, sta sotto "Controlli e rilievi
sull'amministrazione") e il dataset con le righe CSV grezze (classe
`dataset`, remote_id `corte_dei_conti`, sta sotto "Documenti e dati"). Per
lo stesso motivo di cui sopra, il file `art.31-cc` è ancorato al nodo della
**pagina** quando il binding esiste (il caso normale su un sito con
`trasparenza-c1` aggiornato), non al dataset.

**Nessun JSON "file unico" condiviso tra le tre sottosezioni**: un progetto
in tal senso (`art.31`, ospitato sotto "Controlli e rilievi
sull'amministrazione", il genitore reale di tutte e tre le pagine) è stato
abbandonato il 2026-10-21 - la guida online ANAC pubblica tre file di
esempio JSON separati, uno per sottosezione, con solo la propria chiave
valorizzata: un unico JSON con tutte e tre insieme non è conforme (vedi
`Art31Serializer`, docblock di classe). Ogni sottosezione pubblica il
proprio CSV+JSON indipendente, stesso identificativo (`art.31-oiv`,
`art.31-or`, `art.31-cc`).

Vedi `installer/modules/trasparenza-c1/CLAUDE.md` per la tabella di binding
completa schema↔remote_id.

### `SchemaPubblicazioneLookup` — binding pagina↔schema, un solo posto

Il cron non ha i remote_id delle pagine ANAC (OIV, Organi di revisione,
Controlli e rilievi) scritti a mano dentro `anac_export.php` - legge invece
l'attributo `schema_pubblicazione` già presente su `pagina_trasparenza`
(ezselection multi-valore, categoria `hidden`, non modificabile dal
redattore), pensato esattamente per questo scopo.

`SchemaPubblicazioneLookup` (globale, non nel namespace `Anac` - concetto
trasversale, non specifico dell'export) legge quell'attributo:

- `fetchAllBindings()`: UN solo scan della classe `pagina_trasparenza` (non
  uno scan per schema), restituisce `schemaIdentifier => eZContentObject`.
  Usato dal cron (`anac_export.php`) e condiviso tra `publishArt13()`/
  `publishArt31()` nella stessa esecuzione. Se due pagine dichiarano lo
  stesso schema (solo possibile se un ente ha sia `trasparenza-c1` sia
  `trasparenza-c2` installati contemporaneamente, mai il caso in produzione)
  vince l'ultima trovata nello scan, ma logga un warning invece di
  sovrascrivere in silenzio.
- `schemasForObject($object)`: dato un oggetto, quali schemi dichiara di
  esporre. Usato dal template (`content_trasparenza.php`, vedi sotto) per "a
  quale schema corrisponde LA PAGINA CHE STO RENDERIZZANDO".

Le opzioni dell'ezselection (`installer/modules/trasparenza/classes/pagina_trasparenza.yml`,
`schema_pubblicazione.data_text5`) coprono, oltre ai suffissi CSV originari,
anche gli id 9/10/11 (`art.13-pa`, `art.13-se`, `art.31` - i JSON "file
unico") - `SchemaPubblicazioneLookup::OPTION_IDS` **deve restare
sincronizzato** con quegli id, non c'è verifica automatica.

**Popolato in `trasparenza-c1/installer.yml`** tramite `patch_content` sulle
pagine esistenti. `art.13-as` è sulla stessa pagina di `art.13-op`/`art.13-pa`
("Articolazione degli uffici"), non su "Titolari di incarichi politici"
(che sarebbe la scelta semanticamente più intuitiva): il cron pubblica
tutti e tre sotto quel nodo con un solo `$rootNodeId` condiviso in
`publishArt13()`, e spostare `art.13-as` su un'altra pagina cambierebbe
l'url di un export già pubblicato, interrompendone la continuità.
**Il comportamento già in produzione è la fonte di verità per "dove sta
oggi" uno schema** - non va spostato in base a un ragionamento a posteriori
su dove "dovrebbe" stare semanticamente.

**Usato anche per `art.4-bis`/`art.31-cc`, ma solo come preferenza per
l'ancoraggio url** (vedi "Node id da passare a ExportPublisher" sopra) - il
dato sorgente di questi due schemi resta letto dall'oggetto `dataset` per
remote_id fisso, `SchemaPubblicazioneLookup` non c'entra con quello.

**Gotcha**: `eZSelectionType::fromString('')` è un **no-op**
(`if ($string == '') return true;`, non svuota `data_text`) - per azzerare
un `ezselection` multi-valore serve `$attr->setAttribute('data_text', '');
$attr->store();` direttamente, non `fromString('')`. Diverso da `eZTags`,
dove `fromString('')` invece funziona (usato per azzerare il tag
`document_type` nei test di `Art31Serializer`).

### `ExportPublisher` — storico versioni e discoverability (#479)

Issue #479, punto "discoverability": conservare le versioni passate non
basta se sono raggiungibili solo indovinando le date nell'url - serve un
elenco. `getVersions()`/`getLatestUrls()` lo forniscono, ma leggono soltanto
dal tracking già salvato - **non ricalcolano l'url a lettura**, e questo è
deliberato, non solo un'ottimizzazione.

**Perché non ricalcolare l'url a lettura**: farlo richiederebbe conoscere il
nodo che ha originariamente pubblicato quello schema - ma un lettore (un
template, su una pagina qualunque) non lo sa in generale. Vale anche
considerando l'ancoraggio di `art.4-bis`/`art.31-cc` (vedi "Node id da
passare a ExportPublisher" sopra): quale nodo sia stato usato dipende dal
binding `schema_pubblicazione` presente AL MOMENTO della pubblicazione (pagina
se il binding esisteva, dataset come fallback altrimenti) - un lettore che
provasse a ricalcolare oggi userebbe il binding corrente, che può differire
da quello in vigore quando il file è stato scritto (es. un tenant che ha
appena aggiunto il binding: i file già pubblicati restano ancorati al nodo
del dataset finché il dato non cambia di nuovo, il ricalcolo darebbe un url
sbagliato per quelli).

**Soluzione**: `resolveAndPublish()` risolve e salva `urlCsv`/`urlJson`
(versione corrente, datata) e `urlLatestCsv`/`urlLatestJson` (alias `-latest`)
DENTRO il tracking stesso, nel momento in cui scrive i file - quando
`$this->rootNodeId` è ancora quello giusto (passato dal chiamante, cioè dal
cron). Ogni voce di `history` porta con sé i propri url già risolti allo
stesso modo. Un lettore fa quindi solo `new ExportPublisher($schemaIdentifier)`
(senza `$rootNodeId` - non serve per leggere) e `getVersions()`/`getLatestUrls()`;
non deve mai sapere quale nodo ha pubblicato quello schema.

**Migrazione dei tracking pre-esistenti**: i tracking scritti prima
dell'introduzione di questo meccanismo non hanno `urlCsv`/`urlLatestCsv` - e
senza un intervento non li avrebbero mai, perché il confronto hash in
`resolveAndPublish()` fa uscire prima di raggiungere il codice che li scrive,
finché il dato non cambia davvero (potenzialmente mai, per uno schema
stabile, su nessuno dei ~600 tenant). **Fix**: `backfillUrlsIfMissing()`
viene chiamato su ENTRAMBI i percorsi di uscita anticipata di
`resolveAndPublish()` (hash invariato, o già pubblicato oggi) - se manca
l'url per un formato che però ha già un `pathCsv`/`pathJson` (= è stato
scritto), lo calcola e lo salva, senza toccare date/hash/history (non è una
nuova pubblicazione). Un tracking scritto prima del fix acquisisce gli url
mancanti alla prima esecuzione successiva del cron a dato invariato.

**Una voce di `history` senza url non viene mostrata**: caso limite - una
voce finita in `history` PRIMA dell'introduzione degli url pre-risolti
(quando ancora si teneva solo la data) non ha modo di essere
retroattivamente arricchita con un url (il nodo che l'ha pubblicata
potrebbe non essere più quello corrente). `getVersions()` scarta
silenziosamente queste voci - il file resta comunque sul cluster storage e
raggiungibile se si conosce l'url, solo non compare nell'elenco. Impatto
pratico: sui siti già in produzione, la primissima voce storica (se
esisteva già prima di questo deploy) non comparirà nello storico mostrato in
pagina - tutte le successive sì.

### UI: blocco download + storico su `pagina_trasparenza.tpl`

`content_trasparenza.php` (service esistente, `openpa.ini` `[Services]`,
già usato da `pagina_trasparenza.tpl` per guide/figli/blocchi) espone
`has_anac_exports`/`anac_exports`: legge `SchemaPubblicazioneLookup::schemasForObject()`
sull'oggetto corrente, per ogni schema dichiarato istanzia `ExportPublisher($schema)`
(senza `$rootNodeId`, vedi sopra) e ne legge `getLatestUrls()`/`getVersions()`,
aggiungendo `label` (etichetta leggibile via `SchemaPubblicazioneLookup::labelForSchema()`).
Uno schema dichiarato ma **mai ancora pubblicato** (`getLatestUrls()` vuoto -
cron non ancora passato, o fallito, vedi "Gestione errori" sotto) viene
scartato silenziosamente, non mostrato come blocco vuoto/rotto.

Il template (`parts/amministrazione_trasparente/anac_export.tpl`) mostra **un
solo blocco per pagina** (non uno per schema, anche se la pagina ne dichiara
più di uno), sotto il titolo "Schemi pubblicazione ANAC", posizionato in
fondo al contenuto in `pagina_trasparenza.tpl`, prima del footer data
pubblicazione/modifica. Stile allineato al meccanismo "Open Data" preesistente
(`children_table_fields.tpl`), per restare coerente col resto della pagina:

- Un `<li>` per ogni formato di ogni schema pubblicato: icona `it-file` +
  link `label (FORMATO)` con classi `btn-link btn-xs p-0 text-decoration-underline`
  (senza la classe `btn`: con `btn` Bootstrap stila il link come pulsante,
  perdendo la sottolineatura coerente con gli altri link "Open Data" della
  pagina).
- "Versioni precedenti": link semplice (stesse classi, nessuna icona),
  mostrato solo se almeno uno schema della pagina ha più di una versione
  pubblicata (`count($export.versions)|gt(1)`). Un solo collassabile
  condiviso per pagina (`id="anac-export-versions"`), non uno per schema.
- Storico espanso: una riga per versione, sempre con nome completo dello
  schema + data + link al formato, es. "01/07/2026 — Ambito soggettivo —
  CSV". Gli schemi solo-JSON compaiono nello storico esattamente come i CSV -
  nessuna esclusione per formato.

**Copre anche i due schemi ancorati a un dataset** (`art.4-bis`, `art.31-cc`)
senza bisogno di toccare il template `dataset`: la pagina di trasparenza
gemella di ciascun dataset (es. "Dati sui pagamenti", `pagina_trasparenza`,
oggetto diverso dal dataset "Dati sui pagamenti" vero e proprio) ha anch'essa
`schema_pubblicazione` valorizzato, quindi il blocco compare lì - il dataset
stesso resta senza (nessun bisogno di modificarne il rendering).

Stringhe i18n nel contesto `bootstrapitalia/anac_export`: sorgente inglese in
`SchemaPubblicazioneLookup::LABELS` + `ezpI18n::tr()`/filtro `i18n()` nel
template, traduzioni in `translations/ita-IT/translation.ts`. **Attenzione**:
`php vendor/bin/oci18n -r` può cancellare traduzioni preesistenti non
correlate durante il pull - vedi root `CLAUDE.md`, sezione i18n, prima di
usarlo per aggiungere nuovi term a questo contesto.

I link allo storico sono `<a href>` renderizzati server-side dentro il
collassabile: sono presenti nell'HTML (quindi raggiungibili da un crawler)
anche a pannello chiuso, non solo dopo averlo aperto via JS. Questo è
intenzionale - vedi "Cosa manca", punto sull'indicizzazione.

### Il modulo `anac_export` — perché serve e due comportamenti non ovvi

I file scritti da `ExportPublisher` vivono su `eZSys::cacheDirectory() . '/anac_export'`
(cluster storage). **Non sono raggiungibili staticamente**: nessuna regola
nginx serve `cache/anac_export/...`, tutto cade nel catch-all che passa a
`index.php` come URI di contenuto normale (→ 404). Stesso motivo per cui il
precedente `ocexportas` (estensione separata, pattern simile ma per export
"live") espone i suoi file tramite un modulo eZ dedicato (`/customexport/...`)
che legge da cluster storage e streama — qui si fa lo stesso con un modulo
nuovo.

`eZURLAliasML::storePath()` (l'API nativa con cui eZ Publish genera gli url
puliti dei nodi) supporta un'action `module:<modulo>/<view>/<parametri>` oltre
a `eznode:<id>` — è il meccanismo con cui `ExportPublisher` aggancia un path
pubblico "pulito" (tipo quello di un nodo) a `anac_export/file/<schema>/<filename>`.

**Due comportamenti non ovvi dalla sola lettura del codice:**

1. **I punti nel nome file vengono convertiti in trattini di default.**
   `storePath()` passa ogni segmento di path per `convertToAlias()`, che
   trasforma `.` in `-` (vedi il suo stesso docblock: `'myfile.tpl' =>
   'Myfile-tpl'`). Senza intervenire, `art.4-bis-latest.csv` diventerebbe
   qualcosa come `art-4-bis-latest-csv`, rompendo sia il prefisso
   `art.` sia l'estensione. **Fix**: settare `cleanupElements=false` (7°
   parametro posizionale di `storePath()`).

2. **Un modulo eZ nuovo resta sempre in HTTP 410 (access denied) per
   l'utente anonimo, anche con la policy di ruolo corretta**, se `module.php`
   definisce `$ViewList[...]['functions']` ma NON definisce anche
   `$FunctionList` con la stessa chiave. Causa: `eZUser::hasAccessToView()`
   (kernel/classes/datatypes/ezuser/ezuser.php) usa `$module->attribute('available_functions')`
   (= `$FunctionList`) per sostituire i nomi delle funzioni nell'espressione
   di accesso con `true`/`false`; se la chiave non c'è, la sostituzione non
   avviene, l'espressione risultante non è vuota, e il modulo scrive
   silenziosamente in log "There is a mistake in the functions array data...
   Please check the module.php file" e nega sempre l'accesso — indipendente
   dalla policy sul ruolo. Basta anche un array vuoto:
   `$FunctionList['file'] = array();` risolve. Visibile solo abilitando il
   debug output di eZ (`[DebugSettings]DebugOutput` a `enabled`) e cercando
   "Module start" / "Error" nel report — l'errore non compare nella pagina
   visibile all'utente.

Serve inoltre una policy esplicita sul ruolo Anonymous (`ModuleName:
anac_export, FunctionName: file`, nessuna limitazione) — questi export sono
dati di trasparenza obbligatoriamente pubblici, stesso trattamento già
riservato a `exportas/csv`. Vedi `installer/roles/Anonymous.yml`. Un
utente loggato (es. redattore) non eredita le policy del ruolo Anonymous:
serve la stessa policy anche sui ruoli Editor/Admin di trasparenza, se
devono poter aprire i file dell'export mentre sono autenticati.

### `Art4BisSerializer` — vocabolario controllato

Il campo `categoria_di_spesa`/`tipologia_di_spesa`/`beneficiario` del dataset
sono testo libero lato redattore. Lo schema ANAC richiede invece stringhe
esatte da un vocabolario chiuso — verificato scaricando
`art.4-bis-v1.0.schema.json` (vedi sopra). Se ANAC aggiorna lo schema,
aggiornare le costanti `CATEGORIA_*`/`TIPOLOGIE_PER_CATEGORIA`/
`BENEFICIARI_AMMESSI` in `Art4BisSerializer.php`:

- categoria: **minuscolo** `uscite correnti` / `uscite in conto capitale`
  (`categoria` è un `const` nello schema JSON) — attenzione, un riassunto
  della pagina guida (non il file schema) può suggerire erroneamente la
  forma capitalizzata (`Uscite correnti`); il file schema e l'esempio
  nella issue #475 confermano il minuscolo.
- tipologia: dipende dalla categoria della riga (5 valori ammessi per
  ciascuna categoria, vedi costanti nel file) - attenzione alla dicitura
  esatta `Acquisto di beni e di servizi` (con "di" ripetuto, non "Acquisto
  di beni e servizi").
- beneficiario: `Persona fisica` / `Altro soggetto pubblico e privato` /
  `Soggetto estero`

Il matching è case/spazi-insensitive (il redattore può scrivere "uscite
correnti" minuscolo, viene normalizzato alla stringa canonica), ma se il
valore non corrisponde a nessuna voce ammessa **l'export fallisce
esplicitamente** (`InvalidVocabolarioException`) invece di pubblicare un
valore non conforme — stesso principio già usato per il codice fiscale
mancante/malformato in `IntestazioneProvider` (`MissingCodiceFiscaleException`,
11 cifre numeriche richieste).

**Messaggi d'errore (ticket 32569, 2026-12-21)**: `mapItem()` aggiunge sempre la riga (anno, trimestre, beneficiario) e i messaggi dicono cosa scegliere. Una tipologia valida ma con la categoria sbagliata (es. «Acquisto di beni e di servizi» con «uscite in conto capitale») e' segnalata come tale, con le tipologie ammesse per la categoria della riga. Test: `tests/test_art4bis_vocabolario_messages.php`.

L'importo (`normalizeImporto()`, che delega a `ImportoNormalizer`) viene sempre
riportato al formato ANAC `n.nnn,dd` (punto delle migliaia, virgola decimale,
sempre due decimali), con calcolo sulle stringhe (niente float). Forme
ammesse, dopo aver tolto simbolo euro e spazi (segno meno opzionale):
`1550`, `1550,33`, `1.550,33`, `1.550` / `1.000.000` (solo migliaia, gruppi di
3 cifre), `1550.33`, `1,550.33` (inglese, 1-2 decimali). Un solo punto seguito
da esattamente 3 cifre e' sempre un separatore delle migliaia (`2.304` =
2304), come nei campi prezzo di eZ con locale ita-IT. Tutto il resto (3+
decimali, gruppi sbagliati come `100.000.00`, un solo `1,550`, testo,
`n.d.`, vuoto) fa fallire l'export con `InvalidImportoException` - stesso
principio di `InvalidVocabolarioException`, con il messaggio che indica anno,
trimestre e beneficiario della riga. Prima del 2026-11 la funzione non
validava: `100.000.000` diventava `100,00` e testo o vuoto diventavano
`0,00`, pubblicando valori sbagliati senza errori. Test:
`php tests/test_anac_importo_normalizer.php` (logica pura, nessun kernel eZ).

### `Art13Serializer`

Copre `art.13-as` (ambito soggettivo), `art.13-op` (organi di indirizzo
politico + uffici) e `art.13-pa` (JSON "file unico", che copre insieme
ambito soggettivo + organi). Copre anche `art.13-oa` (organi di
amministrazione e gestione - vedi sezione dedicata sotto, riguarda anche i
comuni C1, non solo C2), `art.13-org` (organigramma, solo C1 - CSV
standalone + campo `organigramma` nel JSON, sorgente il documento più
recente pubblicato sotto "Articolazione degli uffici") e `art.13-rif`
(riferimenti e contatti - vedi sezione dedicata sotto). Vedi
`installer/modules/trasparenza-c1/CLAUDE.md` per il perimetro C1/C2/C3.
Collegato al cron (`cronjobs/anac_export.php`, `publishArt13()`) con url
pubblici sotto il nodo "Articolazione degli uffici" (remote_id
`ae441f5d2f78bf88f0b3e39a36743bdd`, patchato da `trasparenza-c1`).

**Il JSON ha un identificativo proprio, diverso dai CSV**: `art.13-pa` per
Pubbliche Amministrazioni (C1), `art.13-se` per Società ed Enti (C2) - da
`guida-servizi.anticorruzione.it` (nomi dei file di esempio scaricabili).
Non dedurlo dal nome dei CSV (`art.13-as`/`art.13-op`) - sono file diversi,
con la propria pubblicazione/versione/tracking indipendente.

**Avviso al redattore (2026-12-21)**: il cron, a JSON pubblicato, chiama `Art13Serializer::messaggioUfficiEsclusiDalJson()` e mostra nel banner di `art.13-pa`/`art.13-se` quali uffici sono stati scartati e perche' (manca il responsabile / mancano telefono ed email o PEC; max 10 nominati). Stesso criterio del filtro (`motiviEsclusioneDalJson()`), l'export resta riuscito.

**Un ufficio incompleto sparisce dal JSON ma resta nel CSV**: secondo
`art.13-v1.0.schema.json` (vedi sopra), `Ufficio.nominativo`, `.qualifica` e
`.contatti` sono **obbligatori**, e `contatti` (definizione condivisa
`Riferimenti`) richiede a sua volta `recapitoTelefonico` + almeno una tra
`postaElettronicaOrdinaria`/`postaElettronicaCertificata`. Un ufficio senza
responsabile configurato o senza contatti completi produrrebbe un JSON non
valido - `filtraUfficiValidiPerJsonSchema()` lo esclude dal blocco JSON (non
dal CSV, che tollera celle vuote). Un ufficio con solo
`postaElettronicaOrdinaria` (senza telefono) compare nel CSV ma sparisce
dal JSON.

**Fonte dati**: tutta già esistente nel content model, nessun nuovo
attributo (a differenza di art. 31, dove `TIPO_DOCUMENTO` serve un campo
codificato nuovo):
- `organization.type` (eztags, tassonomia "Organizzazione / Tipo di
  struttura organizzativa") per distinguere organi (`Struttura politica`) da
  uffici (`Struttura amministrativa`).
- `organization.hold_employment` per collegare un ufficio al suo organo -
  accetta anche un organo politico come target, non solo un'Area
  amministrativa (vedi sotto, "hold_employment non è ristretto alle Aree").
- `organization.office_manager` (datatype `openparole`) → `OpenPARoles::getRoles()`
  per il responsabile dell'ufficio; il ruolo trovato ha sempre tag "Responsabile"
  (è il filtro con cui il widget lo trova), quindi `QUALIFICA_DIRIGENTE` resta
  sempre vuota - coerente con l'esempio ANAC stesso, dove quel campo è vuoto.
- `time_indexed_role.incarico_dirigenziale` (booleano) per la biforcazione
  `Ufficio dirigenziale`/`Ufficio non dirigenziale`.
- `online_contact_point.contact` per i contatti (vedi sotto, formato diverso
  dalla matrice contatti della Homepage).

#### `hold_employment` non è ristretto alle Aree

Lo schema REST (`ocopenapi`) dichiara il campo come `"Resource uri from
.../amministrazione/aree-amministrative/"`, e tentare di impostarlo a un
organo politico via API viene rifiutato con "Invalid value for
hold_employment" - ma è un vincolo imposto solo da quel layer
(probabilmente derivato dal `default_placement` della classe, riusato in
modo troppo restrittivo come vincolo di validazione), non un limite del
datatype `ezobjectrelationlist` sottostante, che ha solo
`class_constraint_list: organization` (nessuna restrizione di sotto-albero).
Un ufficio con `hold_employment` puntato a un organo politico (es.
"Consiglio comunale") si salva e si legge correttamente dal backend. Il
design del serializer (basato su `hold_employment` per trovare gli uffici
di un organo) è quindi corretto per qualunque organo, politico o
amministrativo.

**Attenzione**: un errore di validazione ricevuto da un'API non implica
necessariamente un vincolo del modello dati sottostante — può essere un
vincolo aggiunto solo da quel layer.

#### Organi di amministrazione e gestione (`art.13-oa`) — riguarda anche i comuni C1, non solo C2

`art.13-op` e `art.13-oa` non sono un fork per tipologia di ente (C1 vs
C2): `SchemaPubblicheAmministrazioni` (C1) ha lo stesso campo `organi` di
`SchemaSocietaEdEnti` (C2) nella guida ANAC - nessuna distinzione lì. Sui
file di esempio CSV scaricabili: `art.13-op` ha come esempio "Consiglio"
(organo di indirizzo politico), `art.13-oa` ha come esempio "Segreteria
generale" (organo di amministrazione e gestione) - sono due **categorie di
organi** (politici vs amministrativi/gestionali) che uno stesso ente
pubblica entrambe, non un fork C1/C2. L'installer C1
(`trasparenza-c1/installer.yml`) oggi lega solo `art.13-op` alla pagina
"Articolazione degli uffici" - `art.13-oa` non è mai bindato per un comune,
quindi oggi non viene mai pubblicato lì.

Verificato su installazioni reali indipendenti (stessa piattaforma,
contenuti diversi): `organization.type` sotto la sotto-tassonomia
"Struttura amministrativa" non è piatto come "Struttura politica" - ha una
vera gerarchia via `hold_employment`, con oggetti di vertice (Aree di
primo livello, con `hold_employment` vuoto) e sotto di loro altri livelli
(Direzioni, anch'esse taggate "Area", con `hold_employment` verso la loro
Area) - **gerarchia reale a 3 livelli, Area → Direzione → Ufficio**, contro
i 2 livelli Organo → Ufficio dello schema ANAC.

**Il criterio "hold_employment vuoto" da solo non basta**: nei dati reali
si trovano anche oggetti di classe `organization` che riusano la classe per
tutt'altro (`type` = "Ente", es. l'ente stesso o un ente esterno) con
`hold_employment` vuoto ma che non sono organi; uffici (`type` = "Ufficio")
orfani (nessun genitore) che non sono organi, sono solo dati incompleti; un
oggetto taggato con il tag radice "Struttura amministrativa" stesso invece
che con una foglia - caso ambiguo, quasi certamente un errore di tagging
del redattore.

**Criterio scelto**: un oggetto `organization` sotto il ramo "Struttura
amministrativa" diventa un **organo** (`art.13-oa`) se e solo se: (1) il tag
`type` è **esattamente "Area"** (non una foglia diversa, non il tag radice -
esclude "Ente" e il caso di tagging ambiguo), e (2) `hold_employment` è
**vuoto** (esclude le "Direzioni", che sono anch'esse taggate "Area" ma
hanno un genitore - quelle diventano uffici, non organi). Un oggetto
`type` = "Ufficio" non diventa mai un organo, nemmeno se orfano - se non ha
un genitore valorizzato viene semplicemente omesso (stesso principio già in
uso: meglio ometterlo che rappresentarlo male). Il caso del tag radice
ambiguo non viene recuperato automaticamente - va segnalato (warning nei
log del cron), non indovinato via euristica più aggressiva (che
riprenderebbe dentro anche "Ente").

**Gerarchia a 3 livelli, appiattita ricorsivamente**: `fetchUfficiFigli()`
richiama se stessa sui figli trovati - una "Direzione" (Area con genitore)
trovata come figlia di un'Area di vertice produce comunque una riga
"Ufficio dirigenziale"/"non dirigenziale" (dipende se ha un `office_manager`
con `incarico_dirigenziale`), e i SUOI figli (i veri uffici sotto la
Direzione) vengono aggiunti alla stessa lista piatta dell'organo di vertice,
non annidati - lo schema ANAC prevede solo Organo → Ufficio, un livello
solo, qualunque sia la profondità reale nel content model.

**Memoizzato per id di organo** (`$ufficiFigliCache`, aggiunto il
2026-11-11 dopo un incidente reale su un tenant Boat QA - vedi
`project_*`/memoria di sessione): `fetchUfficiFigli()` controlla PRIMA di
tutto se l'id dell'organo passato è già stato calcolato in questa
esecuzione, e in caso affermativo restituisce il risultato già pronto senza
rifare query Solr né ricorsione. Non sostituisce `$visitedIds` (quella
guardia resta l'unica protezione per un vero ciclo nello stesso ramo di
ricorsione, dove la cache non può ancora aiutare perché il risultato non è
completo) - serve per il caso DIVERSO in cui lo stesso organo è
raggiungibile da **radici diverse** (es. `hold_employment` con più di un
genitore, o più radici "di vertice" che convergono sullo stesso
sottoalbero per un errore/duplicazione nei dati). Senza questa cache, un
tenant con dati di test accumulati (bugliano QA, 6201 oggetti
`organization` per un solo ente, radici duplicate) arrivava a ~64.000
query Solr e 65-70 secondi di rendering per singola richiesta sulla pagina
live "Articolazione degli uffici" - abbastanza da far scadere il timeout
di Varnish (503 "Page Unavailable"). Verificato con un test dedicato
(`tests/test_art13_fetch_ufficio_figli_duplicate_roots_memoization.php`)
che riproduce lo scenario con oggetti reali (radici duplicate che
condividono un `hold_employment` multi-valore verso lo stesso organo
figlio) e misura sia il contenuto della cache sia il conteggio delle
chiamate Solr prima/dopo (15 → 7 su quello scenario di prova).

**`art.13-op` e `art.13-oa` non sono alternativi, sono indipendenti**: un
comune C1 può avere **entrambi** bindati contemporaneamente. `$isC1` resta
derivato dalla presenza di `art.13-op` (un ente ha "organi di indirizzo
politico" solo se è una pubblica amministrazione - un fork C2 puro, senza
organi politici, avrebbe solo `art.13-oa` bindato) - `art.13-oa`, se
bindato, si pubblica **in più**, indipendentemente da `$isC1`. Nel JSON, gli
organi di `fetchOrganiConUffici()` (politici, se `art.13-op` è bindato) e
quelli di `fetchOrganiAmministrativi()` (amministrativi, se `art.13-oa` è
bindato) si concatenano nello stesso array `organi`, sotto l'unica chiave
scelta da `$isC1` (`orgPubblicheAmministrazioni`/`orgSocietaEdEnti`) - lo
schema non distingue l'origine.

**Cosa manca perché sia completo** (superato: vedi "Adattamento ai comuni" sotto, il binding e' oggi nell'installer ma la pubblicazione dipende dai tag configurati): il binding `art.13-oa` non esiste ancora
in `installer/modules/trasparenza-c1/installer.yml` (va aggiunto assieme a
`art.13-op` sulla stessa pagina "Articolazione degli uffici" - richiede una
modifica al repo `installer`, non solo a `openpa_bootstrapitalia`). Finché
non viene aggiunto, `art.13-oa` non si attiva su nessun sito C1 reale
nonostante il codice lo supporti.

#### Adattamento ai comuni (2026-12-18, supera il criterio "Area senza genitore" qui sopra)

I comuni non hanno organi amministrativi. Due impostazioni indipendenti in `openpa.ini`, `[Trasparenza]` (classe `Art13Settings`):

- **`Art13OrganiGestioneTagRemoteId[]`** (default vuoto): remote_id dei tag "tipo di struttura" che identificano gli organi di amministrazione e gestione (`art.13-oa`). Un organo e' un `organization` con uno di quei tag, anche se ha `hold_employment` valorizzato: il criterio fisso "Area senza genitore" e `fetchVerticeAmministrativi()` non esistono piu'. **Elenco vuoto = nessuna tabella e nessun export `art.13-oa`**: il cron salta il file (ripulisce l'eventuale errore) e `SchemaPubblicazioneLookup::schemasForObject()` non espone piu' lo schema. I file gia' pubblicati restano (storico immutabile), sparisce solo il link. Un remote_id che non risolve a nessun tag si scarta con un warning. Il tag va scelto in modo da identificare solo i vertici: una struttura con lo stesso tag che dipende da un'altra compare due volte (come organo e come ufficio). Per un ente C2 senza tag configurati il JSON `art.13-se` non ha organi e non si pubblica (`EmptyExportException`, gia' nascosta da `HideExportErrors`).
- **`EnableArt13ArticolazioneUffici`** (default `enabled`): tabella e CSV "Articolazione degli uffici", identificativo `articolazione-uffici`. **Non e' uno schema ANAC**, ma un adattamento agli enti locali: nessuna opzione in `schema_pubblicazione` (nessuna modifica all'installer), e' uno schema "virtuale" (`SchemaPubblicazioneLookup::SCHEMA_ARTICOLAZIONE_UFFICI`) che compare su ogni pagina che dichiara `art.13-as` (`filterAndExpandSchemas()`, `fetchAllBindings()`). Nome definitivo confermato da Marco il 2026-12-21: `articolazione-uffici` (nessun suffisso `-non-anac`). In pagina e' la **seconda tabella**, subito dopo `art.13-op` (`filterAndExpandSchemas()`; in coda se `art.13-op` non e' dichiarato). Il cron la pubblica in un blocco autonomo con proprio try/catch, dopo `publishArt13()` e indipendente dal JSON (anche se `art.13-pa`/`se` e' vuoto), ancorata alla pagina di `art.13-op` (o `art.13-oa`); un errore va in `recordAnacExportError`. Un padre non pubblicato (`STATUS_PUBLISHED`) viene scartato; ordine con `strcmp` su (struttura, denominazione, parentId, childId), i vertici (struttura vuota) per primi. Le righe sono una per coppia struttura di appartenenza (padre via `hold_employment`) -> struttura, per tutte le `organization` sotto "Struttura amministrativa" (Area e Ufficio): colonne come `art.13-op` con la struttura di appartenenza al posto dell'organo (`Art13Serializer::fetchStruttureAmministrative()`, `toCsvArticolazioneUffici()`). Una struttura con piu' padri compare una volta per padre; le strutture di vertice hanno padre vuoto. Ordine deterministico (struttura, denominazione, id) per non generare versioni datate spurie.

**Organo cliccabile**: `fetchOrganiConUffici()`/`fetchOrganiAmministrativi()` espongono `url` (`resolveUfficioUrl()`), usato dalla tabella (`organoUrl` in `PageArticolazioneUfficiProvider::flattenRows()`). Nel JSON ANAC l'organo e' filtrato da una allow-list (`denominazione`, `competenze`, `uffici`) perche' lo schema ha `additionalProperties: false`: l'`url` non deve mai finirci (test in `test_art13_organi_senza_uffici.php`).

**Il JSON `art.13-pa`/`art.13-se` resta solo con organi** (politici e, se configurati, di gestione): lo schema ANAC accetta gli uffici solo dentro un organo (`additionalProperties: false`), quindi l'articolazione completa sta solo nella tabella e nel CSV non ANAC.

**Organi senza uffici** (verificato su `art.13-v1.0.schema.json` il 2026-12-18: `Organo.uffici` e' obbligatorio ma con `minItems: 0`): nel JSON compaiono con `"uffici": []`; nel CSV ANAC non hanno righe (una riga per coppia organo-ufficio); nelle tabelle degli organi in pagina compaiono come tutti gli altri (una riga per organo).

**Tabelle degli organi (`art.13-op` e `art.13-oa`, cms#595)**: solo due colonne, Organo e Competenze, una riga per organo (`PageArticolazioneUfficiProvider::getOrganiPoliticiRowsJson()` / `getOrganiAmministrativiRowsJson()`). Gli uffici non si vedono qui: restano nel CSV/JSON ANAC (invariati) e la relazione organo-ufficio si legge nella tabella "Articolazione degli uffici" (struttura di appartenenza = organo). Il titolo della tabella degli organi e' il nome dello schema, non piu' "Uffici degli ...".

**`art.13-rif`** pubblica i contatti di TUTTE le unita' organizzative (`organization` sotto Struttura politica e Struttura amministrativa, query piatta), non piu' solo i discendenti delle radici: non dipende dagli organi di gestione configurati. Test: `tests/test_art13_*.php`, `tests/test_schema_pubblicazione_lookup_art13_virtual.php` (la fixture `classes/anac/schema/art.13-v1.0.schema.json` serve solo ai test).

#### Riferimenti e contatti (`art.13-rif`) — implementato, pubblicato sotto "Articolazione degli uffici"

`art.13-rif` non è "fuori perimetro, solo per Ordini e Collegi
professionali" come potrebbe sembrare: la pagina sorgente del dato
(`contenttrees/.../Telefono-e-posta-elettronica.yml`, in entrambi
`trasparenza-c1` e `trasparenza-c2`) ha riferimento normativo "art.13,
co.1, **lett. d)**, d.lgs. n. 33/2013" - la lettera che corrisponde
esattamente all'obbligo "elenco dei numeri di telefono e caselle di posta
elettronica istituzionali e PEC dedicate".

**`schema_pubblicazione: art.13-rif` è dichiarato su "Articolazione degli
uffici"** (stessa pagina di `art.13-as`/`art.13-op`/`art.13-oa`/`art.13-pa`
o `art.13-se`), **non** su "Telefono e posta elettronica" - spostato il
2026-10-08 (cms#478, "Confermata la sottosezione di esposizione") per avere
un solo url pubblico per tutto l'art. 13, invece di uno sparso su due
pagine diverse. "Telefono e posta elettronica" resta invariata: la sua
tabella visibile (`fields: parent:2|online_contact_point|name,contact&...`)
non è toccata da questo spostamento - mostra ancora gli stessi contatti ai
cittadini, semplicemente non è più la pagina che "possiede" l'export ANAC.

**La sorgente del dato è hardcoded, non legge il `fields` di nessuna
pagina**, indipendentemente da quale pagina dichiari `schema_pubblicazione:
art.13-rif` - stesso principio già in uso per art.4-bis/art.31-cc (vedi
"Node id da passare a ExportPublisher" sopra): il nodo bindato serve solo
ad ancorare l'url pubblico, mai a determinare dove si legge il dato.

**Scope ristretto a `organization`** (deciso con Marco il 2026-11-11 -
prima versione di questo metodo, interrogava direttamente `classes
[online_contact_point] subtree [$rootNodeId]`, SENZA filtro di
appartenenza). `online_contact_point` è una classe generica riusata anche
da `event`/`public_service`/`place`/`topic`/`article`/`homepage`/
`private_organization`/`public_person` (vedi i rispettivi `classes/*.yml`
nell'installer, campo `has_online_contact_point`/relazione equivalente) -
il contatto di un evento o di una scheda servizio non è "cui il cittadino
possa rivolgersi per qualsiasi richiesta inerente ai **compiti
istituzionali**" (art.13 co.1 lett. d) testuale), quindi una query slegata
sull'intera classe li includeva tutti indiscriminatamente - un errore di
merito, non solo di performance.

`fetchRiferimentiContatti()` ora riusa le stesse radici di
`fetchOrganiConUffici()`/`fetchOrganiAmministrativi()`
(`fetchOrganizzazioniByTagPath()` per gli organi politici di vertice,
`fetchVerticeAmministrativi()` per le aree amministrative di vertice) e lo
stesso `fetchUfficiFigli()` per i discendenti - nessuna query Solr
aggiuntiva rispetto a quelle già pagate per l'export organi/uffici nella
stessa esecuzione, grazie alla cache di `fetchUfficiFigli()` (vedi sopra,
"memoizzato per id di organo").

**Include anche il contatto delle radici stesse**, non solo dei
discendenti: `fetchOrganiConUffici()`/`fetchOrganiAmministrativi()` non
catturano MAI il contatto diretto di un organo politico di vertice o di
un'area amministrativa di vertice (solo quello dei loro uffici figli) -
qui invece serve, perché una radice può avere un contatto istituzionale
proprio (es. un telefono/email generale dell'area, prima ancora di
scendere alle Direzioni).

**Deduplicato per id di `organization`**: un organo raggiungibile da più
radici (dati duplicati/sporchi, vedi "memoizzato per id di organo" sopra -
lo stesso scenario che causava il timeout della pagina live) produce un
solo riferimento, non uno per radice che lo raggiunge.

**Cosa dice davvero lo schema ANAC** (tabella campi guida online, stessa
fonte di "Organi di amministrazione e gestione" sopra): nel JSON il blocco
`contatti` (tipo `Riferimenti`, **singolare**, non "Array di Riferimenti")
esiste **solo** dentro `SchemaOrdiniCollegi` - non c'è in
`SchemaPubblicheAmministrazioni` (C1) né in `SchemaSocietaEdEnti` (C2).
Motivo plausibile (non confermato con ANAC, dedotto dalla struttura): per
una PA o una società, ogni singolo `Ufficio` dentro `organi[].uffici[]` porta
già un blocco `contatti` obbligatorio (telefono + email/PEC) - un blocco
aggregato a livello di ente sarebbe ridondante. Gli Ordini e Collegi invece
non pubblicano affatto un array `organi`/`uffici` nel JSON (solo
`organigramma`), quindi hanno bisogno di un `contatti` a parte per non
perdere l'informazione istituzionale. Per questo `art.13-rif` resta un
export **solo CSV** per C1/C2 (nessuna controparte nel JSON
`art.13-pa`/`art.13-se`): tre sole colonne,
`RECAPITO_TELEFONICO;POSTA_ELETTRONICA_ORDINARIA;POSTA_ELETTRONICA_CERTIFICATA`
(formato verificato sull'esempio reale ANAC), una riga per `organization`
(organo o ufficio) con un contatto proprio - stesso principio di "ometti se
incompleto" già usato altrove, `RECAPITO_TELEFONICO` è obbligatorio nello
schema. Gli
Ordini e Collegi (profilo non ancora coperto da nessun serializer) restano
fuori: per loro `art.13-rif` sarebbe CSV + il campo `contatti` del loro
JSON, non implementato.

#### Struttura JSON reale — diversa da quella descritta nella issue #478

Non fidarsi dell'esempio JSON nella issue (è un paraphrase impreciso):
**non esiste un campo `ambitoSoggettivo` esplicito** nello schema reale.
L'ambito è espresso solo dalla chiave usata per il blocco organi:

```json
{
    "intestazione": { ... },
    "orgPubblicheAmministrazioni": {   // C1 - "orgSocietaEdEnti" per C2
        "organi": [ ... ],
        "organigramma": "https://..."  // solo per C1, dentro questo blocco
    }
}
```

`toJson()` sceglie la chiave in base al parametro `$isC1` passato esplicitamente dal chiamante (vedi sopra, derivato da quale schema è davvero agganciato a una pagina reale).

#### `online_contact_point.contact` — formato diverso dalla matrice della Homepage

**Non riusare `OpenPAAttributeContactsHandler`** per questo campo: è
costruito per la matrice "contacts" della Homepage (2 colonne, nome/valore).
`online_contact_point.contact` è un `eZMatrix` a 3 colonne (`type`, `value`,
`contact`), una riga per contatto - va letto con
`$attribute->content()->attribute('rows')['sequential']`, poi per ogni riga
`row['columns'][0]` (tipo, testo libero: "Telefono", "email" minuscolo nei
dati reali visti, ecc.) e `row['columns'][1]` (valore). Il matching su
"Telefono"/"Email"/"PEC" è case-insensitive ma resta fragile: il campo `type`
è testo libero, non un vocabolario chiuso — un redattore che scrive "E-mail"
o "Posta elettronica" non verrebbe riconosciuto.

#### Insidie dell'API kernel

Non ovvie dalla sola lettura del codice, verificabili solo con test reali
(vedi anche la nota su art. 4-bis "Cluster storage, non filesystem" per lo
stesso principio):

- `eZContentObjectAttribute->content()` su un campo `ezobjectrelationlist`
  restituisce `['relation_list' => [...]]`, non un array semplice - usare
  `->toString()` + `explode('-', ...)` (stesso pattern di
  `BootstrapItaliaInstallerUtils::appendToHeaderLink` e di
  `OpenPARoles::getRolesPerPerson()`), non `content()`.
- `->content()` su un campo `eztags` restituisce un oggetto `eZTags`, non un
  array con chiave `keywords` - usare `->attribute('tags')` per ottenere i
  veri `eZTagsObject` (con `->attribute('path_string')`/`->attribute('keyword')`).
- `->content()` su un campo `ezxmltext`, poi `->attribute('output')`,
  restituisce un oggetto `eZXHTMLXMLOutput` - il testo è
  `->attribute('output')->attribute('output_text')`, non un array.
- `eZContentObject::fetchSameClassList()` vuole l'**ID numerico** della
  classe (`eZContentClass::fetchByIdentifier('organization')->attribute('id')`),
  non l'identifier stringa, e i parametri sono posizionali
  (`$asObject, $offset, $limit`), non un hash di opzioni.

### `Art31Serializer` — tre CSV + tre JSON indipendenti, due meccanismi diversi

Copre `art.31-oiv` (Organismi indipendenti di valutazione), `art.31-or`
(Organi di revisione) e `art.31-cc` (Corte dei conti), ciascuno con il
proprio CSV+JSON indipendente - nessun JSON "file unico" condiviso tra le
tre sottosezioni (un progetto in tal senso è stato abbandonato il
2026-10-21, vedi sopra "Nessun JSON 'file unico' condiviso tra le tre
sottosezioni").
A differenza di `Art13Serializer`, `Art31Serializer` non ha mai un
parametro `$isC1`: lo schema ANAC non prevede output diverso per C1/C2 su
questi export, solo la pagina che li ancora cambia - nessun gate di
tipologia in `publishArt31()`, il binding reale su `schema_pubblicazione`
decide da solo quale pagina (C1 o C2, quale che sia installata) espone
ciascuno schema.

**Due meccanismi di esposizione diversi, non unificati**, motivati dalla
natura diversa dei dati:

- **OIV e Organi di revisione**: nessun dataset dedicato. Sono documenti
  (classe `document`) taggati con l'attributo pubblico `document_type`,
  ramo "Documenti di rilievo dell'organismo di controllo" (figlio di
  "Documenti (tecnici) di supporto"). Questa classificazione vive nella
  tassonomia pubblica `document_type` (la stessa visibile al cittadino),
  non in un attributo tecnico separato - una scelta esplicita per avere
  una sola tipologia documento sul sito, accettando che questa categoria
  diventi visibile al cittadino. `fetchDocumentsByKeys()` esegue una query
  Solr mirata sul campo eztags indicizzato per `document_type`
  (`subattr_document_type___tag_ids____si`), non uno scan PHP dell'intera
  classe `document` - uno scan completo rischia di esaurire la memoria PHP
  su un sito con decine di migliaia di documenti.

  **Query sempre hardcoded qui, non dipende dal campo `fields` di nessuna
  pagina** (corretto 2026-10-30, Marco): tra il 2026-09-22 e il 2026-10-30
  `fetchDocumentsByKeys()` accettava un `$baseQuery` opzionale, pensato per
  riusare la stessa query gia' configurata sul campo `fields` delle pagine
  OIV/Organi di revisione (cosi' pagina e export avrebbero condiviso
  esattamente lo stesso subtree). Si e' rivelato un problema quando e'
  arrivato il rendering live di queste due pagine (vedi
  `PageArt31DocumentiProvider`): se il `fields` della pagina non
  specificava `parent:` (il caso di default, visto negli esempi reali in
  `installer/modules/trasparenza-c1/installer.yml`), la query cadeva nel
  sottoalbero della sola pagina stessa, escludendo documenti OIV/Organi di
  revisione pubblicati altrove sul sito - sia dalla tabella in pagina sia
  dall'export. Stesso principio di `art.13-rif`
  (`Art13Serializer::fetchRiferimentiContatti()`): un documento con questo
  tag va trovato ovunque sia, non solo sotto la pagina che lo espone -
  `fetchDocumentsByKeys()` ora costruisce sempre internamente
  `subtree [RootNode]`, senza parametro di query esterna. Le pagine
  OIV/Organi di revisione hanno `fields` vuoto dall'installer (dal 2026-12-21,
  C1 e C2, italiano e tedesco): la tabella e' quella del rendering live, quindi
  con `EnableAnacLiveRendering=disabled` queste due pagine non elencano i
  documenti. Il valore di `fields` non e' mai letto da `fetchDocumentsByKeys()`.
- **Corte dei conti**: dataset reale (`opendatadataset`, remote_id
  `corte_dei_conti`), stesso pattern di `Art4BisSerializer` — colonne
  `data_di_pubblicazione`/`oggetto`/`documento` (vedi
  `installer/modules/anac-495-2024/contents/Corte-dei-conti.yml` o
  `trasparenza-c1/contents/Corte-dei-conti-Dataset.yml`).

**Colonna Tipo della tabella OIV (ticket 32609, 2026-12-21)**: per "Altri atti dell'organismo" mostra il nome del tipo (traducibile), non il titolo del documento, che sta gia' nella colonna Documento. Nel CSV/JSON ANAC il tipo resta il titolo (nessuna stringa fissa in `TIPO_DOCUMENTO_CSV`). Test: `tests/test_art31_oiv_tipo_altri_atti.php`.

**"Il documento più recente per chiave" per OIV/Organi di revisione**:
nello schema JSON ANAC, ciascuna delle 5 chiavi
(`validazioneRelazioneSullaPerformance`, `relazioneSistemaDiValutazione`,
`altriAttiOrganismoAnalogo`, `relazioneBilancioDiPrevisione`,
`relazioneContoConsuntivo`) è un blocco **singolare** (`DatiIdentificativiDocumento`,
un solo `dataPubblicazione`+`documento`, non un array) — ma niente impedisce
a un redattore di taggare più documenti con lo stesso tag `document_type`
nel tempo (es. una nuova relazione ogni anno). Se succede, il JSON tiene solo
il documento con `publication_start_time` più recente per quella chiave; il
CSV invece li elenca **tutti** (nessuna riduzione), quindi CSV e JSON possono
avere cardinalità diverse per la stessa sottosezione — lo storico non si
perde comunque, resta nei file datati immutabili di `ExportPublisher`.

**Un documento incompleto sparisce da CSV e JSON**, non solo dal JSON (a
differenza di `Art13Serializer`): se manca il file allegato o la data di
pubblicazione, `fetchDocumentUrl()`/`fetchPublicationDate()` restituiscono
`null` e il documento viene scartato ovunque (`buildDatiIdentificativiBlock()`
e `toCsvDocumenti()` condividono lo stesso controllo). Diverso da art. 13
perché qui non c'è un CSV "meno esigente" dello schema JSON da preservare: un
documento senza file scaricabile non è comunque pubblicabile in nessuna
forma.

**Vocabolario "oggetto" della Corte dei conti — apostrofo, non accento**:
secondo `art.31-v1.0.schema.json` (definizione `OggettoRilievoCorteDeiConti`):
i valori ammessi sono `Organizzazione`, `Attivita'` (con l'apostrofo
dritto) e `Entrambe` — questo risolve un'ambiguità che la issue #477 stessa
segnalava come non chiarita tra la tabella campi della guida online e
l'Allegato 3 della delibera. Il redattore scrive quasi certamente
"Attività" con l'accento nel dataset (testo libero): `normalizeOggetto()`
confronta ignorando accenti/apostrofi/maiuscole, ma **restituisce sempre la
stringa canonica esatta dello schema** (con l'apostrofo), non quella
scritta dal redattore.

Il caso di dataset Corte dei conti vuoto è gestito correttamente: il CSV
contiene solo l'header, il blocco `attiOrganiDiControllo` viene omesso dal
JSON.

### `Art20Serializer` — oggetto singolo per blocco, non array

Copre art. 20 d.lgs. 33/2013 "Performance e premi" (cms#486), schema ad
adesione volontaria, **solo C1**: co.1 "Ammontare complessivo dei premi"
(`art.20-premi` CSV, `art.20` JSON) e co.2 "Dati relativi ai premi"
(`art.20-dirig`/`art.20-non-dirig` CSV, `art.20-c2` JSON). Due dataset
content object distinti (classe `dataset`, `csv_resource`), nessun
attributo nuovo sul content model — stesso pattern di `Art12Serializer`/
`Art36Serializer`.

**Scoperta chiave, da non dedurre per analogia in futuri lavori su questo
schema**: a differenza di TUTTI gli altri schemi ANAC già implementati
(dove un JSON "file unico" rappresenta comunque un array di righe, es.
`datiSuiPagamenti` di art.4-bis o `organi` di art.13), il JSON di art.20
rappresenta **una sola annualità per blocco** — `PremiStanziati` (co.1) e
`TrattamentoAccessorio` (co.2) sono **oggetti singoli**, non array.
Verificato scaricando `art.20-v1.0.schema.json` il 2026-11-13 (non per
analogia con art.12/art.36, che pure sono schemi "recenti" nello stesso
modulo installer — vedi memoria `feedback_anac_schema_verification_at_plan_time`):
l'assunzione iniziale del design (array multi-anno, come art.12) era
sbagliata ed è stata corretta prima di scrivere il piano di implementazione.

**Criterio "riga più recente per chiave", stesso precedente di
`Art31Serializer`**: il dataset/CSV restano multi-riga (una riga per anno,
richiesto dall'issue — storico completo, mai ridotto), ma il JSON tiene
solo la riga con `anno` più alto per blocco — `pickRigaPiuRecente()`,
chiave di raggruppamento l'anno (co.1) o anno+tipologia (co.2), stesso
principio già in uso in `Art31Serializer` per OIV/Organi di revisione ("il
documento più recente per chiave nel JSON, tutti nel CSV" — lì la chiave è
un `document_type`, qui un anno). A parità di anno massimo tra due righe,
vince l'ultima nell'ordine restituito dal repository (nessuna richiesta
esplicita di deduplicazione nell'issue, nessun errore lanciato).

**Costruttore con DUE attributi, un solo schema "famiglia"**: stesso
principio di `Art31Serializer` (che copre tre fonti dati eterogenee in una
classe) — co.1 e co.2 sono concettualmente due sotto-schemi dello stesso
art.20, non due export indipendenti, quindi un solo `Art20Serializer`
prende in costruzione sia `$ammontarePremiAttribute` sia
`$datiPremiAttribute` fin dalla prima versione della classe (anche quando
solo co.1 era implementato), per evitare di dover cambiare la firma — e
tutti i chiamanti — quando co.2 è stato aggiunto.

**Omissione granulare (co.2) vs omissione totale (co.1/co.2)**: se solo
una tipologia di personale ha righe (es. "se il CCNL non prevede il
trattamento accessorio per il personale non dirigenziale", caso esplicito
dell'issue), il CSV di quella tipologia non viene generato e la sua chiave
JSON (`trattamentoAccessorioPersonaleNonDirigenziale`) è omessa — non
null, assente (`toJsonCo2($dirig, $nonDirig = null)` aggiunge la chiave
solo se il valore non è `null`). Se **nessuna** tipologia ha righe, tutto
il comma 2 va omesso (nessun file pubblicato quel giorno) — diverso
dall'omissione di una singola chiave: qui `publishArt20()` non entra
affatto nel blocco di pubblicazione co.2. Co.1 non ha un livello
intermedio: o c'è una riga (sempre un solo blocco, mai due tipologie), o
il JSON intero è omesso — nessuno stato vuoto valido nello schema reale
(`ammontareComplessivoPremiStanziati` è `required` nella prima alternativa
del `oneOf`, a differenza di art.12 che ammette `{}`).

`tipologia_personale` è normalizzato case/spazi-insensitive
(`normalizeTipologia()`) — il campo `select` del form offre solo i due
valori esatti dell'enum, quindi questa normalizzazione serve a un
eventuale bulk import futuro (non previsto oggi, ma il datatype lo
supporta genericamente), non è raggiungibile dal form stesso. Un valore
fuori vocabolario lancia `InvalidVocabolarioException`, stesso principio
già in uso per `Art4BisSerializer`/altri.

### `Art2627Serializer` — due famiglie di schemi, criteri raggruppato nel JSON vs piatto nel CSV, revoca sullo stesso record

Copre artt. 26-27 d.lgs. 33/2013 ("Sovvenzioni, contributi, sussidi, vantaggi
economici", cms#527), schema ad adesione volontaria, **solo C1** — quarto
schema del modulo opzionale `trasparenza-additional-anac-schemes` (vedi
`installer/modules/trasparenza-additional-anac-schemes/CLAUDE.md`). Due
dataset content object distinti (classe `dataset`, `csv_resource`) — stesso
pattern di `Art20Serializer`/`Art4BisSerializer`, un solo serializzatore per
entrambe le sotto-sezioni (famiglia logica unica, come co.1/co.2 di
art.20): "Criteri e modalità" (art. 26 co.1) e "Atti di concessione" (artt.
26 co.2 e 27).

**Quattro identificativi di schema, non uno**:

- `SCHEMA_IDENTIFIER_CRITERI` (`art.26-27-criteri`) — CSV e JSON di "Criteri
  e modalità" pubblicati sotto lo **stesso** identificativo (come art.4-bis
  — un solo `ExportPublisher::publish()` con callback).
- `SCHEMA_IDENTIFIER_ATTI_CONCESSIONE` (`art.26-27-atti-concessione`),
  `SCHEMA_IDENTIFIER_ATTO_REVOCA` (`art.26-27-atto-revoca`) e
  `SCHEMA_IDENTIFIER_ATTI` (`art.26-27-atti`) — "Atti di concessione"
  pubblica invece **tre** file su altrettanti identificativi indipendenti
  (due CSV via `publishSingle()`, un JSON via `publishWithDates()`) — come i
  tre file separati di art.20.

**Il fix rispetto alla prima stesura dell'issue**: una versione iniziale
usava un identificativo unico e nudo ("art.26-27") condiviso tra criteri e
atti — avrebbe prodotto nomi file identici per due contenuti diversi, un bug
perché sia `ExportPublisher` (che usa l'identificativo come prefisso del
nome file scritto su cluster storage) sia la guida ANAC (file di esempio con
nomi "art.26-27-criteri-...json" e "art.26-27-atti-...json" distinti,
verificato scaricando sia il JSON Schema reale sia la pagina guida il
2026-11-19) vogliono nomi differenziati. Corretto usando `art.26-27-criteri`
e `art.26-27-atti`/`art.26-27-atti-concessione`/`art.26-27-atto-revoca` come
identificativi distinti — stesso pattern già usato da `art.20` per separare
più file dello stesso articolo.

**Raggruppamento per atto normativo nel JSON, forma piatta nel CSV**: il CSV
di "Criteri e modalità" (`toCsvCriteri()`) è una riga per riga di dataset,
senza alcuna riduzione — l'atto normativo si ripete su più righe se ha più
atti attuativi (forma richiesta dal CSV ANAC). Il JSON (`toJsonCriteri()`)
raggruppa invece quelle stesse righe per atto normativo
(`raggruppaPerAttoNormativo()`, chiave numero+anno+link dell'atto normativo)
in blocchi `{attoNormativo, attiAmministrativi}`, con `attiAmministrativi`
**omesso** (non `[]`) se nessuna riga di quel gruppo ha un atto attuativo —
CSV e JSON hanno quindi forma strutturale diversa sugli stessi dati, non
solo una differenza di formato.

**Anno minimo 2000 (cms#489)**: lo schema ANAC art.26-27 usa per tutti gli anni
(atto normativo, attuativo, concessione, revoca) `commons#/definitions/Anno` con
`minimum: 2000`, verificato sullo schema reale il 2026-12-01. Una norma come la
L. 241/1990 produrrebbe un JSON che ANAC rifiuta (e art.26-27 non è validato
localmente come art.23). `Art2627Serializer` esclude dall'export (CSV e JSON) le
righe con un anno < 2000 e le riporta in `messaggioRigheEscluse()`: il cron, a
export riuscito, le segnala nel banner del redattore invece di fare `clear()`.
Un anno **mancante** (campo vuoto) fa escludere la riga (dal 2026-12-23): lo schema ANAC art.26-27 lo richiede in atto, concessione e revoca, e il JSON non valido sarebbe rifiutato per intero. La riga è segnalata (`manca 'anno'`).
La pagina pubblica non è toccata. Se il dataset resta senza righe pubblicabili il
JSON "atti" è omesso (`hasRigheAttiPubblicabili()`). Da chiarire con ANAC se per
le norme pre-2000 esiste una prassi diversa.

**La revoca vive sullo stesso record dell'atto di concessione**, non come
riga/record separato: nel dataset "Atti di concessione" i campi
`numero_atto_revoca`/`anno_atto_revoca`/`motivazione_revoca` sono colonne
aggiuntive sulla stessa riga dell'atto eventualmente revocato (issue #527:
"il CSV ha solo NUMERO;ANNO;MOTIVAZIONE e non contiene alcun riferimento
alla concessione revocata"). `mapRigaAtti()` restituisce `revoca` null se
`numero_atto_revoca` è vuoto; nel JSON (`toJsonAtti()`) una revoca
valorizzata diventa la chiave `attoDiRevoca` annidata dentro il blocco
dell'atto di concessione corrispondente (mai un record a parte); nel CSV
invece `toCsvAttoRevoca()` filtra solo i record con revoca e ne stampa i tre
soli campi della revoca stessa (non quelli dell'atto di concessione a cui
appartiene) — un CSV indipendente da `toCsvAttiConcessione()`, letto dallo
stesso dataset.

**Costruttore con entrambi i parametri nullable**: a differenza di
`Art20Serializer` (dove i due dataset della stessa famiglia sono sempre
installati insieme), qui "Criteri e modalità" e "Atti di concessione" sono
installati in modo indipendente, ciascuno condizionato all'esistenza della
propria pagina — uno dei due può quindi mancare da solo su un dato sito
senza impedire all'altro di funzionare. `publishArt2627()`
(`cronjobs/anac_export.php`) passa `null` per l'attributo mancante e
pubblica solo il lato corrispondente, con due `try/catch` separati — un
errore su un lato (es. un telefono malformato in un atto di concessione) non
deve bloccare l'altro, stesso principio di tutti gli altri schemi (vedi
"Gestione errori" sotto).

**`TelefonoNormalizer`/`InvalidTelefonoException` — nuova validazione
export-time**: `mapRigaAtti()` valida `telefono_resp_proc` (telefono del
responsabile del procedimento) contro il pattern ANAC per numeri italiani
(`commons-v1.0.schema.json`, definizione `Telefono`:
`^(\+39)?\s?(0\d{1,4}[\s\-]?\d{4,8}|3\d{2}[\s\-]?\d{6,7})$`) tramite
`TelefonoNormalizer::normalize()` — stesso principio delle altre eccezioni
di dominio (`InvalidVocabolarioException`/`InvalidImportoException`/
`MissingCodiceFiscaleException`): l'export fallisce esplicitamente invece di
pubblicare un valore che lo schema rifiuterebbe. A differenza di
`ImportoNormalizer`, non trasforma il valore in una forma canonica diversa —
lo schema ammette varianti di spaziatura equivalenti (es. "06 12345678" e
"0612345678" sono entrambe valide), quindi si limita a un trim e alla
validazione del pattern, restituendo il valore così com'è se valido.

**Nessuna validazione incrociata nei dataset** (es. PEO/PEC obbligatori in
OR, completezza di revoca/atto attuativo): decisione esplicita di Marco
(committente) — guida testuale nei campi `description` del dataset invece di
logica di validazione nel serializer. Vedi
`installer/modules/trasparenza-additional-anac-schemes/CLAUDE.md`, sezione
"artt. 26-27", per il dettaglio lato installer/dataset di questa decisione —
non duplicato qui.

**Registro Nazionale degli Aiuti**: niente di automatico qui. Un ente che ha
già pubblicato i propri dati sul Registro Nazionale degli Aiuti (art. 26
co. 4, Nota 6 della Guida ANAC) e vuole sostituire la pubblicazione diretta
con un link, lo fa a mano — un redattore scrive il link direttamente nel
testo della pagina "Atti di concessione" (es. `guida_alla_compilazione`),
nessun meccanismo di codice dedicato. Una prima versione di questo schema
(cms#527) aveva un gate a install-time che impediva del tutto
dataset/blocco quando un'ini era configurata, più un link mostrato
automaticamente in pagina — rimosso il 2026-11-23 su decisione di Marco: più
semplice lasciare al redattore sia la scelta di non popolare il dataset sia
quella di scrivere il link, invece di un meccanismo dedicato con una sua
ini e un gate di installazione da mantenere.

**`HideExportIfEmpty` — nascondere l'export quando il dato è vuoto adesso**:
`getAnacExports()` (`content_trasparenza.php`) può nascondere il blocco
"Schemi pubblicazione ANAC" per uno schema, anche se già pubblicato in
passato, quando il suo dato sorgente è vuoto **adesso** — ini `[Trasparenza]
HideExportIfEmpty[]` (array di schema identifier), abilitata di default per
i tre schemi di "Atti di concessione" (`art.26-27-atti-concessione`,
`art.26-27-atto-revoca`, `art.26-27-atti`). Non tocca mai la pubblicazione
del cron (che continua a scrivere un CSV con sola intestazione a dataset
vuoto, vedi "Gestione errori" sotto) — solo la visibilità del link. Stesso
pattern già in uso per il rendering live (`HideLiveRenderingBlockIfEmpty[]`,
vedi `content_trasparenza.php`, `getLiveRenderingBlocks()`), qui applicato
all'export invece che alla tabella in pagina. Nessuna protezione contro un
dato che torna visibile dopo essere stato nascosto (se il redattore scrive
una riga per errore e la rimuove, l'export torna a comparire e poi a
sparire di conseguenza) — accettato esplicitamente da Marco, non un difetto.

### `Art29Serializer` — Bilanci (cms#556), niente JSON, niente normalizzazione nel serializer

art. 29 d.lgs. 33/2013, schema ad adesione volontaria, **solo profilo C1**,
per gli enti che NON trasmettono a BDAP (chi trasmette assolve l'obbligo con
un collegamento alla banca dati, via nota di trasparenza — nessuna logica di
switch nel prodotto, stesso principio già scelto per art.26-27: il redattore
gestisce il proprio caso dopo l'installazione). Due dataset content object
(classe `dataset`, remote_id `bilancio_preventivo`/`bilancio_consuntivo`,
installati da `installer/modules/trasparenza-additional-anac-schemes/`, non
da `trasparenza-c1`), tre export: `art.29-as` (ambito soggettivo, costante
`"Pubbliche amministrazioni in contabilità finanziaria"`, nessun dato da
dataset), `art.29-PA-prev`, `art.29-PA-cons`. Nessun JSON — la Guida Online
ANAC non pubblica uno schema JSON per questo articolo (verificato:
`art.29-v1.0.schema.json` risponde 404).

**Le 3 corrispondenze campo→colonna non deducibili dal nome** (segnalate
nell'issue, verificate dal vivo sui dataset reali, **non derivabili dallo
schema ANAC** perché non esiste): `url_preventivo` → `URL_PREVENTIVO`,
`url_bilancio` → `URL_BILANCIO` (non `URL_CONSUNTIVO`), `differenza_p_q` →
`DIFFERENZA (P-Q)` sul consuntivo (l'esempio ANAC riporta lettere di colonna
incoerenti con la posizione effettiva, ma vanno copiate così come sono). Il
test (`tests/test_art29_serializer.php`) usa un valore distinto per campo
(uguale al proprio identificatore) e confronta l'intero array mappato
nell'ordine colonna per colonna, non un campione di colonne — trovato in
revisione (2026-11-26) che la prima versione del test usava valori ripetuti
("1.000,00" su più campi), che non avrebbe rilevato uno scambio tra due
colonne con lo stesso valore, proprio nel punto più a rischio.

**Nessun `ImportoNormalizer` nel serializer** — a differenza di
`Art4BisSerializer`/`Art2627Serializer` (dove i campi importo sono ancora
`type: string` sul dataset e la normalizzazione/validazione avviene qui nel
serializer), i due dataset Bilanci usano i tipi **`amount`/`percentage`**
del framework Dataset (`occustomfind`, `OpendataDatasetNumberNormalizer`,
commit `cc7433a` del 2026-11-12): il valore arriva già normalizzato al
formato ANAC (`n.nnn,dd` per gli importi, numero con virgola senza zeri
finali per le percentuali) al momento del salvataggio (form, API REST,
import CSV/Google Sheet) — un `trim()` basta. Verificato leggendo
`occustomfind/datatypes/opendatadataset/OpendataDatasetNumberNormalizer.php`
prima di scrivere il serializer, non assunto per analogia con art.4-bis.

**`HideExportIfEmpty` — `art.29-as` nascosto solo se ENTRAMBI i dataset sono
vuoti** (`content_trasparenza.php::isAnacSchemaSourceEmpty()`): a differenza
di art.26-27 (un solo dataset per schema), qui l'ambito soggettivo da solo
non avrebbe senso se uno dei due dataset ha comunque dei dati — nascosto
solo quando preventivo E consuntivo sono entrambi senza righe, indipendente
dal nascondere `art.29-PA-prev`/`art.29-PA-cons` (ciascuno in base al
proprio solo dataset). Verificato dal vivo: popolato solo il preventivo,
`art.29-as` e `art.29-PA-prev` ricompaiono, `art.29-PA-cons` resta nascosto.

**Blocco "Singolo" sulla pagina padre "Bilanci", mai sulle sottopagine** — i
due dataset si mostrano come blocco (stesso meccanismo di "Dati sui
pagamenti"/"Corte dei conti", `LiveRenderingRegistry` esclude esplicitamente
gli schemi ancorati a un dataset) sulla pagina "Bilanci" (il nodo padre,
dove sono anche gli export, coerente con l'URL di esempio ANAC
`[Bilanci]/art.29-as-...`), non sulle sottopagine "Bilancio
preventivo"/"Bilancio consuntivo" (che restano invariate, mostrano solo i
Documenti per `document_type` — meccanismo preesistente, non toccato).

Vedi `installer/modules/trasparenza-additional-anac-schemes/CLAUDE.md` per
il content model (dataset, `condition: content_exists()`, zone/block id).

### `Art39Serializer` e `PageVariantiProvider` — Pianificazione e governo del territorio (cms#531)

art. 39 d.lgs. 33/2013, schema ad adesione volontaria, **solo profilo C1, solo italiano**. Tre uscite:
CSV `art.39-piani` (atti di governo del territorio), CSV `art.39-varianti` (una riga per proposta
ricevuta, o una riga con i campi proposta vuoti se la variante non ne ha) e JSON `art.39`
(`attiDiGoverno[]` + `variantiUrbanistiche[]`, schema `schema/art.39-v1.0.schema.json`, validato da
`JsonSchemaValidator`). Id `schema_pubblicazione`: 42/43/44 (`SchemaPubblicazioneLookup`).

**Due sorgenti diverse**:
- `art.39-piani`: dataset "Atti di governo del territorio" (remote_id del dataset `atti_governo_territorio`, righe
  `csv_resource`), come gli altri dataset trasparenza.
- `art.39-varianti`: contenuti veri, classi `urban_variant` (in Trasparenza, sotto la pagina "Pianificazione e governo
  del territorio") e `urban_proposal` (in Media, come le tappe di un itinerario: un contenuto di servizio, mai
  mostrato come pagina autonoma). Documenti riusati dalla classe `document` esistente, relazioni con
  `MaxRelations` = 1 dove lo schema vuole un solo documento (`openpa.ini`).

**Enum con etichette diverse tra pagina ed export**: `Trasmissione online (pec)` nello schema ANAC, "Trasmissione
online (PEC)" nella pagina; `Societa` (senza accento) nello schema, "Società" nella pagina. Le mappe sono in
`Art39Serializer` (export) e `PageVariantiProvider` (pagina): non unificarle.

**Nascondere una variante = stato privacy `private`** (state assign, come per i procedimenti). Una variante privata
sparisce da tabella ed export (`DatasetVisibility::isPublic`). Un documento collegato **non pubblico** non si vede in
tabella, e la variante **esce dall'export con errore esplicito** (`ExportErrorTracker`); stesso esito per un
documento senza file. Mai esportare un URL che il cittadino non puo' aprire.

**Pagina**: tabella live `art.39-varianti` (`PageVariantiProvider::getRowsJson()`, registrato in
`LiveRenderingRegistry` sia in `PROVIDERS` sia in `REPLACES_CLASS_IDENTIFIER`). Niente filtri, ordine per data di
adozione decrescente (timestamp in `dataAdozioneTs`), colonne: Variante, Adozione (tipo atto, numero, data, oggetto,
documento), Avviso, Proposte, Approvazione, Atti istruttori. I testi passano da `textContent`/`toSafeJson()`, mai HTML.
`REPLACES_CLASS_IDENTIFIER` fa escludere `urban_variant` anche dall'elenco figli
(`content_trasparenza.php`, `getChildrenFetchParameters()` e `getExcludeClassesForExtraChildren()`): senza, ogni
variante compare due volte. L'indice Solr invalida la cache della tabella per `urban_variant`/`urban_proposal`
(`index_live_rendering_cache_bust.php`).

**Scheda della variante**: le proposte si vedono come card, non come link, con un override del datatype
(`override/templates/datatype/view/relations_urban_variant_proposals.tpl`, regola
`datatype_view_urban_variant_proposals` in `override.ini`, match su classe+attributo).

**`HideExportIfEmpty`**: `art.39-piani`, `art.39-varianti` e `art.39` nascosti se la relativa sorgente e' vuota
(`isAnacSchemaSourceEmpty()`, con `isArt39AttiEmpty()` per il dataset). `HideLiveRenderingBlockIfEmpty` per
`art.39-varianti`.

Test: `tests/test_art39_serializer.php`. Content model, ruoli e dataset: vedi
`installer/modules/trasparenza-additional-anac-schemes/CLAUDE.md`.

### Patch dei dataset ANAC già distribuiti (`fixAnacDatasetLegacyDefaults`, cms#558)

`BootstrapItaliaInstallerUtils::fixAnacDatasetLegacyDefaults` è uno step
`php_callable` di `trasparenza-c1`/`-c2` per `dati_sui_pagamenti` e
`corte_dei_conti`. Nessun reset né `update: true` (i contenuti sono popolati dai
redattori): corregge solo i difetti noti e ripubblica solo se serve.

- **Periodo di riferimento**: la classe `dataset` aveva come default, a campo
  vuoto, la data odierna per `start_date`/`end_date`. Se inizio e fine cadono
  nello stesso giorno (`shouldClearDefaultPeriod()`) vengono svuotati; un
  periodo vero non si tocca. `issued` non cambia.
- **`apiEnabled`** nella definizione `csv_resource` forzato a `true`
  (`enableDatasetApi()`), il resto della definizione resta identico.
- **`itemName`**: `item` diventa il nome indicato nel parametro `item_names`
  (per lingua), solo se vale ancora `item` (`setDatasetItemName()`).
- **Descrizione dei campi**: il parametro `field_descriptions` (per dataset,
  lingua e identificatore del campo) imposta il testo di aiuto al redattore sui
  campi della definizione `csv_resource`, **sostituendo** quello presente
  (`setDatasetFieldDescriptions()`): i testi sono della piattaforma. I testi
  stanno nei file dei contenuti dell'installer (tenant nuovi) e nel parametro
  dello step (tenant già installati): vanno tenuti uguali.
- La copertura geografica la corregge `fixAnacDatasetSpatialDefault`.

Due trappole trovate provandola in locale:

1. **Un campo `ezdate` vuoto è `NULL`, non `0`.** `0` è il 01/01/1970 e la
   pagina lo mostra. Uno `0` già scritto (`isZeroDate()`) viene riportato a
   `NULL`.
2. **Una nuova versione per lingua.** `createNewVersion()` senza lingua tocca
   solo la lingua iniziale: la patch usa `createNewVersionIn($lingua, $lingua)`
   per ogni lingua da correggere. È idempotente: alla seconda applicazione non fa
   nulla.

Test (logica pura): `php tests/test_anac_dataset_legacy_defaults.php`.

## art. 12 co. 1 e 2 - Atti generali (cms#484), solo C1, solo italiano

Schema `art.12-v1.0.schema.json` (fixture in `classes/anac/schema/`). Verificato sullo schema reale, non sulla pagina
guida: `attiPubblicheAmministrazioni` è un `oneOf` tra sei blocchi (questo export) e `scadenzario` (file a parte,
`art.12-pa-1bis`, vedi `Art12Serializer`); ogni array ha `minItems: 1`, quindi un blocco vuoto **non si emette**;
`Data` accetta solo anni dal 2000 (`[2-9]\d{3}`).

Otto identificativi, id 45-52 in `SchemaPubblicazioneLookup` (32-44 sono di dev: art.32, 35, 42, 39), tutti sulla
pagina "Atti generali" (`schema_pubblicazione`): `art.12-rif`, `-atti-gen`, `-cod`, `-prog`, `-atti-val`, `-statuti`
(CSV), `-as` (CSV costante "Pubbliche amministrazioni"), `-pa` (JSON).

| Blocco | Sorgente | Classe |
|---|---|---|
| riferimenti normativi, atti amministrativi generali, statuti | tre dataset bloccati, remote_id `riferimenti_normativi`, `atti_amministrativi_generali`, `statuti_leggi_regionali` | `Art12AttiGeneraliSerializer` |
| codice di comportamento | documento con tag `document_type` da INI `[Trasparenza] Art12CodiceDisciplinareTagRemoteId` (default "Codice di comportamento"; alternativa il vecchio "Disciplinare"; vuoto = omesso); **si prende il più recente per `start_time`** | `Art12DocumentiSerializer` |
| documenti di programmazione | documenti con tag DUP, PEG, Linee di mandato, PIAO (→ "Documento di programmazione") o Obiettivo strategico (→ "Obiettivo strategico"; vince se ce l'ha insieme ad altri) | `Art12DocumentiSerializer` |
| atti OIV | URL della pagina OIV di art.31 (remote_id `d20a1b517d9c0cba06af6b6b345f6c0e`) | `Art12DocumentiSerializer` |

- **Data e link dei documenti**: data = `start_time` ("Data di inizio validità/efficacia"), link = file allegato, in
  mancanza il link esterno (`Art12DocumentiSerializer::resolveLink`). Un documento senza data o senza link non si
  esporta e il cron lo segnala ai redattori col banner dell'errore, senza fermare l'export.
- **Riga di dataset non valida** (tipo fuori vocabolario, link non http/https, data inesistente, campo vuoto):
  `InvalidVocabolarioException` con numero di riga. Il blocco non si pubblica e **neanche il JSON** (sarebbe
  incompleto): l'errore va sul blocco e su `art.12-pa`.
- **CSV vuoto = non pubblicato** (resta l'ultimo file); il JSON si pubblica sempre, con `attiPubblicheAmministrazioni: {}`
  se non c'è nessun blocco (`stdClass`, non array: `[]` non è valido). Il JSON è validato con `JsonSchemaValidator` prima di scrivere.
- "Direttiva", terzo valore ammesso da ANAC per i documenti di programmazione, non è coperto (deciso).
- **Cron**: `publishArt12AttiGenerali()` in `cronjobs/anac_export.php`, dopo `publishArt12()`; esce subito se nessuna
  pagina ha uno schema di questo gruppo (tenant senza il modulo additional: nessun cambiamento).
- Test: `tests/test_art12_atti_generali.php` (logica pura), `tests/test_art12_pa_json_schema.php` (contro lo schema reale,
  nel container), `tests/test_schema_pubblicazione_lookup_art12.php`.

Controparte content model (dataset, pagine, guida al redattore): `installer/modules/trasparenza-additional-anac-schemes/CLAUDE.md`.

### `Art32Serializer` — Servizi erogati (cms#528), quattro file, un solo ramo per file

art. 32 d.lgs. 33/2013, schema ad adesione volontaria, **profilo C1** (C2 in
cms#570: stessi dataset, stessi identificativi, nessuna logica nuova lato
export). Quattro export indipendenti, uno per nodo di "Servizi erogati", tutti
CSV+JSON sotto lo stesso identificativo (`ExportPublisher::publish()`):

| Identificativo | Nodo | Sorgente | CSV |
|---|---|---|---|
| `art.32-cs` | Carta dei servizi e standard di qualità | Documento più recente del nodo (nessun dataset) | `LINK` |
| `art.32-cc` | Costi contabilizzati | dataset `costi_contabilizzati` | `ANNO;SERVIZIO;COSTI` |
| `art.32-qs` | Servizi in rete | dataset `servizi_in_rete` | `ANNO;OGGETTO` |
| `art.32-ca` | Class action | dataset `class_action` | `OGGETTO;NUMERO_SENTENZA;DATA_SENTENZA;LINK;MISURE` |

Nessun file `-as`. Remote_id dei dataset **generici** (senza `_c1`): il cron li
legge per remote_id fisso e #570 li installa uguali su un tenant C2.

**Schema reale (`art.32-v1.0.schema.json`, fixture locale senza BOM — il file
ANAC inizia con un BOM UTF-8 che rompe `json_decode`)**: `oneOf` sui quattro
rami, quindi ogni file valorizza UN solo ramo; `$schema` obbligatorio;
`costiContabilizzati`/`indaginiServiziInRete` con `minItems: 1` (dataset vuoto =>
JSON omesso, CSV con sola intestazione); `classAction` è un **oggetto singolo**:
la sentenza con data più recente, a parità l'ultima nell'ordine del repository
(scelta fatta sulle righe NON ordinate, come art.20); il CSV le riporta tutte.
Ogni `toJson*()` valida l'output con `JsonSchemaValidator` prima di restituirlo
(come art.23): `Url` ha anche `format: uri`, che rifiuta spazi e lettere
accentate non codificate — un `url_sentenza` o un link del Documento così fa
fallire l'export invece di pubblicare un JSON che ANAC rifiuta.

**Righe escluse**: anno (cc/qs) o data sentenza (ca) mancante, scritto male,
impossibile o anteriore al 2000 => riga fuori da CSV e JSON, export riuscito,
messaggio nel banner del redattore (`messaggioRigheEscluse()`, come art.26-27).
Regola uguale in tutti gli schemi, vedi "Regole per date e anni". Date accettate: `g/m/aaaa` e `gg/mm/aaaa` (vedi "Regole per date e anni"); output sempre `gg/mm/aaaa`. Ordinamento CSV per anno
/ data crescente con l'indice originale come tie-break (`usort` di PHP 7.4 non
è stabile). `costi` arriva dal tipo `amount` già normalizzato: solo `trim()`
(il pattern `Importo` accetta anche `120000,55`, il separatore delle migliaia
lo garantisce il dataset, non lo schema).

**`art.32-cs`** (`fetchCartaServizi()`): `document` nel subtree della pagina
che dichiara `art.32-cs` (nessun fallback a un dataset), `publication_start_time`
più alto, a parità `published` poi id più alto. URL via
`DocumentFileResolver::resolveUrlAndFingerprint()`: file -> primo allegato ->
link esterno; nessuno dei tre, oppure url non http(s) valido (es. link
`www.ente.it/carta.pdf`) => eccezione con il nome del Documento (banner). Nessun Documento nel nodo
=> nessuna pubblicazione, nessun errore (come l'organigramma art.13-org).
L'url di `file` (`/content/download/<obj>/<attr>`) non cambia se il file viene
sostituito nello stesso Documento: per questo `publish()` ha un terzo parametro
opzionale `$dataHashSource` e il cron passa CSV + nome del file memorizzato —
nuova versione se cambia il file, non se cambia solo il titolo. Omesso, l'hash
resta sul CSV (tutti gli altri schemi invariati).
**Eccezione nota — file negli allegati**: l'url di `attachments`
(`/ocmultibinary/download/<obj>/<attr>/<versione>/<filename>/file/<nome>`)
contiene il numero di versione dell'attributo, che cambia a ogni nuova
versione del Documento. Il CSV cambia quindi anche se si modifica solo il
titolo => nuova versione della pubblicazione art.32-cs. Comportamento accettato
(il link pubblicato resta corretto e punta al file corrente); vale solo
quando il Documento non ha `file` e usa il primo allegato.

**Visibilità in pagina**: `HideExportIfEmpty[]` per `art.32-cc`/`qs`/`ca`
(`content_trasparenza.php::isDatasetEmpty()`, cache per remote_id — prima era
`isBilancioDatasetEmpty()` con due proprietà fisse per art.29) e
`DatasetVisibility::datasetRemoteIdsForSchema()` (dataset privato => link
nascosto). `art.32-cs` non è in `HideExportIfEmpty`: se il Documento viene
rimosso il link all'ultimo export pubblicato resta in pagina.

Test: `tests/test_art32_serializer.php`, `tests/test_art32_json_schema.php`
(logica pura, immagine cms per il vendor), `tests/test_art32_carta_servizi_url.php`,
`tests/test_art32_wiring.php` (kernel).

### `Art42Serializer` — Interventi straordinari e di emergenza (cms#530), nessun file a dataset vuoto

Art. 42 d.lgs. 33/2013. Schema ad adesione volontaria, **solo profilo C1**: solo amministrazioni ex art. 2-bis co.1, "nei limiti in cui adottino tali provvedimenti".

Un solo export CSV+JSON, `art.42` (`ExportPublisher::publish()`), che si ancora alla pagina "Interventi straordinari e di emergenza". La sorgente è il dataset `provvedimenti_straordinari`:
- remote_id generico, come art.32;
- su QA Bugliano il dataset creato a mano ha invece `art42_provvedimenti_straordinari`.

Id ezselection **41**: gli id 36-40 sono riservati ad art.35.

**Schema reale** (`art.42-v1.0.schema.json`, fixture senza BOM):
- `provvedimenti` ha `minItems: 1`;
- `additionalProperties: false` su root e provvedimento;
- 10 campi obbligatori.

Ordine e mappatura sono quelli ANAC, non quelli del dataset: nel dataset `data_adozione` è il primo campo, per la tabella. Le mappature non deducibili dal nome:

| Campo dataset | CSV | JSON |
|---|---|---|
| `soggetto_che_adotta` | `SOGGETTO_CHE_ADOTTA` | `responsabile` |
| `data_adozione` | `DATA` | `dataAdozione` |
| `motivi_deroga` | `MOTIVI_DEROGA` | `motivazioniDeroga` |
| `proroga_termine` | `PROROGA_TERMINE` | `proroga` |

Due refusi dell'esempio ANAC non si replicano:
- l'intestazione `SOGGETTO_CHE_ADOTTA ` con lo spazio finale: si usa senza spazio;
- l'importo `234,5`: il pattern `Importo` richiede due decimali.

Gli opzionali vuoti danno una cella CSV vuota e una chiave JSON **omessa**. Le righe sono ordinate per data di adozione **decrescente**, con l'indice originale come tie-break: è una scelta di prodotto, ANAC non prescrive un ordine.

**Dataset senza righe pubblicabili: nessun file**, né CSV né JSON. È diverso da art.32-cc/qs/ca, che pubblicano il CSV con la sola intestazione: per art.42 lo chiede la issue, e un JSON vuoto non sarebbe valido.
- `publishArt42()` non chiama `ExportPublisher` se `hasRighePubblicabili()` è falso.
- Se il dataset si svuota dopo una pubblicazione, i file già pubblicati restano (storico immutabile) e il link in pagina è nascosto da `HideExportIfEmpty[]=art.42`.
- La frase "L'obbligo di pubblicazione non è applicabile all'amministrazione" la scrive il redattore in `applicabilita`/`applicabilita_specifica`: nessun meccanismo automatico, decisione del 2026-12-03, come art.32.
- **Righe tutte escluse dopo una pubblicazione** (dataset non vuoto, nessuna riga pubblicabile): nessuna nuova versione e il link in pagina resta sull'ultimo file pubblicato, perché `HideExportIfEmpty` guarda solo se il dataset è vuoto (`countSearchableObjects()`, economico in pagina pubblica). Il redattore vede le righe escluse nel banner. Scelta accettata: per nascondere il link si dovrebbe mappare l'intero dataset a ogni rendering della pagina.

**Non adesione** (decisione del 2026-12-03, come art.32): il binding `schema_pubblicazione` non è obbligatorio. Senza binding, l'export si ancora al nodo del dataset (`anchorForSchema()`), quindi l'ente che non aderisce:
- non installa il modulo, oppure
- rende privato il dataset: il cron lo salta e il link in pagina viene nascosto (`DatasetVisibility`).

Togliere `art.42` dalla pagina **non basta** a fermare l'export.

**Righe escluse** (fuori da CSV e JSON, export riuscito, segnalate nel banner con `numero (data)`):
- un campo obbligatorio vuoto, caso possibile solo da import o API perché il dataset li ha `required`;
- una data presente, inclusa la proroga, non valida (scritta male, impossibile, anteriore al 2000): vedi "Regole per date e anni".

Deviazione voluta da art.32: si controllano prima gli obbligatori vuoti su tutta la riga (esclusione), poi le date (esclusione), infine importi e link (eccezione). Un `provvedimento` vuoto esclude quindi la riga, mentre in art.32 un `url_sentenza` vuoto fa fallire l'export.

Le righe mappate sono calcolate una sola volta per istanza: `hasRighePubblicabili()`, `toCsv()` e `toJson()` lavorano sullo stesso insieme, e la callback del cron non restituisce mai `null`. Si evita così un CSV senza JSON: `publish()` con callback `null` scrive il solo CSV.

**Export fallito** (eccezione con numero del provvedimento e nome del campo):
- un link `provvedimento` non `http(s)` valido, controllato su ogni riga, non solo nel JSON; lo schema è minuscolo, come il pattern `Url` che è case-sensitive (`HTTPS://` è rifiutato);
- un importo che non rispetta il pattern `Importo`: arriva solo da dati scritti saltando il normalizer del tipo `amount`. L'errore riporta numero e campo, non l'indice generico del validator.

Gli importi arrivano dal tipo `amount`, già normalizzato: non si rinormalizzano, ma si verifica il pattern riga per riga. Il JSON è comunque validato con `JsonSchemaValidator`.

Il nodo di ancoraggio è dato da `anchorForSchema()` (ex `art32AnchorFor()`, condivisa con art.32): la pagina che dichiara lo schema, altrimenti il nodo del dataset.

Test:
- `tests/test_art42_serializer.php` e `tests/test_art42_json_schema.php`: logica pura, immagine cms per il vendor;
- `tests/test_art42_wiring.php`: kernel; il cron non è includibile, quindi `publishArt42()` si verifica end-to-end.

## Regole per date e anni (uguali per tutti gli schemi)

Un solo punto di verità: `DateRules`, `InvalidDateException`, `ExcludedRows`. Nessun serializer ha più la propria
`normalizeData`/`ANNO_MINIMO`/`checkdate`.

| Regola | Valore |
|---|---|
| Formati di data ammessi in ingresso | `g/m/aaaa` e `gg/mm/aaaa`, solo questi (niente ISO, niente timestamp, niente sole cifre come `20250610`) |
| Data che deve esistere | sì (`checkdate`: `31/02/2025` e `29/02/2100` sono scartate) |
| Anno minimo | 2000 per date e anni (requisito ANAC: `Anno` minimo 2000, pattern `Data` anni `[2-9]\d{3}`) |
| Anno | quattro cifre, da 2000 (`parseAnno`); `abc`, `20255`, `2025.0`, `-3` sono errori |
| Uscita | data sempre `gg/mm/aaaa`; anno intero |
| Riga con data/anno sbagliato | **esclusa** dai file (CSV e JSON), export riuscito, avviso al redattore nel banner (`ExcludedRows::message()`, max 10 righe elencate) |
| Valore fuori vocabolario, importo, link non valido | resta eccezione: l'export dello schema fallisce (non cambia) |

- **Ordine dei controlli in una riga**: prima la data/l'anno (se sbagliato la riga si esclude comunque), poi il resto
  (vocabolario, importo, link), che può far fallire lo schema. Art.42 controlla prima i campi obbligatori vuoti.
- **Anno obbligatorio** (art.26-27): vuoto o scritto male = riga esclusa e segnalata (richiesto dallo schema ANAC).
- **Non toccata la validazione dei dataset** (`occustomfind`, `OpendataDatasetDateValidator`): le regole sono solo
  sull'export. Un dato storico con data errata esce dai file finché il redattore non lo corregge.
- **Schemi coperti**: art.4-bis, 12 (scadenzario e atti generali), 20, 26-27, 29, 31 (Corte dei conti), 32, 39, 42.
  Art.13/35 non hanno date. Art.23 e i documenti di art.12 partono da date di contenuti (timestamp), non da stringhe di dataset.
- **Per aggiungere uno schema**: usare `DateRules::parseData`/`parseAnno`, intercettare `InvalidDateException`,
  registrare la riga in `ExcludedRows` e, nel cron, `ExportErrorTracker::recordError()` con `messaggioRigheEscluse()`
  dopo la pubblicazione riuscita (come art.32). Aggiungere il caso a `tests/test_anac_date_uniformity.php`.
- **Test**: `tests/test_anac_date_rules.php`, `tests/test_anac_excluded_rows.php` e `tests/test_anac_date_uniformity.php`
  (stessa tabella di valori, stesso esito in ogni schema). Logica pura, nessun kernel.

## Gestione errori e casi limite

### Le due eccezioni di dominio, e cosa succede davvero quando scattano

| Eccezione | Quando | Dove viene lanciata |
|---|---|---|
| `MissingCodiceFiscaleException` | Codice fiscale non compilato nei contatti Homepage, oppure compilato ma non 11 cifre numeriche | `IntestazioneProvider::getAmministrazione()` — **prima ancora di leggere una sola riga del dataset**, perché l'intestazione è comune a tutto l'export |
| `InvalidVocabolarioException` | Categoria/tipologia/beneficiario di UNA riga non corrisponde a nessuna voce del vocabolario ANAC (case/spazi-insensitive) | `Art4BisSerializer::matchVocabolario()`, chiamata da `mapItem()` dentro il loop di `toCsv()`/`toJson()` |
| `EmptyExportException` | Un array richiesto non vuoto dallo schema JSON ANAC (`minItems: 1`) risulterebbe vuoto — es. `datiSuiPagamenti` (art.4-bis) o `organi` (art.13) | `Art4BisSerializer::toJson()`, `Art13Serializer::toJson()` — dopo aver risolto i dati, prima di costruire l'output |

Ogni `publishXXX()` in `cronjobs/anac_export.php` è avvolto nel proprio
`try/catch (\Exception $e)` (un fallimento su uno schema non deve bloccare
gli altri): logga con `eZDebug::writeError()` + `$cli->error()`, quindi
visibile nei log del cron, non silenzioso.

Conseguenze concrete, non ovvie:

- **Tutto-o-niente per schema**: se anche una sola riga su mille ha un
  beneficiario scritto male, l'intero export (CSV e JSON) di quello schema
  fallisce — non viene generato un file parziale con le righe buone. Il file
  `-latest` esistente resta quello vecchio (non si aggiorna, ma non si rompe
  nemmeno: `ExportPublisher::publish()` non viene mai raggiunto perché il
  serializer lancia prima di restituire csv/json).
- **Banner errori per i redattori (non una notifica attiva)**: il cron
  logga l'errore e lo traccia con `ExportErrorTracker` (`eZSiteData`, una
  riga `anac_export_error_<schema>` per schema, sovrascritta a ogni nuovo
  errore e cancellata dopo una pubblicazione riuscita). `getAnacExports()`
  (`content_trasparenza.php`) lo espone, **solo a utenti loggati**, nel blocco
  "Schemi pubblicazione ANAC" della pagina di trasparenza: banner rosso con
  l'elenco degli schemi falliti, il messaggio, la data dell'ultimo tentativo e
  quella del prossimo (01:00/15:00). Non arriva nessun alert a chi non apre la
  pagina: un export fallito resta silenzioso per chi non la guarda. Coperti
  tutti gli schemi del cron (4-bis, 12, 13, 20, 23, 26-27, 29, 31, 32, 36). Un
  `EmptyExportException` su uno schema elencato in `[Trasparenza]
  HideExportErrors[]` ("nessun dato", non un errore di validazione - oggi
  `art.13-pa`, `art.13-se` e `art.4-bis`) viene solo loggato, mai mostrato nel banner. Un
  dataset nascosto (non pubblico) viene saltato senza errore. Test:
  `tests/test_anac_export_error_tracker.php`.
- **Un errore sul codice fiscale (comune a tutti gli schemi) blocca TUTTI gli
  export**, non solo quello in corso — `IntestazioneProvider` è condiviso.
- **Scartare la singola riga malformata e pubblicare comunque le altre non è
  implementato** (rischio opposto: dato mancante silenziosamente, non errore
  bloccante ma incompletezza non segnalata) — il comportamento è
  deliberatamente tutto-o-niente per schema.

### `ExportPublisher` — comportamento silenzioso da conoscere

- **Idempotenza vera**: chiamare `publish()` più volte con lo stesso
  contenuto (hash identico) è un no-op completo — non riscrive i file, non
  tocca gli url alias. Chiamare il cron più volte al giorno per sicurezza non
  ha controindicazioni.
- **`$rootNodeId` che non risolve a un nodo valido fallisce in silenzio**:
  `publishUrlAlias()` fa solo `return` se `eZContentObjectTreeNode::fetch()`
  non trova il nodo — **il file viene comunque scritto su cluster storage**,
  ma resta senza url pubblico, senza nessun errore/warning. Scenario reale in
  cui questo capita: un ente ha ancora il vecchio modulo monolitico
  `anac-495-2024` (non ha `trasparenza-c1`), quindi il nodo con remote_id
  `dati_sui_pagamenti` esiste con un `node_id` diverso o addirittura con un
  layout diverso — se il cron gira con un node id sbagliato/non aggiornato
  per quel tenant, non si accorge di nulla. Da tenere a mente per un rollout
  multi-tenant a scaglioni.
- **Cluster storage, non filesystem**: `eZClusterFileHandler` astrae se il
  backend è locale o DB/S3 (`--embed-dfs-schema`) — in locale il file può non
  esistere su disco reale pur risultando `exists()` vero (in un ambiente che
  pure gira in cluster mode DFS, `file_exists()` sul path grezzo può dare
  `no` mentre `eZClusterFileHandler->exists()` dà `yes`). Non usare mai
  `file_exists()`/`file_get_contents()` diretti su questi path.

### Modulo `anac_export/file.php` — cosa restituisce e quando

- Filename non valido o con caratteri fuori whitelist (`[a-zA-Z0-9_.\-]`) o
  file non trovato su cluster storage → HTTP 404 (`eZError::KERNEL_NOT_FOUND`,
  non 410). Un 410 indica sempre `KERNEL_ACCESS_DENIED` (bug #2 sopra), non
  "file assente" — i due casi sono distinguibili dal codice HTTP.
- `basename()` sul parametro `Filename` prima di costruire il path: previene
  path traversal (`../../altra_cartella`) sul cluster storage, dato che il
  parametro arriva da URL pubblica non autenticata.
- Nessun controllo di accesso applicativo oltre alla policy di ruolo — a
  differenza di `ocexportas` (che nel costruttore di `AbstarctExporter` fa
  anche un controllo `checkAccess()` applicativo in aggiunta alla policy),
  qui non serve: sono dati obbligatoriamente pubblici, non c'è nessuna
  limitazione da applicare oltre "chiunque può leggerli".

## Cosa manca (non ancora costruito)

- **Artt. 26-27 — profilo C2**: rimandato al 2027, già tracciato in
  cms#555 — non duplicato qui. `Art2627Serializer` copre oggi solo C1.
- **Cron/wiring**: copre art. 4-bis, art. 13 (C1 e C2) e art. 31 (C1 e C2)
  (`openpa_bootstrapitalia/cronjobs/anac_export.php`, registrato sotto
  `[CronjobPart-changesection]` in `settings/cronjob.ini.append.php` —
  scelta provvisoria: gruppo con semantica sbagliata ma zero costo
  infrastrutturale aggiuntivo sul cron SaaS, `CONCURRENCY=2` su ~600 tenant —
  da rivedere con un gruppo dedicato in futuro). `hasAnyAnacExportActive()`
  in cima al file esce subito, senza scansionare `pagina_trasparenza`, sui
  tenant senza nessuno schema ANAC attivo (la maggioranza dei ~600) —
  controlla sia `schema_pubblicazione` sia l'esistenza del dataset
  `dati_sui_pagamenti` (l'art.4-bis non dipende da `schema_pubblicazione`,
  vedi sopra: senza questo secondo controllo un sito con solo l'art.4-bis
  attivo verrebbe saltato per errore).
- **#479, retention (cosa succede ai file dopo i 5 anni dell'obbligo di
  conservazione)**: **nessuna rimozione automatica per ora**. Il rischio di
  cancellare per errore un dato ancora dovuto è più grave del costo di tenere
  file in più - un meccanismo di retention andrà deciso/implementato solo
  quando il primo schema arriverà davvero a 5 anni di storico reale. Non
  implementato, nessun codice a riguardo. Il termine di conservazione
  dichiarato (`termine_pubblicazione`) non è uniforme tra le pagine: una
  futura retention andrebbe letta da quel campo, non codificata come
  costante fissa.
- **#479, indicizzazione (le versioni storiche vanno escluse dai motori di
  ricerca?)**: non deciso formalmente. I link allo storico nel template sono
  `<a href>` server-side, quindi raggiungibili da un crawler anche a pannello
  "Versioni precedenti" chiuso - le versioni superate sono di fatto
  scrapabili quanto la versione corrente. La Guida ANAC vieta di limitare
  l'accesso dei crawler alla sezione Amministrazione Trasparente in
  generale, e #479 stesso richiede un "indice o elenco delle versioni
  raggiungibile dal nodo AT" per assolvere l'obbligo di conservazione
  quinquennale (art. 8 co. 3 d.lgs. 33/2013) in modo utile: questo depone a
  favore di **non** aggiungere `noindex`/`robots.txt`, coerente sia col
  divieto sui crawler sia con l'obbligo di raggiungibilità. Resta comunque il
  punto con meno appiglio normativo dei cinque elencati in #479 - nessun
  `noindex`/`robots.txt` implementato per i file datati non-`-latest`.
- **Validazione JSON Schema ANAC sugli schemi PRE-ESISTENTI** (art.4-bis/13/
  20/31): resta un controllo manuale in QA, nessuna validazione automatica
  nel codice (decisione esplicita, non un gap dimenticato) - non retrofittata
  da art.23, che invece valida automaticamente (vedi `JsonSchemaValidator`
  sotto, sezione "art. 23").
- **Rendering live "Articolazione degli uffici" (art.13-op/oa/rif): costo
  per ufficio**. Misurato in locale: circa 22 ms per ufficio per ogni
  visita (responsabile 11 ms via `OpenPARoles`, una ricerca Solr per i figli
  8 ms, testo delle competenze 2 ms, URL 1 ms), moltiplicato per tre tabelle
  e per il numero di uffici: su un tenant con molte organizzazioni di prova la
  pagina superava i 60 secondi (taglio di traefik/Varnish, risposta 503).
  Interventi: (1) un'unica istanza di `Art13Serializer` per richiesta
  (`Art13Serializer::shared()`, usata dai fornitori) cosi' le tre tabelle
  condividono cache e mappa dei figli; (2) i figli di ogni ufficio non si
  cercano piu' con una query Solr per organo: `getChildIdsByParent()` costruisce
  una volta sola la mappa padre => figli con una query Solr che restituisce
  solo gli id delle strutture amministrative (`SolrQueryReader::fetchIds()`) piu'
  una query SQL sulle relazioni `hold_employment`, caricando gli oggetti solo
  per gli uffici visitati. L'output e' identico a prima; i figli sono ordinati
  per id. Il responsabile (`OpenPARoles`) non e' stato toccato: una ricerca per
  ufficio, con i suoi filtri e ordinamenti.

## art. 23 - Provvedimenti amministrativi (cms#489), solo C1

Export art. 23 d.lgs. 33/2013 (Allegato 7, Delibera ANAC 495/2024, schema ad
adesione volontaria), `Art23Serializer` + `PageProvvedimentiProvider`. Unifica
due vecchie pagine statiche ("Provvedimenti organi indirizzo politico",
"Provvedimenti dirigenti") in un'unica pagina "Provvedimenti", con due
tabelle live-rendering (organi/dirigenti) + export CSV+JSON. Controparte
content model/installer: `installer/modules/trasparenza-c1/CLAUDE.md`.

**Fonte dati: `document` taggato `document_type`, nessun dataset** -
stesso principio già in uso per `art.31-oiv`/`art.31-or` (vedi sopra,
`fetchDocumentsByKeys()`/`PageArt31DocumentiProvider`), diverso da
art.4-bis/art.20/art.12/art.36 (tutti ancorati a un oggetto `dataset`).
`fetchProvvedimenti()` fa una query Solr `subtree [RootNode]` (tutto il
sito, non solo sotto "Provvedimenti" - stesso motivo già documentato per
`art.13-rif`/OIV: un provvedimento tracciato con questo tag va trovato
ovunque sia pubblicato) filtrata su `raw[subattr_document_type___tag_ids____si]`
per i tag id risolti da `resolveTagMap()`.

**Risoluzione tag: 14 `remote_id` hardcoded, NON keyword/tree-walk** -
`Art23Serializer::REMOTE_ID_TO_INFO` mappa ogni `remote_id` di tag
`document_type` (ramo "Atto amministrativo" della tassonomia standard
preesistente, verificato su `installer/tagtree_csv/documenti.csv`) a
`['denominazione' => ..., 'group' => 'organi'|'dirigenti']` - stesso pattern
già in uso in `Art31Serializer::TAG_REMOTE_ID_TO_KEY`. **Correzione rispetto
a una bozza precedente del design**: una prima versione del piano proponeva
di risalire la tassonomia per keyword a partire da un singolo tag radice
noto ("Atto amministrativo"), risolvendo "Decreto"/"Determinazione"/
"Deliberazione"/"Ordinanza" per corrispondenza testuale. Scartato
esplicitamente (segnalato dal project owner prima dell'implementazione):
il `keyword` di un tag è l'etichetta mostrata al redattore, modificabile da
backend - un matching per testo fallirebbe silenziosamente a una rinomina
anche minima del tag, senza nessun errore visibile. Il codice realmente
scritto usa quindi `remote_id` fissi (stabili, non rinominabili dal
redattore), risolti una sola volta per istanza (`resolveTagMap()`,
memoizzato in `$tagMap`) via `eZTagsObject::fetchByRemoteID()` - un
`remote_id` che non risolve più a un tag esistente viene saltato, non
blocca l'intero export.

**Include anche i sinonimi di ciascun tag** - `tagtree_csv/documenti.csv`
(colonna `synonyms_it`) dà un sinonimo a tutti e 13/14 i tag (es. "Decreto
sindacale" per "Decreto del Sindaco"), ed `eztags.ini` ha `IndexSynonyms:
enabled` (non sovrascritto): `ezfSolrDocumentFieldeZTags::processTag()` a
quel punto NON normalizza un tag sinonimo al suo tag principale prima di
indicizzare - un documento taggato col sinonimo viene indicizzato con l'id
DEL SINONIMO, un id diverso da quello del tag principale. Senza
l'espansione (`resolveTagMap()` include anche `getSynonyms()` di ogni tag,
stessa denominazione/group del principale) quei documenti sparivano
silenziosamente - trovato dalla review finale whole-branch.

**Tag padre generico (es. "Deliberazione" da solo, senza specificare quale
organo)** - confermato con Marco di includerli (2026-11-24). Dei 4 tag
padre ("Decreto" id 66, "Deliberazione" id 69, "Determinazione" id 76,
"Ordinanza" id 79, tutti figli diretti di "Atto amministrativo"), solo
**"Deliberazione" è stato aggiunto**: è l'unico non ambiguo, perché TUTTI i
suoi 7 figli nella tassonomia sono `organi` (nessun "Deliberazione del
Dirigente" esiste) - verificato su `tagtree_csv/documenti.csv`. Gli altri
tre (`Decreto`/`Determinazione`/`Ordinanza`) hanno ENTRAMBI un figlio
`organi` ("del Sindaco") e uno `dirigenti` ("del Dirigente"): un documento
taggato col solo padre generico non dice a quale dei due gruppi appartenga
- **deciso con Marco (2026-11-24): esclusi per scelta conservativa**, restano
fuori da `REMOTE_ID_TO_INFO` - un documento taggato con uno di questi tre
tag generici non compare nell'export finche' non viene ritaggato con un
figlio specifico ("del Sindaco"/"del Dirigente"), piuttosto che rischiare
una classificazione errata.

**Le due vecchie pagine, ritirate con stato privato + redirect 301** -
`BootstrapItaliaInstallerUtils::hideContentWithRedirect()`
(`openpa_bootstrapitalia/classes/BootstrapItaliaInstallerUtils.php`), nuovo
meccanismo riusabile e **primo caso d'uso in questo progetto di "ritiro
pagina con redirect"** - diverso da tutte le altre pagine ANAC già scritte
(OIV, Organi di revisione, Articolazione degli uffici, ecc.), che restano
sempre attive e non vengono mai nascoste. Il metodo (invocato due volte
dall'installer, una per pagina legacy):

- Idempotenza verificata su un'evidenza specifica del nodo sorgente
  (assenza del suo alias "naturale" `eznode:<source>`), non su "è già
  privato" da solo - un oggetto può essere privato per tutt'altro motivo
  prima che questo step giri mai, e fermarsi solo su quello lascerebbe la
  pagina nascosta ma mai redirezionata.
- Rimuove l'alias naturale del nodo sorgente (`eZURLAliasML::removeByAction()`)
  PRIMA di scrivere il redirect - altrimenti `storePath()` rifiuta di
  sovrascrivere un'entry `is_original=1` già occupata.
- Passa l'id della riga alias **già esistente** del nodo target come
  `linkID` a `storePath()` (non `false`): verificato empiricamente che
  passare `false` fa sì che `storePath()` interpreti la chiamata come "il
  nodo target si è spostato qui" e **storicizzi l'alias reale del target**,
  trasformandolo a sua volta in redirect - comportamento distruttivo evitato
  passando l'id della riga `is_original=1` del target, che crea invece una
  entry `is_alias=1` indipendente (redirect 301 vero, mai tocca l'alias del
  target).
- Rischio noto e accettato (non mitigato): una ripubblicazione futura della
  pagina legacy potrebbe rigenerare il suo alias naturale e sovrascrivere il
  redirect - nel caso peggiore si vede "accesso negato", mai il contenuto
  rimesso online per errore.

**Tre identificativi**: `art.23-org` (CSV, organi di indirizzo politico),
`art.23-altra-tipologia` (CSV, dirigenti), `art.23` (JSON combinato, blocchi
`provvedimentiOrganiPolitici`/`provvedimentiDirigDiAltraTipologia`, ciascuno
omesso se vuoto) - stesso principio di `art.13-pa`: il JSON ha un
identificativo proprio, indipendente dai CSV, con la propria
pubblicazione/versione/tracking. Formato CSV (`DATA;NUMERO;DENOMINAZIONE;
OGGETTO;STRUTTURA_RESPONSABILE;PROVVEDIMENTO;ALLEGATO`) verificato
sull'esempio reale ANAC - più allegati per lo stesso atto producono righe
ripetute (una per allegato), non una colonna multivalore. `provvedimento`/
`allegati` compaiono solo se il `document` sorgente è pubblico
(`isPublic()`); la riga resta comunque con gli altri campi valorizzati
anche per un documento non pubblico.

**Nuova validazione JSON Schema generica**: `JsonSchemaValidator`
(`classes/anac/JsonSchemaValidator.php`), basata su
`justinrainbow/json-schema` (già risolta nel `composer.lock` condiviso come
dipendenza transitiva di `erasys/openapi-php`/`ocopenapi`, solo dichiarata
esplicitamente nel `require` di questa estensione). Valida contro fixture
locali committate in `classes/anac/schema/` (`art.23-v1.0.schema.json` +
`commons-v1.0.schema.json`), **mai scaricate via HTTP a runtime** - un
export che gira su ~600 tenant non deve dipendere dalla raggiungibilità di
`guida-servizi.anticorruzione.it`, e un cambio di contenuto lato ANAC non
deve alterare silenziosamente cosa viene validato. I `$ref` di `commons`
sono URL **assolute** (es. `https://guida-servizi.anticorruzione.it/.../
commons-v1.0.schema.json#/definitions/Data`), non path relativi - vengono
risolti pre-registrando il contenuto locale in una
`JsonSchema\SchemaStorage` sotto lo stesso `$id` assoluto referenziato dallo
schema specifico, così la risoluzione non genera mai una richiesta di rete.
`Art23Serializer::toJson()` chiama `JsonSchemaValidator::validate()` prima
di restituire il JSON, lanciando `InvalidAnacSchemaException` se non
conforme. **Pensata da subito riusabile per futuri schemi** (il nome dello
schema non è hardcoded nel validator), ma **non retrofittata sugli schemi
già scritti** (art.4-bis/13/20/31) - per quelli la validazione resta un
controllo manuale in QA, gap noto e invariato da questo lavoro (vedi "Cosa
manca" sopra).

**`provvedimentiDirigDiSceltaContraente` omesso**: fuori scope - nessun
attributo oggi distingue una determina di scelta del contraente da
un'altra determina generica, stesso principio di esclusione già visto
altrove nel progetto (es. "Ufficio dirigenziale" vs un campo dedicato
mancante). Il `contenuto_obbligo` patchato sulla pagina "Provvedimenti"
rimanda invece alla sotto-sezione "Bandi di gara e contratti" per assolvere
quello specifico obbligo.

**Rendering live**: `PageProvvedimentiProvider` espone le righe di
`Art23Serializer::getOrgani()`/`getDirigenti()` come JSON "piatto" per le
due tabelle della pagina "Provvedimenti" (registrato in
`LiveRenderingRegistry` sotto `art.23-org`/`art.23-altra-tipologia`), stesso
principio di `PageArt31DocumentiProvider` - **mai** `provvedimento`/
`allegati` in tabella (confermato: solo nell'export), solo i campi comuni +
`anno`/url della pagina del documento. `data`/`numero`/
`strutturaResponsabile` sono delegati a
`Art23Serializer::resolveDataNumero()`/`resolveStrutturaResponsabile()`
(resi pubblici apposta) invece di essere ricalcolati nel provider - una
copia duplicata qui era già divergente da quella del serializer (`numero`
`null` qui, stringa vuota là) prima di un fix della review finale
whole-branch. La colonna Data della tabella ordina su un valore `sort`/
`type` ortogonale (timestamp), non sulla stringa `gg/mm/aaaa` - altrimenti
DataTables la tratterebbe come testo (ordine per giorno del mese, non
cronologico).

**Scalabilita' (migliaia di provvedimenti) - due meccanismi distinti**:
`fetchProvvedimenti()` conserva un `eZContentObject` per riga (circa 245 KB
con gli attributi): oltre circa 2.000 atti si supera `memory_limit` (512 MB)
e a 10.000 servono 2-3 GB e oltre un minuto, sia nella pagina sia nel cron.
- **Tabella nella pagina: paginazione lato server.** Gli schemi in
  `LiveRenderingRegistry::SERVER_SIDE_GROUPS` (`art.23-org`,
  `art.23-altra-tipologia`) non incorporano righe: la pagina contiene solo le
  opzioni dei filtri (faccette Solr, `Art23Serializer::getFilterOptions()`) e
  DataTables in modalita' `serverSide` chiede ogni pagina alla view
  `anac_export/live_rows` (stessa funzione di permesso di `file`, quindi
  accessibile all'utente Anonymous). `Art23Serializer::searchPage()` traduce
  in Solr filtri (tipologia, ufficio per id, anno, periodo), ricerca testuale
  (parole tutte obbligatorie, testo ripulito da ogni carattere che potrebbe
  alterare la query), ordinamento (solo Data e Oggetto; le altre colonne non
  sono ordinabili) e paginazione: costo proporzionale alla pagina, non agli
  atti. Il filtro per data usa `publication_start_time` e, solo se la classe
  `document` ha `act_date` (modulo albo-pretorio), anche quello, in unione.
  **Attenzione**: il testo libero va passato come PRIMO ARGOMENTO di
  `eZSolr::search()`; la clausola `q = '...'` del linguaggio di query viene
  ignorata.
- **Export del cron: righe semplici a blocchi.** `fetchProvvedimentiPerExport()`
  legge con `SolrQueryReader::eachObject()` e trasforma ogni documento subito in
  una riga semplice (provvedimento/allegati gia' risolti, chiave `riga`),
  scartando l'oggetto: memoria costante (circa 5 KB per riga). Stesso CSV e
  stesso JSON di prima (test `test_art23_export_rows_streaming.php`).

**Etichette come nel CSV ANAC (ticket 32715, 2026-12-21)**: nelle due tabelle art.23 (intestazioni e filtri) "Tipologia" e "Ufficio" sono "Denominazione" e "Struttura responsabile" (`DENOMINAZIONE`/`STRUTTURA_RESPONSABILE` del CSV). I termini `Type`/`Office` restano per le altre tabelle.

**Filtro "Periodo" (Dal/Al)**: filtra su `dataTimestamp` (la stessa data
mostrata in colonna "Data" - `act_date`/`data_di_firma`, fallback a
`publication_start_time` solo se mancano entrambi), **non** sulla finestra
di pubblicazione del Documento (`publication_start_time`/
`publication_end_time`). Una prima versione filtrava su quella finestra
(coerente con lo spec originale, §2: "Periodo: filtro ... su
`publication_start_time`/`publication_end_time` del Documento") ma produceva
righe apparentemente fuori range (es. "Data" 01/04/2026 dentro un filtro
30/10-19/11) perché un documento può essere ripubblicato in un momento
diverso dalla sua data d'atto - cambiato su richiesta esplicita di Marco
dopo averlo notato in QA locale. `pubblicazioneInizio`/`pubblicazioneFine`
rimossi da `PageProvvedimentiProvider::flattenRows()`, non più usati da
nessun consumer.

**Filtri Tipologia/Ufficio/Anno: accessible-autocomplete, non `<select>` nudo**
- stessa libreria già usata da `opendata_remote_gui.tpl`/`ricerca_luoghi.tpl`/
`search_people_by_role.tpl` (via `jquery.opendata_remote_gui.js`) per i filtri
a faccette - richiesto da Marco per uniformare lo stile e aggiungere la
digitazione per filtrare (utile su enti con molte unità organizzative).
Inclusione via `{ezscript_require(array('accessible-autocomplete.min.js'))}`/
`{ezcss_require(array('accessible-autocomplete.min.css'))}` (mai un
`<script src>`/`<link>` diretto: un primo tentativo con tag diretti caricava
sì libreria e CSS, ma non bastava - vedi sotto) e configurazione identica a
quella già in uso (`displayMenu: 'overlay'`, `autoselect: false`,
`dropdownArrow` disabilitata) invece di inventarne una propria, per lo stesso
motivo. `enhanceArt23Select()` in `live_rendering_blocks.tpl` (fondo file)
chiama `accessibleAutocomplete.enhanceSelectElement()` DOPO aver popolato le
`<option>` (la libreria legge lo stato del `<select>` in quel momento);
`onConfirm` imposta `option.selected` e fa `trigger('change')` esplicito -
il default della libreria NON spara un evento `change` su una modifica fatta
da JS, quindi senza quel trigger i filtri smetterebbero di funzionare
scegliendo un valore dall'autocomplete.

**`fetchProvvedimenti()`: lettura completa e bypass della policy Anonymous**
- senza un limite esplicito la ricerca Solr applica la paginazione di default
(10 risultati), troncando silenziosamente CSV/JSON/tabelle a 10 atti su
qualunque ente reale (stessa trappola del ticket 32491, art.31). La lettura
passa ora da `SolrQueryReader::fetchObjects()` (blocchi da 100 fino a
esaurire i risultati, nessun tetto): il vecchio `limit 1000` scritto a mano
avrebbe troncato un ente con piu' di 1000 atti. Senza `'Limitation' => ['accessWord' => 'yes']`
(passato come terzo parametro dell'helper; **non** `[]`, vedi sotto), `eZSolr::search()` applica la
policy dell'utente corrente - il cron gira come Anonymous (nessun login
esplicito in `cronjobs/anac_export.php`), il cui ruolo limita
`content/read` ai soli `privacy.public`: i provvedimenti privati
sparivano del tutto dalla query invece di restare in riga senza
`provvedimento`/`allegati` (il comportamento voluto, gia' garantito da
`isPublic()`). Trovati dalla review finale whole-branch, verificati dal
vivo (10->29 righe, e tracciando `eZSolr::search()` ->
`policyLimitationFilterQuery()` nel kernel ezfind).
Anche un `sort` esplicito (`publication_start_time`, poi `published` come
tiebreaker) - senza, l'ordine dipende dall'ordine interno dell'indice
Solr, che puo' cambiare a ogni reindicizzazione e generare una versione
datata spuria nel CSV (l'hash di `ExportPublisher` include l'ordine delle
righe). **`Limitation => []` non basta**: ezfind con un array vuoto non applica il
filtro di policy (`accessWord` = yes), ma `eZSolrExternalDataAware::search()`
(`classes/extraindex/`) scarta comunque ogni risultato che l'utente corrente
non puo' leggere (`can_read`) a meno che `Limitation` contenga la chiave
`accessWord` - con `[]` un visitatore anonimo non vedeva i provvedimenti non
pubblici, che devono restare in elenco (tabella live senza link, export senza
file/allegati). Serve `['accessWord' => 'yes']`. Test:
`tests/test_art23_fetch_provvedimenti_more_than_default_limit.php`.

**Quali provvedimenti non pubblici restano in elenco** - un Documento non
pubblico e' elencato SOLO se ha il booleano `private_after_publication_end_time`
attivo (andato privato per logica dell'albo, regola di cambio stato
`set_private_by_publication_end_time`): resta in elenco senza link/allegati.
Un privato senza flag (reso privato a mano dal redattore) o non ancora
pubblico e' escluso; i pubblici sono sempre inclusi. Il filtro e' nella query
Solr (`Art23Serializer::buildVisibilityClause()`: `meta_object_states_si` =
stato `privacy.public` OR `attr_private_after_publication_end_time_b` = true),
quindi vale per export, tabella live, totali e filtri. Test:
`tests/test_art23_private_visibility.php`.

**`hideContentWithRedirect()`: guardia sui figli** - se una delle due
pagine legacy ha figli reali nell'albero (`childrenCount(false) > 0`), lo
step imposta solo lo stato privato e SALTA la rimozione dell'alias/il
redirect, loggando un errore per verifica manuale - `removeByAction()`
cancella la riga alias del nodo sorgente ma non quelle dei figli, il cui
`parent` continua a puntare a un id ormai inesistente, rompendone
silenziosamente l'url pubblico (`eZURLAliasML::fetchPathByActionList()`
non trova più il segmento del genitore). Trovato dalla review finale
whole-branch, verificato con un test dedicato
(`tests/test_hide_content_with_redirect.php`).

## OfficeDirectory: responsabile e recapiti di un ufficio (riusabile)

`classes/anac/OfficeDirectory.php` raccoglie ciò che serve agli export per descrivere un ufficio (classe `organization`): `fetchResponsabile()` / `preloadResponsabili()` (responsabile dal ruolo valido di `office_manager`, con caricamento a blocchi), `fetchContatti()` / `parseContattiMatrix()` (telefono, posta ordinaria e certificata dal suo `online_contact_point`), `contattiCompletiPerSchema()` (telefono + almeno una posta, come vuole `Riferimenti` di commons-v1.0), `normalizeTelefono()`, `relatedObjectIds()`.

Era dentro `Art13Serializer` (metodi privati): estratto per riusarlo negli altri schemi che parlano di uffici (art.35: ufficio responsabile, competente, istanze). Un'istanza per serializer, perché la cache dei responsabili vale per tutto l'export.

⚠️ `parseContattiMatrix()` aggiunge ai contatti le chiavi `denominazione` e `id`, che servono solo al rendering live e alla deduplicazione e **non devono finire in un JSON pubblico**: chi lo riusa per un JSON le filtra esplicitamente (vedi `Art13Serializer::sanitizeUfficioPerJsonSchema()`).

Una classe nuova in `classes/anac/` richiede di rigenerare la mappa delle classi (`php bin/php/ezpgenerateautoloads.php -e`), come tutte le classi dell'estensione.

## art.35 - Tipologie di procedimento (cms#487, solo C1, schema opzionale)

**Fonte:** i contenuti `administrative_procedure` (classe del modulo installer `trasparenza-additional-anac-schemes`) figli della pagina "Tipologie di procedimento". Uffici, persone e orari non si reimmettono: si leggono da `organization`, `online_contact_point`, `place`, `opening_hours_specification`, `public_person`/`time_indexed_role` (riuso di `OfficeDirectory`, vedi sopra).

**File:** `art.35-proc`, `art.35-uff`, `art.35-uff-istanze`, `art.35-uff-sost` (CSV) e `art.35` (JSON unico, validato contro `schema/art.35-v1.0.schema.json`, copia dello schema ANAC). `Art35Serializer` è diviso in lettura dai contenuti (`fetchProcedimenti()`) e parte pura su array (CSV, JSON, orari, validazione), testabile senza database. Cron: `publishArt35()` in `cronjobs/anac_export.php`.

**Regole (decise con Marco):**
- `Dichiarazione sostitutiva` e `Silenzio assenso` sono caselle (`ezboolean`): spuntata = SI, non spuntata = NO. Un menu a tendina partiva già su "Sì" e si lasciava per distrazione.
- Un procedimento non pubblicabile **ferma l'intero schema** con un messaggio che nomina procedimento e campo (recapiti incompleti, ufficio competente senza nominativo del responsabile, né servizio online né tempi di attivazione, ecc.). Mai file con dati incompleti.
- Le relazioni a un solo oggetto (ufficio responsabile, competente, istanze, servizio collegato, titolare del potere sostitutivo): più di un valore è un errore dell'export, mai il primo scelto in silenzio. Il limite si impone anche nel form e nell'import con `openpa.ini [AttributeHandlers] MaxRelations`.
- `infoInoltroIstanze` c'è solo se `application_office` è valorizzato (vuoto = avviato d'ufficio). Indirizzo dal luogo collegato all'ufficio (`has_spatial_coverage` -> `place.has_address`); orari dalla specifica valida oggi (`opening_hours_specification.opening_hours`, sette celle Lunedi..Domenica di testo libero, "9:00-12:00 / 15:00-17:00"). **Un orario non leggibile è un errore**, non uno skip silenzioso. Modulistica = pagina con remote_id `cfd0a916ca48eb7d4a78bb6beb7821f9` (se manca, errore).
- Potere sostitutivo: titolare = persona, ufficio e qualifica dal suo ruolo attuale (`OpenPARoles` su `has_role`: `for_entity` e tag `role`); recapiti della persona (`has_contact_point`) se completi, altrimenti dell'ufficio del ruolo.
- Procedimenti privati o scaduti (stato privacy) non si pubblicano (`DatasetVisibility::isPublic()`).
- I link ai file senza dati si nascondono (`HideExportIfEmpty`, `Art35Serializer::describeSource()`): senza procedimenti i cinque, senza procedimenti su istanza `uff-istanze`, senza potere sostitutivo `uff-sost`.
- Nessun procedimento = `EmptyExportException`, non segnalata nel banner (`HideExportErrors`).

**Test:** `tests/test_art35_serializer.php` (parte pura, 55 verifiche, JSON contro lo schema reale e intestazioni dei CSV come negli esempi ANAC) e `tests/test_art35_fetch_procedimenti.php` (lettura da contenuti reali creati e rimossi a fine test).

**Tabella pubblica:** `PageProcedimentiProvider` (registro `LiveRenderingRegistry`, schema `art.35-proc`; colonne e `render.text()` in `live_rendering_blocks.tpl`). Solo ricerca testuale di DataTables, nessun filtro (decisione di Marco). La denominazione è un link alla pagina di dettaglio del procedimento, resa dal layout della trasparenza con i campi raggruppati dal `classextra` (`attribute_group`; `table_view.show` deve elencare tutti i campi, altrimenti la pagina li esclude: vedi `GestioneAttributi/attributi_da_escludere`; `attribute_group` deve avere anche le voci `sort::<gruppo>`, altrimenti il form di modifica non raggruppa). Una colonna per ogni campo (17); legge solo quei campi, senza le validazioni dell'export; i pagamenti diventano link solo se l'indirizzo è http/https. La classe `administrative_procedure` è esclusa dall'elenco automatico "altri contenuti" in `getExcludeClassesForExtraChildren()` (con il rendering live acceso); la cache della pagina si svuota alla pubblicazione di un procedimento (`ezfIndexLiveRenderingCacheBust`). Test: `tests/test_page_procedimenti_provider.php`.

**Id delle opzioni di `schema_pubblicazione`:** 36-40 (32-35 sono di art.32).
