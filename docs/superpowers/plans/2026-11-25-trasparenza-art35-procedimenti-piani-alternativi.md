# Trasparenza art. 35 "Tipologie di procedimento" — piano (classe dedicata + import)

> Scelta di Marco (2026-12-03): **Piano A**, classe dedicata `administrative_procedure`. Il Piano B (dataset generico) è scartato: dati ufficio/titolare duplicati riga per riga, nessuna relazione, `infoInoltroIstanze` escluso. Resta nella storia git di questo file.
> Solo profilo C1 (vedi "Ambito"), solo italiano (niente tedesco in questo giro). Issue: https://gitlab.com/opencity-labs/sito-istituzionale/cms/-/work_items/487 (da aggiornare a piano validato, in forma snella).

## Ambito: solo C1 fino a fine 2026

**Decisione di Marco (2026-12-03): da qui a fine anno si fa solo il profilo C1.** Il profilo C2 è rimandato al 2027.

Nota per il futuro: la guida ANAC dell'art. 35 (https://guida-servizi.anticorruzione.it/it/help/trasparenza/schemi/art.35/, aggiornata al 18/09/2026) **si applica anche agli enti del C2** (enti pubblici economici, società e enti di diritto privato in controllo pubblico, art. 2-bis c. 2 d.lgs. 33/2013), limitatamente ai procedimenti relativi all'attività amministrativa. L'albero C2 ha già la pagina "Tipologie di procedimento" (`t_c2_tipologie-di-procedimento`), con lo stesso percorso di pubblicazione e lo stesso schema. Quando si farà il C2 serviranno: binding `schema_pubblicazione` sulla seconda pagina e la pagina C2 nelle due funzioni dell'installer (§1.2). Gli enti del co. 3 restano fuori perimetro.

Conseguenza pratica: le variabili dell'installer cercano solo la pagina C1 (§1.2) e, se non c'è, restituiscono valori neutri senza lanciare eccezioni; ogni passo di questa funzionalità (classe, ruolo, binding) si esegue solo se la pagina C1 esiste (`content_exists(a8ba76963914fcf6f41adfc6fc979232)`, come le variabili `has_..._page` degli altri schemi). Su un tenant C2 il modulo continua a installarsi e non cambia niente.

**Pagina di test:** https://www.comune-qa.bugliano.pi.it/Amministrazione-Trasparente/Attivita-e-procedimenti/Tipologie-di-procedimento — oggi pagina di trasparenza vuota (solo testo libero).

**Schema di riferimento:** `art.35-v1.0.schema.json` (scaricato e verificato), 4 CSV ufficiali (`art.35-proc`, `art.35-uff`, `art.35-uff-istanze`, `art.35-uff-sost`) + 1 JSON (`art.35-*.json`).

---

## Repo e branch

