# Data "Ultimo aggiornamento" delle pagine di trasparenza: analisi e piano

> **Stato (2026-12-22): implementato in locale, da validare su QA.** Task 1, 2, 4 e 5 fatti e provati nel container (vedi «Risultati in locale» in fondo); Task 3 chiuso (limite accettato); restano le misure su QA del Task 0 e la verifica finale del Task 6. Nessun commit ancora.

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** la data "Ultimo aggiornamento" in fondo a ogni `pagina_trasparenza` dice quando è cambiato davvero qualcosa di ciò che la pagina mostra (figli, tabelle con campi, tabelle live, dataset), senza costi che crescano con il numero di contenuti, e la "Data" di pubblicazione sparisce da quelle pagine.

**Architecture:** si riusa `ezcontentobject_tree.modified_subnode`, il campo che eZ aggiorna da sempre sul nodo e su tutti i suoi antenati a ogni pubblicazione, cancellazione, spostamento e (non)visibilità di un discendente. Si legge con una sola riga per chiave primaria, quindi il costo non dipende da quanti figli ha la pagina. **Le sottopagine di trasparenza sono indipendenti** (decisione di Marco, 2026-12-18): una modifica in una sottopagina non deve spostare la data della pagina padre. `modified_subnode` non sa escludere un sottoalbero, quindi lo si usa solo sulle pagine "foglia" (senza sottopagine di trasparenza); sulle pagine che hanno sottopagine si fa una query sui soli figli diretti che non sono `pagina_trasparenza`. Le due fonti che eZ non vede si coprono in modo diverso: le righe dei dataset scrivono lo stesso campo con la funzione di eZ (`updateAndStoreModified()`); le tabelle live (oggetti sparsi nel sito, per esempio i provvedimenti nella sezione Documenti) non scrivono niente: ogni provider espone `lastModified()`, una query Solr con lo stesso filtro della sua tabella, ordinata per data di modifica, `limit 1`. La data finale è il massimo tra `modified_subnode`, i `lastModified()` dei provider attivi sulla pagina e, dove esiste, la data dell'ultima pubblicazione dell'export ANAC dei suoi schemi (fonte in più, già letta oggi dalla pagina; non l'unica, perché l'export non è attivo ovunque). Nessun attributo nuovo, nessuna tabella nuova, nessuna nuova versione della pagina.

**Tech Stack:** PHP 7.4 (niente sintassi PHP 8), eZ Publish legacy, template `.tpl`, test CLI in `tests/` (logica pura senza kernel dove possibile; test con kernel nel container).

**Spec:** non c'è una spec separata. Fonti: issue [#596](https://gitlab.com/opencity-labs/sito-istituzionale/cms/-/work_items/596), ticket [32613](https://opencontent.freshdesk.com/a/tickets/32613) e la sezione "Analisi" qui sotto.

## Global Constraints

- Nessun attributo nuovo sulla classe `pagina_trasparenza` e nessun cambio all'installer: ogni modifica al modello dati arriva su circa 600 enti.
- Nessuna nuova versione della pagina e nessuno svuotamento di cache in più rispetto a oggi: la data si legge, non si "pubblica".
- Costo di lettura: una riga per chiave primaria, indipendente dal numero di contenuti. Costo di scrittura: al massimo una `UPDATE` su pochi nodi per evento, raggruppata se gli eventi sono migliaia (importazioni).
- Sbagliare per eccesso (data troppo recente) è accettabile e dichiarato; sbagliare per difetto (data vecchia dopo una modifica visibile) no.
- PHP 7.4, proprietà dichiarate (regole PHPStan del progetto).
- Nessun nome di comune o dominio reale in file versionati, test, commit.
- Testi per i redattori e per i cittadini in italiano semplice (skill `linguaggio-pa`). L'etichetta resta quella già tradotta ("Ultimo aggiornamento").
- Nessun commit sul branch di lavoro di altri; branch da `master`, nome in inglese. Il lavoro tocca due repository: `openpa_bootstrapitalia` (task 1, 2, 4, 6) e `occustomfind` (task 3), ognuno col suo branch e la sua PR.

## Analisi: come stanno le cose oggi

**Cosa mostra la pagina.** `design/bootstrapitalia2/templates/openpa/full/pagina_trasparenza.tpl:274-275` (e `_custom_trasparenza.tpl:103-104`) includono `content_show_published` ("Data": creazione della pagina, per esempio 20/06/2023) e `content_show_modified` ("Ultimo aggiornamento": `$node.object.modified`). La seconda cambia solo se qualcuno modifica la pagina stessa: non sa nulla di figli, tabelle o dataset.

**Il meccanismo di eZ che ci serve già esiste.**
- `eZContentObjectTreeNode::updateAndStoreModified()` (`ezcontentobjecttreenode.php:5701`) scrive `modified_subnode = time()` sul nodo e su tutti gli antenati (`path_string`) con una sola `UPDATE ... WHERE node_id IN (...)`.
- Lo chiamano: `eZContentObject::store()` → `storeNodeModified()` (quindi ogni pubblicazione e ogni modifica di un oggetto), `removeThis()` (cancellazione, aggiorna il padre), `move()`, `hideSubTree()`, `unhideSubTree()`, il riordino per priorità.
- Lo usa già il codice del progetto: `openpa/classes/openpasitemapbuilder.php:635` legge `modified_subnode` per le sitemap, e il menu ad albero dell'admin eZ lo usa per invalidarsi. Non è una strada nuova.
- La lettura è per `node_id` (chiave primaria): O(1) con 10 o con 100.000 figli.

**Sottopagine indipendenti.** Una `pagina_trasparenza` può avere sotto altre `pagina_trasparenza` (per esempio una sezione con le sue sottosezioni). `modified_subnode` sale fino alla radice: usarlo così com'è farebbe muovere la data di ogni sezione per qualunque modifica sotto di lei, e quella della radice per qualunque modifica in tutta la trasparenza. Regola adottata:
- **pagina foglia** (nessun figlio diretto di classe `pagina_trasparenza`): `modified_subnode` del suo nodo, una lettura per chiave primaria;
- **pagina con sottopagine**: massimo di `modified` dei figli diretti che non sono `pagina_trasparenza`, con l'indice su `parent_node_id`. Il costo cresce con i figli propri, ma queste pagine sono sezioni di navigazione con pochi contenuti. Una sezione con sole sottopagine mostra la data della pagina stessa.
Limiti: la seconda strada vede solo i figli diretti (non i nipoti) e non vede le cancellazioni; il controllo "ha sottopagine?" è una query in più. Da misurare nel task 0.

**Cosa copre e cosa no (da confermare con la misura del task 0).**