| Repo | Branch (da) | Cosa contiene |
|---|---|---|
| `installer` | `feature/anac-art35-administrative-procedure` (da `main`) | nel modulo opzionale `trasparenza-additional-anac-schemes`: classe `administrative_procedure`, ruolo con i permessi di gestione e di import, binding `schema_pubblicazione` |
| `openpa_bootstrapitalia` | `trasparenza-additional-scheme-35` (rebasato su `master` dopo la PR #209 dell'import) | serializer, cron, tabella live-render, abilitazione dell'import (due ini), `MaxRelations`, link al modello nel modale |
| `occsvimport` | `feature/safe-import-template-url-max-relations` (da `master`) | `TemplateUrl[<classe>]` in `csvimport.ini` (la vista `classes` lo restituisce); il Controlla rispetta `MaxRelations` di `openpa.ini` |

Dipendenza già risolta: l'interfaccia dell'import (modale in toolbar) era solo su `dev`; PR #209 mergiata il 2026-12-03, ora è in `master`. Il backend (`csvimport/safe_import`) era già in `master` di `occsvimport`.

Bump versione del modulo installer: **solo su richiesta di Marco a fine lavoro**, non prima.

---

## 1. Installer — classe, permessi, binding (modulo opzionale)

L'art. 35 è uno **schema opzionale** (adesione volontaria): tutto il lato installer va nel modulo **`trasparenza-additional-anac-schemes`**, non in `trasparenza` né in `trasparenza-c1`. Così gli enti che non aderiscono non ricevono né la classe né i permessi, e C1/C2 non cambiano. Il modulo dipende già solo da `trasparenza` (per `pagina_trasparenza`) e si aggancia a entrambi i profili con `patch_content` a doppio tentativo (vedi il suo `CLAUDE.md`).

### 1.1 Classe `administrative_procedure`

Nuova cartella `modules/trasparenza-additional-anac-schemes/classes/administrative_procedure.yml` (oggi il modulo ha solo `contents`: è la prima classe che porta). Una classe in più ha costo zero finché l'ente non crea contenuti.

Identificatori in inglese, etichette e descrizioni in italiano:

| Identificatore | Etichetta italiana | Tipo | Obbligatorio | Descrizione per il redattore |
|---|---|---|---|---|
| `title` | Denominazione | ezstring | sì | Nome del procedimento, facilmente comprensibile dal cittadino |
| `procedure_type` | Tipologia | ezstring | sì | Categoria del procedimento secondo la classificazione interna dell'ente (testo libero, nessun vocabolario imposto) |
| `description` | Descrizione | ezxmltext | sì | Breve descrizione del procedimento e del suo oggetto |
| `legal_references` | Riferimenti normativi | ezstring | sì | Norme (legge, regolamento) che disciplinano il procedimento |
| `organizational_unit` | Unità organizzativa | ezstring | no | Unità organizzativa competente, se diversa dall'ufficio responsabile |
| `responsible_office` | Ufficio responsabile | ezobjectrelationlist → `organization` | sì | Ufficio che istruisce il procedimento: da qui si prendono denominazione e contatti |
| `competent_office` | Ufficio competente | ezobjectrelationlist → `organization` | no | Ufficio che adotta il provvedimento finale, solo se diverso dal responsabile (il nominativo si deriva da `organization.office_manager`) |
| `information_access` | Accesso alle informazioni | ezstring | sì | Come avere informazioni sullo stato del proprio procedimento (telefono, PEC, sportello) |
| `completion_term` | Conclusione del procedimento | ezstring | sì | Termine di conclusione (es. "90 giorni dalla presentazione dell'istanza") |
| `substitute_declaration` | Dichiarazione sostitutiva | ezboolean (casella) | — | Spuntare se il provvedimento finale può essere sostituito da un'autocertificazione dell'interessato; non spuntato vale No |
| `tacit_consent` | Silenzio assenso | ezboolean (casella) | — | Spuntare se il silenzio dell'amministrazione, decorso il termine, equivale ad accoglimento della richiesta; non spuntato vale No |
| `legal_remedies` | Strumenti di tutela | ezstring | sì | Come opporsi all'esito (ricorso al TAR, ricorso gerarchico) |
| `related_public_service` | Servizio pubblico collegato | ezobjectrelationlist → `public_service` | no | Scheda del servizio da cui si accede online, se esiste |
| `service_activation_time` | Tempi di attivazione servizio | ezstring | no | Solo se non c'è un servizio online collegato (vincolo "almeno uno dei due" solo in guida, non bloccante) |
| `online_payments` | Pagamenti informatici | ezurl | sì | Link alla pagina dei pagamenti collegati |
| `substitute_power_holder` | Titolare potere sostitutivo | ezobjectrelationlist → `public_person` | no | Persona a cui rivolgersi in caso di inerzia; la qualifica si deriva dal ruolo |
| `substitute_power_activation` | Attivazione potere sostitutivo | ezstring | no | Come attivare il potere sostitutivo |
| `application_office` | Ufficio istanze | ezobjectrelationlist → `organization` | no | Solo per procedimenti su istanza di parte; **se vuoto il procedimento è considerato avviato d'ufficio** e questa parte non viene pubblicata |

**Booleani come caselle, non menu a tendina.** `ezboolean`: spuntata = SI, non spuntata = NO nell'export. Un menu a tendina parte da un'opzione già scelta ("Sì") e un redattore distratto la lascia; una casella vuota vale No, che è il default prudente. Nell'import accetta sì/no/vero/falso/1/0.

**Collocazione predefinita dei campi relazione** (da dove parte la scelta nel form), come negli altri contenuti: `responsible_office`, `competent_office`, `application_office` → "Uffici" (`public_service.holds_role_in_time`, `place.has_office`); `related_public_service` → "Servizi" (`public_service.relation_service`); `substitute_power_holder` → "Personale amministrativo" (`bando.procedure_managers`). Variabili `procedimenti_uffici_node`, `procedimenti_servizi_node`, `procedimenti_personale_node` in `installer.yml` (`node_id_from_remote_id` delle cartelle di base). Lo step della classe ha `force: true`, come `document` nel modulo `trasparenza`: la classe è definita dal file e un attributo che cambia si aggiorna.

**Relazioni a un solo valore.** Lo schema ANAC vuole oggetti singoli (`ufficioResponsabile`, `ufficioCompetente`, `servizioOnline`, `potereSostitutivo`, `infoInoltroIstanze`), ma `ezobjectrelationlist` non ha un limite massimo nella definizione della classe. Si usa la validazione che il prodotto ha già (come per l'immagine di `document` e `public_service`): `openpa.ini`, blocco `[AttributeHandlers]`, `MaxRelations[classe/attributo]=N`, applicata dal `MaxRelationsValidator` nel form di modifica ("è possibile inserire al massimo 1 elemento"). Si aggiungono in `openpa_bootstrapitalia/settings/openpa.ini.append.php`:

```ini
MaxRelations[administrative_procedure/responsible_office]=1
MaxRelations[administrative_procedure/competent_office]=1
MaxRelations[administrative_procedure/related_public_service]=1
MaxRelations[administrative_procedure/substitute_power_holder]=1
MaxRelations[administrative_procedure/application_office]=1
```

Tre punti da coprire, perché il validatore da solo non basta:
1. **Form di modifica:** il `MaxRelationsValidator` è generico per ini. Da provare in locale sulla nuova classe (se il form usato dai redattori è un connettore ocopendata, il controllo oggi esiste solo in `DocumentClassConnector`: in quel caso va esteso, non copiato).
2. **Import:** non passa dai validatori, quindi una cella con due uffici oggi passa il Controlla. L'import (`occsvimport`) deve leggere lo stesso `MaxRelations` (con controllo che il blocco esista: l'estensione non dipende da `openpa`) e dare errore al Controlla ("al massimo N"). Va nel branch `occsvimport` del §2.4.
3. **Export:** difesa finale nel serializer: se una relazione ha più di un oggetto, l'export di quello schema va in errore con messaggio chiaro (`recordAnacExportError()`), mai il primo scelto in silenzio (può succedere con dati inseriti da API o prima dell'attivazione del limite).

`potereSostitutivo.qualifica`/`ufficio` si risolvono per relazione inversa a `time_indexed_role` (come art.13), scegliendo il ruolo "attuale" con `OpenPARoles` (filtra per validità, ordina per `priorita`, prende il primo, come `Art13Serializer::fetchResponsabile()`).

### 1.2 Permessi: ruolo dedicato nel modulo opzionale

Lo step `role` dell'installer **cancella tutte le policy del ruolo e le riscrive dal suo yml** (provato in locale il 2026-12-02): dal modulo opzionale non si può aggiungere una policy al ruolo `Editor Trasparenza` di C1, o la si perderebbe al primo aggiornamento di C1 (e viceversa). Quindi:

- Nuovo file `roles/Editor-Procedimenti-Amministrativi.yml` nel modulo opzionale: un ruolo **separato** ("Editor Procedimenti Amministrativi"), con
  1. `content/create` per `administrative_procedure` con `ParentClass: classid(pagina_trasparenza)`, `content/edit`, `content/remove` per la stessa classe;
  2. `csvimport/safe_import`, **senza limitazioni** (classe e sottoalbero si controllano nel codice con `checkAccess('create')`, vedi `occsvimport/CLAUDE.md`). Mai `csvimport/*` né `csvimport/import`: aprirebbero le viste legacy, senza validazione.
- Step `role` nel modulo con `apply_to: - editors_trasparenza` (il gruppo "Editors Amministrazione Trasparente", stesso remote_id in C1 e C2): i redattori di trasparenza ricevono il ruolo senza toccare il loro. Gli utenti restano assegnati anche se il ruolo viene riscritto.
- **Creazione, modifica e cancellazione limitate alla sola pagina "Tipologie di procedimento":** un redattore non deve poter creare procedimenti in nessun'altra pagina, né toccare quelli spostati altrove. Si usano le limitazioni native di eZ:

```yaml
name: 'Editor Procedimenti Amministrativi'
policies:
    -
        ModuleName: content
        FunctionName: create
        Limitation:
            Class:
                - classid(administrative_procedure)
            ParentClass:
                - classid(pagina_trasparenza)
            Node:
                - $procedimenti_page_node
    -
        ModuleName: content
        FunctionName: edit
        Limitation:
            Class:
                - classid(administrative_procedure)
            Subtree:
                - $procedimenti_page_path_string
    -
        ModuleName: content
        FunctionName: remove
        Limitation:
            Class:
                - classid(administrative_procedure)
            Subtree:
                - $procedimenti_page_path_string
    -
        ModuleName: csvimport
        FunctionName: safe_import
        Limitation: {  }
```

  Per `create`, `Node` vale come nodo genitore (da **provare in locale con un redattore vero**; se non fosse così, `Subtree` anche per `create`). L'import eredita la restrizione, perché controlla con `checkAccess('create')` sul nodo. Limite noto: se un amministratore sposta la pagina, le restrizioni non la seguono.