| Fonte dei dati della pagina | Coperta da `modified_subnode`? | Come si copre |
|---|---|---|
| Tabella con campi della pagina (`fields`) | **no, errore del piano** (verificato dalla revisione del 2026-12-22): la tabella interroga Solr su classe e ramo dichiarati, spesso tutto il sito (`parent:1`, 73 casi nell'installer), non i figli della pagina | stessa query della tabella, `sort [modified=>desc]`, `limit` 3 (`getTableFieldsModified()`) |
| Elenco di figli, anche popolati da integrazione | sì sulle pagine foglia, se l'integrazione pubblica con le API normali di eZ; sulle pagine con sottopagine, solo i figli diretti non-pagina (query) | nulla da fare sulle foglie; da provare con un'integrazione vera |
| Cancellazione, nascondimento, spostamento di un figlio | sì (`removeThis`, `hideSubTree`, `move`) | nulla da fare; lo spostamento aggiorna il nuovo padre, il vecchio è da verificare |
| Dataset (righe in `ocopendatadataset`, non sono nodi) | **no**: `data_int` dell'attributo si scrive solo alla creazione di una riga (`OpendataDatasetDefinition.php:220`), non in `updateDataset()` né in `deleteDataset()` | dove c'è l'export, la sua data (modifiche e cancellazioni comprese, con i limiti sotto); task 3 (opzionale) solo per i dataset senza export |
| Tabelle live (oggetti `organization`, `online_contact_point`, `administrative_procedure`, `urban_variant`, `document` con certi tag) | **no**: gli oggetti stanno in altri punti dell'albero. Il `modified_subnode` del contenitore (per esempio Documenti) si muoverebbe per ogni documento di qualunque tipo: troppo grossolano | task 4: query Solr `lastModified()` per provider, con lo stesso filtro della tabella (classe e tag) |
| Export ANAC | fonte in più, mai unica | la data dell'ultima pubblicazione (`anac_export_<schema>`, già letta da `content_trasparenza`) entra nel massimo. Limiti: attivo solo sugli enti con `EnableAnacExport`; una pubblicazione al giorno, quindi fino a circa 24 ore di ritardo; non si muove se l'export fallisce; non si muove per le righe escluse dall'export ma visibili in pagina |

**Perché gli export non bastano da soli, e perché non un attributo.** Gli export esistono solo sugli enti con `EnableAnacExport` (spento di default) e solo per alcuni schemi; il cron gira due volte al giorno ma pubblica al massimo una volta al giorno; se fallisce la data non si muove; le righe escluse non cambiano l'export. Un attributo nuovo sulla pagina vuole l'installer su tutti gli enti, una scrittura che non crei versioni e un meccanismo che non si sporchi se un aggiornamento fallisce.

**Limiti noti.**
- Tabelle live: se si cancella l'ultimo oggetto inserito, il massimo Solr scende e la data può tornare indietro (con `modified_subnode` no). Si accetta e si documenta, salvo che il task 0 mostri un caso reale.
- Tabelle live: Solr si aggiorna con qualche secondo di ritardo, come la tabella stessa.
- Il plugin `ezfIndexLiveRenderingCacheBust` non conosce i tag di art.23 (`relevantDocumentTagRemoteIds()` ha solo codice di comportamento, programmazione art.12 e art.31): con la query Solr non serve aggiungerli, la tabella art.23 è già caricata lato server.
- Eccesso, non difetto: `modified_subnode` si muove anche per eventi che il cittadino non vede (cambio di stato, script che chiamano `store()` su oggetti). Il task 0 misura quanto succede; se è rumoroso si decide se filtrare.
- Il rinnovo della cache HTML della pagina segue le regole di oggi: la data nuova compare quando la pagina si ricalcola.
- Sulle pagine con sottopagine il calcolo costa in proporzione ai figli propri (query sui figli diretti non-pagina) e non vede i nipoti né le cancellazioni.
- Una pubblicazione tocca già oggi tutti gli antenati. Importazioni parallele di decine di migliaia di oggetti sulla stessa pagina contendono quelle righe: comportamento esistente di eZ, da non peggiorare (task 3 raggruppa le scritture).

## Review Focus

- Pagina con decine di migliaia di figli: il tempo di visualizzazione non cambia rispetto a oggi (task 0 misura, task 6 ripete).
- Un figlio cancellato, nascosto o spostato altrove sposta la data (e il caso "ultimo figlio rimasto cancellato" non lascia la data a zero o nel passato).
- Pagina art.23 su un ente con decine di migliaia di provvedimenti: `lastModified()` risponde in pochi millisecondi e conta solo i documenti con i 13 tag di art.23, non gli altri documenti.
- Un documento senza tag rilevante, o con un tag di un'altra pagina, non sposta la data di una tabella live.
- Dataset con export attivo: una riga modificata o cancellata sposta la data dopo la pubblicazione dell'export; dataset senza export: la data non si sposta (limite dichiarato, e task 3 solo se serve). Importazione di molte righe (solo se si fa il task 3): una sola scrittura sui nodi, non una per riga.
- Export fallito (art.35 o art.4-bis su QA): la data dell'export non sposta il risultato in modo errato (resta il massimo delle altre fonti).
- Sottopagine indipendenti: pubblicare o modificare un contenuto in una sottopagina di trasparenza non sposta la data della pagina padre né quella della radice; la radice e le sezioni con sole sottopagine mostrano la data della propria pagina.
- Pagina senza figli, senza dataset e senza tabelle live (solo campi): resta la data di modifica della pagina, mai vuota.
- Pagina nuova, mai modificata e con `modified_subnode = 0`: si usa `modified` dell'oggetto.
- Più lingue (italiano e tedesco): la data è la stessa per entrambe, nessun errore sul nodo senza traduzione.

---

### Task 0: Misura su QA, in sola lettura (nessun codice)

**Files:**
- Create: `docs/superpowers/plans/2026-12-18-trasparenza-data-ultimo-aggiornamento.md` (aggiornare questa sezione con i numeri trovati)

**Interfaces:**
- Produces: tabella con numero di figli, `modified_subnode` della pagina, massimo `modified` dei figli, tempo di lettura; decisione se servono filtri (vedi task 1).

- [ ] **Step 0: inventario di ciò che le pagine mostrano.** Per ogni schema in `schema_pubblicazione` (`SchemaPubblicazioneLookup`) e per ogni pagina senza schema, annotare da dove vengono i dati: campi della pagina, figli diretti, discendenti più in basso, oggetti collegati con una relazione (es. ufficio o organizzazione mostrati in una cella), dataset, tabella live, altro. Ogni voce va assegnata a una delle fonti coperte dal piano; le voci non assegnabili (per esempio un oggetto collegato che cambia nome senza che la pagina cambi) sono i buchi da dichiarare nell'issue. Includere le pagine con `ForceMainNode` e quelle presenti in più posizioni.
- [ ] **Step 1: scegliere su QA l'ente con più figli sotto una `pagina_trasparenza`** con una query `SELECT parent_node_id, count(*) FROM ezcontentobject_tree GROUP BY 1 ORDER BY 2 DESC LIMIT 10`, poi filtrare per `class_identifier = 'pagina_trasparenza'`. Annotare numero di figli e se sono diretti o su più livelli.
- [ ] **Step 2: confrontare `modified_subnode` della pagina con `max(o.modified)` dei suoi discendenti** (join su `path_string LIKE`). Atteso: uguali o `modified_subnode` più recente. Se è molto più recente, capire quale evento lo muove (query sugli oggetti con `modified` vicino).
- [ ] **Step 2b: sottopagine.** Su QA scegliere una sezione con sottopagine e una radice: verificare che `modified_subnode` si muova pubblicando un contenuto in una sottopagina (atteso: sì, ed è il motivo della regola), e misurare (a) il controllo "ha figli `pagina_trasparenza`?" sulla pagina foglia con più figli e (b) il `max(modified)` dei figli diretti non-pagina sulla sezione con più figli propri. Annotare se esistono sezioni con contenuti a più livelli sotto un contenitore che non è una pagina di trasparenza.
- [ ] **Step 3: provare ogni evento su un figlio di prova** e rileggere `modified_subnode` della pagina: pubblicazione nuova, modifica, cancellazione, nascondimento e riesposizione, spostamento fuori dalla pagina, spostamento dentro. Annotare quali muovono il valore, anche per il vecchio padre.
- [ ] **Step 4: provare con un'integrazione reale o con l'API di creazione contenuti** (non con l'interfaccia). Atteso: si muove come per l'interfaccia.
- [ ] **Step 5: cercare chi scrive sugli oggetti senza motivo redazionale** (`grep -rn "->store()" cronjobs/ classes/` e i cron dell'ente) e contare quante volte `modified_subnode` si muove in un giorno senza interventi di redattori. Atteso: pochi eventi.
- [ ] **Step 6: misurare il tempo** di `SELECT modified_subnode FROM ezcontentobject_tree WHERE node_id = X` e di un massimo sui figli, sull'ente più grande. Atteso: la prima sotto 1 ms.
- [ ] **Step 6b: tabelle live, Solr.** Individuare il campo Solr della data di modifica (`meta_modified_dt` o equivalente, leggendo un documento indicizzato) e misurare la query dei provvedimenti di art.23 (`classes [document]`, filtro sui tag, `sort [modified=>desc] limit 1`) sull'ente con più documenti: tempo e correttezza (il risultato coincide con `max(modified)` letto dal DB sugli stessi oggetti). Verificare anche dove stanno i provvedimenti nell'albero (cartella unica o sparsi) e cosa succede cancellando l'ultimo inserito.
- [ ] **Step 7: scrivere in questo file i numeri e le eccezioni trovate** e fermarsi per l'ok di Marco prima del task 1.

### Task 1: Risoluzione della data (logica pura) e servizio

**Files:**
- Create: `classes/TrasparenzaLastUpdate.php`
- Test: `tests/test_trasparenza_last_update.php`
- Modify: `classes/services/content_trasparenza.php` (nuovo attributo `last_update`)

**Interfaces:**
- Produces: `TrasparenzaLastUpdate::resolve(int $objectModified, int $childrenModified, int[] $liveModified = [], int[] $exportModified = []): int`. `$childrenModified` è il valore scelto dal servizio con la regola delle sottopagine (vedi sotto). Restituisce il più grande dei valori; ignora i valori 0 o negativi; mai negativo; se non c'è nessun valore positivo restituisce 0.
- Produces: attributo template `$openpa.content_trasparenza.last_update` (int, timestamp; 0 = non mostrare). Legge `modified` dell'oggetto e calcola `$childrenModified` sul nodo principale (`$node.object.main_node`, non il nodo corrente: sulle pagine in più posizioni la data deve essere la stessa) con `getChildrenModified()`: se il nodo non ha figli diretti `pagina_trasparenza` restituisce `modified_subnode`; altrimenti il massimo di `modified` dei figli diretti la cui classe non è `pagina_trasparenza`, e 0 se non ce ne sono.
- Consumes: nessuno dei task seguenti. I task 3 e 4 si limitano a scrivere `modified_subnode`: non cambiano questa classe.

- [ ] **Step 1: test** `test_trasparenza_last_update.php`, logica pura senza kernel, con questi casi esatti: `(100, 200) → 200`, `(300, 200) → 300`, `(0, 200) → 200`, `(100, 0) → 100`, `(0, 0) → 0`, `(-5, 0) → 0`, `(100, 200, [150, 400]) → 400`, `(100, 200, [0, -1]) → 200`, `(100, 200, []) → 200`, `(100, 200, [], [500]) → 500`, `(100, 200, [150], [0]) → 200`.
- [ ] **Step 2: eseguire il test e vedere che fallisce** (`php tests/test_trasparenza_last_update.php`; atteso: classe non trovata).
- [ ] **Step 3: implementare `TrasparenzaLastUpdate::resolve()`**, file con `require_once` del tipo degli altri test puri (vedi `classes/anac/DateRules.php`).
- [ ] **Step 4: eseguire il test, atteso 11 controlli ok.**
- [ ] **Step 4b: aggiungere in `content_trasparenza` il metodo `getChildrenModified()` con la regola delle sottopagine** (due query: esistenza di un figlio diretto `pagina_trasparenza`, poi `modified_subnode` oppure il massimo sui figli non-pagina). Test con kernel: una pagina foglia si muove pubblicando un figlio; una sezione con sottopagine non si muove pubblicando in una sottopagina e si muove pubblicando un figlio diretto non-pagina; una sezione con sole sottopagine restituisce la data della pagina stessa.
- [ ] **Step 5: aggiungere l'attributo `last_update` a `content_trasparenza`** (`$this->fnData['last_update'] = 'getLastUpdate';`, accanto agli altri `fnData`) e `getLastUpdate()` che chiama `resolve()` passando anche `LiveRenderingRegistry::lastModifiedFor($schema)` per ogni schema con fornitore attivo sulla pagina (vedi task 4; finché il task 4 non c'è, lista vuota) e le date di pubblicazione degli export della pagina, convertite in timestamp da `dataUltimaModifica` + `oraUltimaModifica` (gli stessi valori che `content_trasparenza` mostra già accanto ai file: nessuna lettura in più; 0 se l'export non esiste). Se il task 0 ha mostrato rumore da eventi non redazionali, aggiungere qui il filtro deciso (non prima).
- [ ] **Step 6: verifica con kernel nel container** su una pagina di prova: l'attributo restituisce il valore atteso dopo pubblicare un figlio.
- [ ] **Step 7: commit** (solo su richiesta di Marco).

### Task 2: Template, e "Data" tolta

**Files:**
- Modify: `design/bootstrapitalia2/templates/openpa/full/pagina_trasparenza.tpl:274-275`
- Modify: `design/bootstrapitalia2/templates/openpa/full/_custom_trasparenza.tpl:103-104`

**Interfaces:**
- Consumes: `$trasparenza.last_update` (task 1; in `pagina_trasparenza.tpl` la variabile `$trasparenza` è già `$openpa.content_trasparenza`).

- [ ] **Step 1: sostituire** le due `include` con un blocco che mostra solo "Ultimo aggiornamento" (stesso markup di `content_show_modified.tpl`, dentro il `div.mt-5` già presente) usando `$trasparenza.last_update|l10n('shortdatetime')`, e nessun blocco se vale 0. Togliere `content_show_published` su queste due pagine; non toccare gli altri template (`main_attributes.tpl` e gli altri tipi di contenuto).
- [ ] **Step 2: controllare il rendering** su una pagina con figli, una con solo campi, una con tabella live e una con dataset (QA): la data compare una volta, con l'etichetta tradotta, e "Data" non compare.
- [ ] **Step 3: controllare il tedesco** (etichetta e formato).
- [ ] **Step 4: commit** (solo su richiesta di Marco).

### Task 3 (CHIUSO, non si fa): Dataset che spostano la data (repository `occustomfind`)

> **Chiuso il 2026-12-22 da Marco: si accetta il limite.** I dataset senza export non spostano la data; con l'export attivo la sua data li copre. Il testo qui sotto resta come riferimento se un giorno servisse.

**Si fa solo se l'inventario (task 0, step 0) trova enti con dataset in pagina e senza export attivo per quello schema.** Dove l'export c'è, la sua data copre già creazione, modifica e cancellazione delle righe, con i limiti dichiarati sopra.


**Files:**
- Modify: `datatypes/opendatadataset/OpendataDatasetDefinition.php` (metodi `storeNewDataset`, `updateDataset`, `deleteDataset`)
- Create: `datatypes/opendatadataset/OpendataDatasetTouch.php`
- Test: `tests/` del repo (vedere quelli esistenti per le righe di dataset)

**Interfaces:**
- Produces: `OpendataDatasetTouch::touch(eZContentObjectAttribute $context): void`. Chiama `updateAndStoreModified()` sui nodi dell'oggetto del contesto (`$context->attribute('object')->assignedNodes()`), al massimo una volta ogni 5 secondi per attributo nello stesso processo (variabile statica con l'ultimo timestamp per `attribute_id`), così un'importazione di migliaia di righe fa poche scritture. Non fa nulla se il contesto non è un attributo eZ.
- Produces: `OpendataDatasetTouch::flush(): void`: forza la scrittura pendente; da chiamare a fine importazione.
- Consumes: nessun altro task. Non cambia la regola esistente su `data_int` (resta com'è).

- [ ] **Step 1: test** (kernel, container): creare, modificare e cancellare una riga di prova su un dataset di una pagina e rileggere `modified_subnode`: si muove in tutti e tre i casi. Dieci righe inserite di fila: al massimo due scritture (contare le `UPDATE` con il log query di eZ).
- [ ] **Step 2: eseguire e vedere che fallisce.**
- [ ] **Step 3: implementare `OpendataDatasetTouch`** e chiamarlo da `storeNewDataset()`, `updateDataset()` e `deleteDataset()` dopo l'operazione riuscita (mai prima, per non muovere la data se l'operazione fallisce).
- [ ] **Step 4: agganciare `flush()`** alla fine dell'import sicuro (`safe-bulk-import`) e dello script `dataset.php` se esiste un punto di chiusura.
- [ ] **Step 5: eseguire i test e vedere che passano.**
- [ ] **Step 6: aprire la PR sul repository `occustomfind`** (branch da `master`, nome in inglese).

### Task 4: Tabelle live, data dalla query Solr di ogni provider

**Files:**
- Modify: `classes/anac/LiveRenderingRegistry.php` (nuovo `lastModifiedFor()`), i provider `classes/anac/Page*Provider.php` (nuovo `lastModified()` ciascuno), i serializer che hanno già la query Solr (es. `Art23Serializer`, `Art12DocumentiSerializer`, `Art31Serializer`)
- Test: `tests/test_live_rendering_last_modified.php`

**Interfaces:**
- Produces: `LiveRenderingRegistry::lastModifiedFor(string $schema): int`. Chiama `lastModified()` del provider registrato per lo schema; 0 se lo schema non ha provider o se la query fallisce (un errore Solr non deve rompere la pagina: si registra e si prosegue).
- Produces: ogni provider `Page*Provider::lastModified(string $schema): int`. Una query Solr con **lo stesso filtro** della sua tabella (classe e tag; per art.23 i 13 tag di `REMOTE_ID_TO_INFO`, sinonimi compresi), ordinata per data di modifica decrescente, `limit 1`, solo il campo della data. Riusa il costruttore di query già usato dalla tabella: nessun filtro duplicato a mano.
- Consumes: `SolrQueryReader` (esistente) per l'esecuzione.

- [ ] **Step 1: test con kernel e Solr**: con tre documenti, uno con tag di art.23, uno con un tag di art.12 e uno senza tag, `lastModifiedFor('art.23-org')` restituisce la data del primo e non si muove pubblicando gli altri due. Per ogni altro provider (organization, online_contact_point, administrative_procedure, urban_variant, documenti art.12 e art.31) lo stesso schema di prova con un oggetto rilevante e uno no.
- [ ] **Step 2: eseguire e vedere che fallisce.**
- [ ] **Step 3: implementare `lastModified()` su ogni provider** e `lastModifiedFor()` nel registro. Se un provider è in modalità lato server (`SERVER_SIDE_GROUPS`), usare la stessa query della ricerca a pagine, senza paginazione.
- [ ] **Step 4: misurare** la query sull'ente con più documenti (come nel task 0, step 6b). Atteso: pochi millisecondi. Se supera 50 ms, mettere il valore in cache per 60 secondi con la chiave `trasparenza_lastmod_<schema>` nella cache di eZ.
- [ ] **Step 5: collegare `getLastUpdate()` del task 1** a `lastModifiedFor()` e verificarlo su una pagina con tabella live.
- [ ] **Step 6: eseguire i test e vedere che passano.**
- [ ] **Step 7: commit** (solo su richiesta di Marco).

### Task 5: Documentazione e issue

**Files:**
- Modify: `classes/anac/CLAUDE.md` (sezione sulle pagine di trasparenza: da dove viene "Ultimo aggiornamento", e come aggiungere una nuova fonte)

- [ ] **Step 1: aggiungere la sezione** con la tabella delle fonti di questo piano, i limiti noti (eccesso, cache) e la regola "una nuova fonte di dati non-figli deve chiamare `updateAndStoreModified()` sulle pagine interessate".
- [ ] **Step 2: scrivere la descrizione dell'issue #596** con problema, soluzione, rischi e criteri di accettazione ripresi da qui, in italiano semplice, gergo inglese spiegato tra parentesi. Pubblicarla solo dopo l'ok di Marco.

### Task 6: Verifica finale su QA e misura sotto carico

**Files:** nessuno (solo prove).

- [ ] **Step 1: ripetere su QA la matrice**: figli (creazione, modifica, cancellazione, nascondimento, spostamento), tabella con campi, dataset (riga nuova, modificata, cancellata, importazione di almeno 1.000 righe), tabella live (organizzazione, documento con tag, procedimento). Per ogni riga: la data mostrata nella pagina dopo lo svuotamento della cache è quella attesa.
- [ ] **Step 2: sull'ente con più figli** confrontare il tempo di risposta della pagina prima e dopo (stessa pagina, cache fredda, 10 richieste). Atteso: nessuna differenza misurabile.
- [ ] **Step 3: provare l'importazione sicura** di una grande quantità di righe e contare le `UPDATE` su `ezcontentobject_tree`: poche, non una per riga.
- [ ] **Step 4: scrivere l'esito** (e le eccezioni) nella PR, con il link ai file di prova.

## Rischi e decisioni

| Rischio | Cosa facciamo |
|---|---|
| Cancellazione dell'ultimo oggetto di una tabella live: la data può scendere |  verificato nel task 0 (step 6b); se è un problema reale si aggiunge un controllo su `modified_subnode` del contenitore |
| `modified_subnode` si muove anche per eventi non visibili (eccesso) | misurato nel task 0; si filtra solo se è davvero rumoroso |
| Il nodo vecchio dopo uno spostamento non si aggiorna | verificato nel task 0; se confermato, si aggiunge una chiamata su quel nodo (modifica locale in `OpenPA`, non nel kernel) |
| Importazioni grandi contendono le righe degli antenati | raggruppamento delle scritture (task 3); stesso comportamento di eZ oggi, non peggiora |
| Query Solr in più a ogni ricalcolo della pagina | una per provider attivo, indicizzata; misurata nei task 0 e 6, con cache da 60 secondi pronta se serve |
| Pagina in cache mostra la data vecchia | la cache si svuota come oggi alla pubblicazione; per le tabelle live la rete di sicurezza è il cron esistente |
| Sezione con contenuti a più livelli sotto un contenitore che non è pagina di trasparenza: la query sui figli diretti li perde | inventario e task 0 (step 2b) dicono se esistono; se sì, si estende la query al percorso del nodo |
| Cambio di UX su 600 enti | cambia solo una riga di testo (una data e una riga in meno): da comunicare al supporto, nessuna formazione |
| Modifica a un altro repository (`occustomfind`) | task 3 opzionale; se serve, PR separata e rilascio coordinato; senza il task 3 un dataset senza export lascia la data della pagina |
| Data dell'export in ritardo di circa 24 ore o ferma se l'export fallisce | è una fonte tra tante: le altre (figli, Solr) coprono lo stesso evento quando esistono; dichiarato nei limiti |

**Decisioni di Marco (2026-12-22):**
1. «Data» tolta solo sulle pagine di trasparenza: **deciso, sì**.
2. Data che può tornare indietro per le tabelle live: **accettata ma con riserva** («un po' mi preoccupa che non sia salvata»). Provata in locale (vedi sotto): con l'export attivo non scende; senza export sì. Alternativa se serve: salvare un valore che non scende (vedi «Se la data deve poter solo salire»).
3. Task 3 (dataset senza export): **chiuso, limite accettato**.
4. La data dell'export **si tiene**, dichiarata come fonte.

## Risultati in locale (2026-12-22, container `sito-comunale-dev`, 230 pagine di trasparenza)

**Eventi che muovono `modified_subnode`** (provati con oggetti veri e le operazioni dei redattori, `tests/test_trasparenza_last_update_service.php`, 24 controlli): nuovo figlio, modifica, cancellazione (anche dell'ultimo figlio rimasto), nascondimento, riesposizione, spostamento dentro **e fuori** (aggiorna anche il vecchio padre). Le sottopagine non spostano il padre; sezione con sole sottopagine = data della propria pagina; `modified_subnode = 0` = data della pagina; contenuto che non è pagina di trasparenza = 0. Provato che il test sa fallire (rotta la regola delle sottopagine: 2 controlli rossi).

**Tabelle live** (`tests/test_live_rendering_last_modified.php`, 29 controlli, Solr vero): ogni schema si muove solo per i contenuti della sua tabella (classe e tag, sinonimi compresi per art.23); un errore di Solr o l'assenza di contenuti dà 0 senza rompere la pagina; cancellando l'ultimo documento la data scende (limite dichiarato).

**Costo** (tutte le 230 pagine, cache oggetti fredda): media 4-6 ms; le sole 10 pagine con tabelle live costano 30-170 ms (query Solr + lettura degli export), rispetto al rendering della tabella stessa. Pagina con più figli (20): 2 ms. **Nessuna cache da 60 secondi sul valore Solr**: finirebbe nell'HTML in cache e lo lascerebbe vecchio, che è l'errore da evitare.

**Giro completo via HTTP** (anonimo, Varnish locale): pubblicando un figlio la data cambia subito; cancellandolo cambia di nuovo. Un contenuto pubblicato sotto un figlio (nipote) sposta `modified_subnode` ma non svuota la cache della pagina: la data compare alla rigenerazione successiva (la pagina non mostra i nipoti: coerente).

**Pagine con export:** la data segue l'export più recente (es. «Articolazione degli uffici» = export del 21/12 09:45, più recente dei contenuti del 18/12): l'export si muove anche per le cancellazioni, quindi tiene ferma la data.

**Test del progetto:** 59 su 66 passano; i 7 che non passano (`art23_fetch_provvedimenti…`, `art23_private_visibility` a volte, `art23_serializer_csv`, `art23_serializer_tag_resolution`, `homepage_lock_edit_banner`, `live_rendering_registry`, `page_provvedimenti_provider`) falliscono **uguali anche senza le modifiche** (verificato con `git stash`): dati locali diversi dal previsto, variabili `EZINI_` che vincono sui test dell'INI, memoria esaurita. Due di questi lasciano oggetti di prova nel database quando vanno in errore (puliti a mano il 2026-12-22).

**Ancora da misurare su QA (Task 0):** rumore di `modified_subnode` per eventi non redazionali (script che chiamano `store()`), costo Solr sull'ente con più documenti, ritardo reale della cache in produzione, sezioni con contenuti a più livelli sotto un contenitore non-pagina.

**Revisione indipendente (2026-12-22, modello Opus, contesto nuovo):** 1 critico, 4 importanti, 6 minori. Corretti con test rossi prima e verdi dopo: tabelle dichiarative non viste (critico); cancellare, nascondere o spostare un figlio diretto di una sezione con sottopagine non spostava la data; il plugin che svuota la cache non conosceva i tag di art.23; la data delle tabelle live dipendeva dai permessi dell'utente e non vedeva i nodi nascosti; art.35 non contava uffici e servizi collegati; `exportTimestamp()` accettava solo stringhe (tracking corrotto = pagina rotta); un risultato Solr non caricabile nascondeva i successivi; un `remote_id` vuoto nella configurazione. Provata anche la mutazione (tabelle dichiarative disattivate: test rosso). Minori non fatti: art.13-op e art.13-oa eseguono due volte la stessa query Solr sulla stessa pagina (due query da pochi ms); i tracking vecchi senza ora mostrano fine giornata; il piano di esecuzione della query «ha sottopagine?» sul tenant più grande va verificato su QA (in locale su 9.151 figli: 2,7 ms); `test_live_rendering_last_modified.php` richiede `EnableAnacLiveRendering=enabled`.

## Punto aperto: pagine con tabella `fields` e senza schema (ritardo di cache)

Una pagina con una tabella dichiarativa (campo `fields`, spesso `parent:1`, quindi tutto il sito) e **senza** `schema_pubblicazione` calcola la data giusta quando viene rigenerata, ma **nessun meccanismo svuota la sua cache** quando cambia un contenuto lontano da lei:
- il plugin `ezfIndexLiveRenderingCacheBust` agisce solo sulle pagine legate a uno schema con tabella live;
- il cron di export (due volte al giorno) svuota anch'esso solo le pagine con schema legato.

La data nuova compare quando qualcosa svuota quella pagina: una modifica alla pagina, la pubblicazione di un figlio, una pulizia generale della cache o la scadenza del TTL. Il ritardo **non è limitato da noi**.

Quanto vale in pratica non è noto:
- ticket 31785 (indagine passata): TTL di Varnish SaaS «decine di secondi, pochi minuti», grace 1 ora; non verificato di nuovo;
- VCL di riferimento nel repo (`ocfoshttpcache/doc/default.vcl`): 31 giorni per le risposte 200, invalidate solo da ban;
- in locale gli header dicono `no-cache, private` ma Varnish tiene comunque la pagina: contano la VCL e i ban, non gli header.

**Verificato in locale (2026-12-22):** una pagina senza schema con un documento pubblicato come figlio si aggiorna subito (cache svuotata, data nuova, non scende alla cancellazione). Il ritardo riguarda solo i contenuti pubblicati altrove e mostrati da `fields`.

**Decisione (Marco, da prendere):**
1. **Misurare su QA** (Task 0): pubblicare un contenuto letto da una tabella `fields` e cronometrare dopo quanto cambia la data. Se il TTL reale è di minuti il ritardo è accettabile e si dichiara.
2. **Chiuderlo nel codice**, se il TTL è di ore o giorni: il plugin deve svuotare anche le pagine con `fields` che leggono quella classe o quel tag. Le tabelle `fields` sono libere, quindi serve un indice «pagina → classi che legge» (più costoso e delicato: non si può riusare la mappa per schema).

Raccomandazione: prima la 1.

## Se la data deve poter solo salire (non fatto, da decidere)

Oggi la data delle tabelle live è un massimo calcolato, quindi può scendere se si cancella l'ultimo oggetto e non c'è l'export. Per un valore che non scende servirebbe **salvarlo**: scrivere `updateAndStoreModified()` sulle pagine di trasparenza interessate a ogni pubblicazione **e cancellazione** di un oggetto rilevante (plugin Solr `ezfIndexLiveRenderingCacheBust`, già presente per la cache, più un aggancio alla cancellazione). Pro: lettura a costo zero (niente query Solr), mai a ritroso. Contro: codice nuovo su ogni cancellazione di documenti e organizzazioni di tutti gli enti, filtro dei tag da duplicare in due punti, rischio di contesa sulle righe degli antenati durante le importazioni. Raccomandazione: non farlo ora; rivedere se QA mostra un caso reale.