- **Le due variabili** si dichiarano in `installer.yml` (sezione `variables:`) con due metodi statici nuovi di `openpa_bootstrapitalia/classes/BootstrapItaliaInstallerUtils.php`, stesso pattern di `resolveComuneSpatialName` (**scritti**, test in `tests/test_installer_procedimenti_page_resolvers.php`, 7 verifiche verdi):
  - `procedimenti_page_node` → `BootstrapItaliaInstallerUtils::resolveProcedimentiPageNodeId`
  - `procedimenti_page_path_string` → `BootstrapItaliaInstallerUtils::resolveProcedimentiPagePathString`

  Servono perché l'installer valuta le variabili all'avvio senza gestire gli errori: `node_id_from_remote_id()` lancia un'eccezione se la pagina non esiste, e per il percorso (`Subtree`) non esiste una funzione pronta. I metodi leggono soltanto e cercano solo il remote_id di C1; a pagina mancante restituiscono `0` e `""`. Il modulo opzionale richiede quindi una versione di `openpa_bootstrapitalia` che li contiene.
- Il ruolo si riscrive a ogni applicazione del modulo: eventuali personalizzazioni a mano su questo ruolo si perdono (stesso tema rinviato a una analisi dedicata). Le personalizzazioni vanno in un ruolo a parte.
- Bump versione di `trasparenza-additional-anac-schemes` (oggi 0.2.1): solo su richiesta di Marco a fine lavoro.

### 1.3 Binding schema

Le cinque opzioni (`art.35-proc`, `art.35-uff`, `art.35-uff-istanze`, `art.35-uff-sost`, `art.35`) si aggiungono in coda al selettore `schema_pubblicazione` di `pagina_trasparenza` (modulo `trasparenza`, dove stanno già quelle di art.12 e art.36) e in `SchemaPubblicazioneLookup` (`openpa_bootstrapitalia`). **Id 36–40**, non 32–36: il branch `trasparenza-additional-scheme-32` (art. 32, Raffaele) occupa già gli id 32–35 nello stesso selettore. Gli id vengono salvati nei contenuti, quindi non possono coincidere. Il conflitto di testo sulla stessa riga resta (si aggiunge in coda in entrambi): chi fa la seconda merge lo risolve affiancando le due serie, senza toccare gli id.

`patch_content` sulla pagina "Tipologie di procedimento" con `schema_pubblicazione: [art.35-proc, ...]` (identificatori esatti dallo schema reale, come art.13/23/26-27; vedi `modules/trasparenza-c1/CLAUDE.md`, tabella "Binding schema ANAC ↔ contenuto"). I remote_id delle pagine si prendono dall'albero C1, non per analogia.

---

## 2. openpa_bootstrapitalia — export, tabella, import

### 2.1 Cosa si vede in pagina

Una tabella live-render (DataTables, client-side) sotto la pagina "Tipologie di procedimento", con **tutte le colonne**, una per ogni campo (17, scorre in orizzontale): Tipologia, Procedimento (link), Descrizione, Riferimenti normativi, Unità organizzativa, Ufficio responsabile, Ufficio competente, Ufficio istanze, Accesso alle informazioni, Termine di conclusione, Dichiarazione sostitutiva e Silenzio assenso (Sì/No), Strumenti di tutela, Servizio online (link alla scheda se collegata, altrimenti il testo dei tempi di attivazione), Pagamenti informatici (link solo se http/https), Titolare del potere sostitutivo, Attivazione del potere sostitutivo. Ordinata per denominazione e con la ricerca testuale di DataTables. **Nessun filtro** (decisione di Marco: non richiesti). La denominazione è un link alla **pagina di dettaglio** del procedimento (decisione di Marco, 2026-12-03: come le partecipazioni societarie). Il titolo della tabella non si ripete (è l'unica della pagina).

**Pagina di dettaglio:** layout della trasparenza (`_custom_trasparenza.tpl` + `attributes_flat.tpl`), con i campi raggruppati dal `classextra` della classe (`attribute_group`): Descrizione del procedimento, Uffici responsabili, Tempi e informazioni, Presentazione dell'istanza, Dichiarazioni e strumenti di tutela, Servizio online e pagamenti, Potere sostitutivo. ⚠️ In questo sistema un attributo non elencato in `table_view.show` risulta escluso dalla pagina completa (`GestioneAttributi/attributi_da_escludere` è derivato da lì), anche se appartiene a un gruppo: `show` li elenca tutti. `sort::<gruppo>` (ordine dei gruppi: **serve anche per il form di modifica**, che senza mostra un solo gruppo "Ulteriori dettagli"), `show_label` (etichetta di ogni campo, anche Descrizione; niente `collapse_label`), `show_empty` per le due caselle (si vede anche "No") e `show_link` per le relazioni (uffici, servizio, titolare cliccabili).

- Fornitore: `PageProcedimentiProvider` (registrato in `LiveRenderingRegistry` sotto `art.35-proc`). Legge solo i campi che si vedono: un dato incompleto che blocca l'export non rende rotta la pagina pubblica.
- I testi li scrivono i redattori: le colonne usano `render.text()` di DataTables (mai interpretati come HTML) e il JSON incorporato è escapato (`JSON_HEX_*`).
- La classe è esclusa dall'elenco automatico "altri contenuti" (`getExcludeClassesForExtraChildren()`), altrimenti i procedimenti comparirebbero due volte (la tabella li elenca già, con il link alla loro pagina). Con il rendering live spento resta l'elenco automatico.
- La tabella si nasconde se non ci sono procedimenti (`HideLiveRenderingBlockIfEmpty`) e la cache della pagina si svuota alla pubblicazione di un procedimento (`ezfIndexLiveRenderingCacheBust`).

### 2.2 Cosa viene esportato

| File | Contenuto |
|---|---|
| `art.35-proc-*.csv` | campi piatti + riferimenti a ufficio/servizio risolti dalle relazioni |
| `art.35-uff-*.csv` | derivato: una riga per ogni `organization` referenziata da almeno un procedimento (come responsabile o competente), senza duplicati |
| `art.35-uff-istanze-*.csv` | derivato da `application_office` + `opening_hours_specification`, una riga per fascia oraria, solo se `application_office` è valorizzato |
| `art.35-uff-sost-*.csv` | derivato dalla relazione a `public_person`, una riga per titolare distinto |
| `art.35-*.json` | `procedimenti[]` completo |

Regole decise con Marco:
- **`infoInoltroIstanze`:** il segnale è la relazione `application_office` (vuota = avviato d'ufficio, blocco omesso). Modulistica = URL fisso di sito, risolto a export-time dal remote_id della pagina Modulistica (default `cfd0a916ca48eb7d4a78bb6beb7821f9`).
- **Orari:** la matrice `opening_hours_specification.opening_hours` ha celle di testo libero (es. "9:00-12:00"). **Se anche un solo giorno non è interpretabile, l'export di questo schema va in errore** (non salta in silenzio).
- Serializer + cron + `ExportPublisher` + validazione JSON Schema: stesso lavoro di ogni altro schema ANAC già fatto. Checklist nuovo schema: traduzioni IT (`.ts` + POEditor), test dell'export in locale, checklist della issue ripercorsa in locale e su QA (vedi `classes/anac/CLAUDE.md`).

### 2.3 Import per i redattori: abilitazione (due ini)

In `csvimport.ini`, blocco `[SafeImport]` (default spento; si abilita una classe solo con **entrambi** i valori):

```ini
[SafeImport]
EnabledClasses[]=administrative_procedure
ImportKey[administrative_procedure]=title
```

- `ImportKey` = colonne che identificano una riga fra i figli già presenti nella pagina: stessa chiave e dati identici = "già presente", riga saltata; stessa chiave e dati diversi = **errore che blocca tutto il file** (`already_exists_different`, "tutto o niente"; il contenuto esistente non si modifica mai). Quindi rieseguire lo stesso file è sicuro, ma correggere un procedimento esistente non si fa con l'import. Proposta: `title` (Denominazione).
- Dove va il file: `settings/csvimport.ini.append.php` di `openpa_bootstrapitalia` (vale per tutti gli enti, nessuna personalizzazione per ente). Va verificato in locale che l'`EnabledClasses[]` di default dell'estensione `occsvimport` non azzeri quello aggiunto (ordine di caricamento delle estensioni).
- Su un ente senza la classe o senza la pagina, nessun effetto: la voce "Caricamento massivo da file" compare solo se l'utente ha `safe_import` e il nodo corrente accetta davvero la classe.
- La classe deve passare `ClassImportability`: tutti i suoi attributi sono di tipo supportato (`ezstring`, `ezxmltext`, `ezselection`, `ezurl`, `ezobjectrelationlist`). Va provato su tutti.
- Le relazioni si importano **per nome** del contenuto collegato: un nome non trovato dà errore al Controlla; un nome che corrisponde a più contenuti dà `relation_ambiguous` e chiede il codice del contenuto (nessun import parziale: "tutto o niente").
- **Limite di un solo valore nelle relazioni:** oggi l'import non lo controlla; si aggiunge leggendo `MaxRelations` di `openpa.ini` (§1.1, punto 2).

### 2.4 Modifica all'import: link al modello per tipo di contenuto

Richiesta di Marco: per ogni classe poter stabilire **via ini un URL** che fa da modello; in quel caso il modale **non propone il download del CSV di modello ma il link diretto** a quell'URL (es. un Google Fogli da copiare, con intestazioni giuste, esempi e istruzioni).

- **`occsvimport`:** nuovo `TemplateUrl[<classe>]` in `[SafeImport]` (`SafeImportConfig::normalize`). Accettato **solo `https://`** (niente `javascript:`, `http:`, `data:`): un valore non valido viene scartato e si torna al download automatico. La vista `classes` aggiunge `template_url` a ogni classe (assente se non configurato). La vista `template` (download) resta invariata, come ripiego. Test nuovi (logica pura): URL valido, schema non https scartato, classe senza URL; relazione con più oggetti del massimo configurato → errore, senza configurazione → nessun limite.
- **`openpa_bootstrapitalia` (`jquery.csvsafeimport.js`):** se la classe corrente ha `template_url`, al posto del pulsante "Scarica il modello (CSV)" c'è un link "Apri il modello" che apre l'URL in una scheda nuova (`rel="noopener noreferrer"`); la frase di aiuto va adattata (non dice più "scarica"). Nuove stringhe: sorgenti in inglese nel template, traduzioni nei quattro `.ts` e su POEditor (contesto `bootstrapitalia/csvimport`).
- Il link al modello non cambia nulla del resto: controllo, conferma, annullamento restano uguali.
- Il valore dell'URL per `administrative_procedure`: da fornire (Google Fogli del modello). Se non c'è ancora, si parte con il download automatico e si aggiunge dopo con una riga di ini.

---

## 3. Test (in locale e poi su QA)

Automatici (logica pura, PHP 7.4): `SafeImportConfig` con `TemplateUrl`; serializer art.35 (riga normale, relazione con più di un valore → errore, orario non interpretabile → errore, `application_office` vuoto → blocco omesso); `ClassImportability` sulla nuova classe.

Manuali in locale:
1. Applicare `trasparenza-additional-anac-schemes` con `ocinstall -r` (in locale servono `--ignore-requires`/`--ignore-conflicts`, vedi la prova del 2026-12-02) e verificare: classe presente, ruolo "Editor Procedimenti Amministrativi" con le policy `content` e `csvimport/safe_import`, assegnato al gruppo `editors_trasparenza` (SELECT sulle tabelle ruoli); verificare anche che il ruolo `Editor Trasparenza` di C1 non sia cambiato.
2. Con un utente redattore (non admin): crea un procedimento a mano; compare nella tabella pubblica (con ricerca testuale, senza filtri) e non nell'elenco "altri contenuti".
3. Caricamento massivo: modello (link o download), file con righe valide, con errori (nome ufficio non trovato, cella con due uffici), file già caricato (righe "già presenti").
4. Export: i 4 CSV + JSON, validazione contro lo schema ANAC, errore visibile nel banner se un orario non è leggibile.

Test snelli per i redattori (da copiare nella issue #487 a piano validato):
- Creare un procedimento dalla pagina "Tipologie di procedimento" e vederlo in tabella.
- Caricare in blocco un file di procedimenti dal modello e controllare il riepilogo prima di confermare.
- Correggere un errore segnalato (es. ufficio con nome sbagliato) e ricaricare.
- Annullare un caricamento appena fatto.
- Aprire i file `art.35` pubblicati e confrontarli con la tabella.

---

## Scope comune (deciso con Marco)

- `tipologia`, `accessoInformazioni` e `potereSostitutivo.attivazione`: testo libero, nessun vocabolario.
- Binding `schema_pubblicazione`: stesso meccanismo di art.13/23/26-27.
