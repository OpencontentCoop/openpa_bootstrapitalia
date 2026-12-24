<?php /* #?ini charset="utf-8"?

[StanzaDelCittadinoBridge]
AutoDiscover=enabled
UseLoginBox=disabled
# solo UI: il loginbox è caricato altrove (es. GTM), niente widget/script/div dal CMS
UseLoginBoxExternal=disabled
BuiltInWidgetSource_inefficiency=https://%host%/widgets/inefficiencies/bootstrap-italia@2/js/inefficiencies.js
BuiltInWidgetStyle_inefficiency=https://%host%/widgets/inefficiencies/css/inefficiencies.css

BuiltInWidgetSource_support=https://%host%/widgets/helpdesk/bootstrap-italia@2/js/helpdesk.js
BuiltInWidgetStyle_support=https://%host%/widgets/helpdesk/css/helpdesk.css

BuiltInWidgetSource_booking=https://%host%/widgets/bookings/bootstrap-italia@2/js/bookings.js
BuiltInWidgetStyle_booking=https://%host%/widgets/bookings/css/bookings.css

#BuiltInWidgetSource_satisfy=https://%host%/widgets/satisfy/js/satisfy.js
BuiltInWidgetSource_satisfy=https://static.opencityitalia.it/widgets/satisfy/version/1.7.1/js/satisfy.js

BuiltInWidgetSource_login=https://%host%/widgets/login-box/bootstrap-italia@2/js/login-box.js

BuiltInWidgetSource_service-form=https://%host%/widgets/service/js/web-formio.js
BuiltInWidgetStyle_service-form=

BuiltInWidgetSource_service-form-core=https://%host%/widgets/service/js/web-core.js
BuiltInWidgetStyle_service-form-core=

BookingWidgetCoreDestinationUrl=https://windmill.opencontent.it/api/r/opencity-italia/booking/meetings
# Path del form, concatenato in coda a FormServerUrl (già per-tenant, riusato dal formio esistente)
BookingWidgetCoreFormServerPath=/form/68ea085e39ff3c9c4633c528

#BuiltInWidgetSource_payment=https://%host%/widgets/payments-due/js/paymentsDue.js
#BuiltInWidgetStyle_payment=https://%host%/widgets/payments-due/css/paymentsDue.css
BuiltInWidgetSource_payment=https://static.opencityitalia.it/widgets/payments-due/version/1.0.5/js/paymentsDue.js
BuiltInWidgetStyle_payment=https://static.opencityitalia.it/widgets/payments-due/version/1.0.5/css/paymentsDue.css

#BuiltInWidgetSource_payments-area=https://%host%/widgets/personal-area/ap-personal-area.js
#BuiltInWidgetStyle_payments-area=https://%host%/widgets/personal-area/%theme%.css
uiltInWidgetSource_personal-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/js/ap-personal-area.js
BuiltInWidgetStyle_personal-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/css/%theme%.css

#BuiltInWidgetSource_payments-area=area=https://%host%/widgets/personal-area/ap-payments.js
#BuiltInWidgetStyle_payments-area=https://%host%/widgets/personal-area/%theme%.css
BuiltInWidgetSource_payments-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/js/ap-payments.js
BuiltInWidgetStyle_payments-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/css/%theme%.css

#BuiltInWidgetSource_documents-area=area=https://%host%/widgets/personal-area/ap-documents.js
#BuiltInWidgetStyle_documents-area=https://%host%/widgets/personal-area/%theme%.css
BuiltInWidgetSource_documents-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/js/ap-documents.js
BuiltInWidgetStyle_documents-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/css/%theme%.css

#BuiltInWidgetSource_operators-area=area=https://%host%/widgets/personal-area/ap-documents-operator.js
#BuiltInWidgetStyle_operators-area=https://%host%/widgets/personal-area/%theme%.css
BuiltInWidgetSource_operators-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/js/ap-documents-operator.js
BuiltInWidgetStyle_operators-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/css/%theme%.css

#BuiltInWidgetSource_applications-area=area=https://%host%/widgets/personal-area/personal-area.js
#BuiltInWidgetStyle_applications-area=https://%host%/widgets/personal-area/%theme%.css
BuiltInWidgetSource_applications-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/js/personal-area.js
BuiltInWidgetStyle_applications-area=https://static.opencityitalia.it/widgets/area-personale-cittadino/latest/css/%theme%.css


ApiUserLogin=
ApiUserPassword=

[InefficiencyCollector]
DefaultStatus[]
DefaultStatus[]=Aperta
DefaultStatus[]=Presa in carico

[AccessPage]
Title=Sign in
Intro=To access the site and its services, use one of the following methods.
EditorAccessTitle=Access reserved only for staff
EditorAccessIntro=

SpidAccess=enabled
CieAccess=disabled

SpidAccess_Title=SPID
SpidAccess_Intro=Log in with SPID, the public digital identity system.
SpidAccess_ButtonText=Log in with SPID
SpidAccess_HelpText=How to activate SPID?
SpidAccess_HelpLink=https://www.spid.gov.it/cos-e-spid/come-attivare-spid/

CieAccess_Title=CIE
CieAccess_Intro=Log in with your Electronic Identity Card.
CieAccess_ButtonText=Log in with CIE
CieAccess_HelpText=How to request CIE?
CieAccess_HelpLink=https://www.cartaidentita.interno.gov.it/argomenti/richiesta-cie/"

Others[]
#Others[]=ExampleAccess

Others_Title=Other types
Others_Intro=Alternatively you can use the following methods.

EditorAccessList[]
EditorAccessList[]=EditorAccess
EditorAccessList[]=OperatorAccess
EditorAccess_Title=Login as website editor
OperatorAccess_Title=Login to manage digital services
EditorAccessCredentials_Title=Login with credentials
EditorAccessOauth_Title=Login with Single Sign-On

#ExampleAccess_Title=Accedi con esempio
#ExampleAccess_Link=https://...

[DataHandlers]
Handlers[remote_calendar]=DataHandlerRemoteCalendar
Handlers[theme]=DataHandlerTheme
Handlers[block_opendata_queried_contents]=DataHandlerOpendataQueriedContents
Handlers[meta]=DataHandlerMeta
Handlers[instance]=DataHandlerInstance
Handlers[booking_config]=DataHandlerBookingConfig
Handlers[booking]=DataHandlerBooking
Handlers[albo_pretorio]=DataHandlerAlboPretorioContents

[BlockHandlers]
Handlers[ListaManuale/*]=OpenPABootstrapItaliaBlockHandlerListaManuale
Handlers[ListaAutomatica/*]=OpenPABootstrapItaliaBlockHandlerLista
Handlers[ListaPaginata/*]=OpenPABootstrapItaliaBlockHandlerListaPaginata

[ObjectHandlerServices]
Services[content_icon]=ObjectHandlerServiceContentIcon
Services[content_show_history]=ObjectHandlerServiceContentShowHistory
Services[content_show_modified]=ObjectHandlerServiceContentShowModified
Services[content_tree_related]=ObjectHandlerServiceContentTreeRelated
Services[content_show_published]=ObjectHandlerServiceContentShowPublished
Services[content_trasparenza]=ObjectHandlerServiceContentTrasparenza
Services[content_tag_menu]=ObjectHandlerServiceContentTagMenu
Services[opengraph]=ObjectHandlerServiceOpengraph
Services[content_show_info_collector]=ObjectHandlerServiceShowContentInfoCollector
Services[data_element]=ObjectHandlerServiceDataElement
Services[event_link]=ObjectHandlerServiceEventLink
Services[content_analytics]=ObjectHandlerServiceContentAnalytics

[ViewSettings]
AvailableView[]=card
AvailableView[]=card_children
AvailableView[]=banner
AvailableView[]=card_teaser
AvailableView[]=card_image
AvailableView[]=banner_color
AvailableView[]=card_simple
AvailableView[]=card_teaser_info
AvailableView[]=latest_messages_item
AvailableView[]=point_list
AvailableView[]=fullpage
AvailableView[]=text_linked
TopicCard=custom
ForceCurrentSiteUrl=disabled
MainChannelHelpLink=disabled
MainChannelHelpLink_href=#
MainChannelHelpLink_text=Scopri come ottenere la tua identità digitale
FaqTreeView=disabled
ChildrenFilter=disabled
ShowYearInEventCard=disabled
ShowTitleInSingleBlock=disabled
ForceShowServiceChannel=disabled
ShowEmptyTopicsCards=disabled

[ChildrenFilters]
#Aree amministrative
Remotes[899b1ac505747c0d8523dfe12751eaae]=search
#Uffici
Remotes[a9d783ef0712ac3e37edb23796990714]=search
#Enti e fondazioni
Remotes[10742bd28e405f0e83ae61223aea80cb]=search
#Personale amministrativo
Remotes[3da91bfec50abc9740f0f3d62c8aaac4]=search-roles
#Politici
Remotes[50f295ca2a57943b195fa8ffc6b909d8]=search-roles

[ContentMain]
Identifiers[]=image
Identifiers[]=ruolo
Identifiers[]=ruolo2
Identifiers[]=oggetto
Identifiers[]=abstract
Identifiers[]=short_description
Identifiers[]=description
Identifiers[]=event_abstract
AbstractIdentifiers[]=abstract
AbstractIdentifiers[]=short_description
AbstractIdentifiers[]=oggetto
AbstractIdentifiers[]=event_abstract
ShowTopicsInOverview=enabled

[Attributi]
AttributiAbstract[]=event_abstract
AttributiAbstract[]=description
GeoMapLink=google

[Menu]
IgnoraVirtualizzazione=enabled
HeaderLinksLimit=3

[SideMenu]
IdentificatoriMenu[]=topic
IdentificatoriMenu_trasparenza[]
IdentificatoriMenu_trasparenza[]=pagina_trasparenza

[Trasparenza]
MostraAvvisoPaginaVuota=disabled
UseCustomTemplate=disabled
# Identificatori di classe che, oltre a folder/link/file e alle classi del
# gruppo "Amministrazione trasparente", usano il template custom
# (_custom_trasparenza.tpl) quando stanno nell'albero di una radice
# `trasparenza`. Ha effetto solo con UseCustomTemplate=enabled.
# Esempio: CustomTemplateExtraClasses[]=document
CustomTemplateExtraClasses[]
ShowBandoFaseSelect=enabled
EnableAnacExport=disabled
EnableAnacLiveRendering=disabled

# art.12 co.1-2 (cms#484): remote_id del tag document_type che identifica il
# codice di comportamento. Default: il tag "Codice di comportamento"; chi ha
# gia' documenti col vecchio tag "Disciplinare" puo' usare
# f42fbbdc5916c4d7c3e58979e524bf77. Vuoto = il blocco codiceDisciplinare non
# si pubblica. Dall'export si prende il documento con la data di inizio
# validita' piu' recente.
Art12CodiceDisciplinareTagRemoteId=2c19db3c687c55e7a5b08ae9499279d9

# Art. 13 per gli enti locali (due impostazioni indipendenti).
# Organi di amministrazione e gestione (art.13-oa): remote_id dei tag "tipo di
# struttura" (tassonomia Organizzazione) che li identificano. Vuoto (default) =
# nessun organo di gestione: niente tabella e niente export art.13-oa. Un
# organo e' un `organization` con uno di questi tag; scegliere un tag che
# identifichi solo i vertici, altrimenti una struttura con lo stesso tag che
# dipende da un'altra compare due volte (come organo e come ufficio).
Art13OrganiGestioneTagRemoteId[]
# Articolazione degli uffici: tabella con tutte le aree e gli uffici e CSV
# "articolazione-uffici-AAAAMMGG-AAAAMMGG.csv". Non e' uno schema ANAC ma un
# adattamento agli enti locali. enabled (default) | disabled
EnableArt13ArticolazioneUffici=enabled

# Schemi ANAC (identificativi LiveRenderingRegistry, es. art.13-op) per cui
# il blocco di rendering live va omesso quando non ha righe - vedi
# classes/services/content_trasparenza.php, getLiveRenderingBlocks(). Non
# un comportamento unico per tutti gli schemi: abilitato schema per schema,
# solo per quelli gia' verificati (decisione con Marco il 2026-11-11, dopo
# aver notato che lo stesso "vuoto" per l'export pubblicato puo' avere un
# significato diverso da quello della tabella - vedi CLAUDE.md).
HideLiveRenderingBlockIfEmpty[]
HideLiveRenderingBlockIfEmpty[]=art.13-op
HideLiveRenderingBlockIfEmpty[]=art.13-oa
HideLiveRenderingBlockIfEmpty[]=art.35-proc
HideLiveRenderingBlockIfEmpty[]=art.39-varianti
HideLiveRenderingBlockIfEmpty[]=art.12-cod
HideLiveRenderingBlockIfEmpty[]=art.12-prog

# Schemi ANAC per cui il blocco "Schemi pubblicazione ANAC" va nascosto in
# pagina quando il dato sorgente e' vuoto ADESSO (cms#527) - indipendente da
# cosa e' stato gia' pubblicato in passato: uno schema gia' pubblicato (es.
# un CSV con sola intestazione, scritto dal cron anche a dataset vuoto, vedi
# cronjobs/anac_export.php) resta comunque nascosto qui se il dato attuale e'
# vuoto. Non tocca mai la pubblicazione del cron, solo la visibilita' del
# link - vedi classes/services/content_trasparenza.php, getAnacExports().
# Stesso principio di HideLiveRenderingBlockIfEmpty sopra, ma applicato
# all'export invece che al rendering live - abilitato schema per schema, non
# un comportamento automatico per tutti.
HideExportIfEmpty[]
HideExportIfEmpty[]=art.26-27-atti-concessione
HideExportIfEmpty[]=art.26-27-atto-revoca
HideExportIfEmpty[]=art.26-27-atti
HideExportIfEmpty[]=art.29-as
HideExportIfEmpty[]=art.29-PA-prev
HideExportIfEmpty[]=art.29-PA-cons
HideExportIfEmpty[]=art.32-cc
HideExportIfEmpty[]=art.32-qs
HideExportIfEmpty[]=art.32-ca
# art.35: senza procedimenti (o senza procedimenti su istanza di parte / con potere sostitutivo) niente link ai file vuoti
HideExportIfEmpty[]=art.35-proc
HideExportIfEmpty[]=art.35-uff
HideExportIfEmpty[]=art.35-uff-istanze
HideExportIfEmpty[]=art.35-uff-sost
HideExportIfEmpty[]=art.35
HideExportIfEmpty[]=art.39-piani
HideExportIfEmpty[]=art.39-varianti
HideExportIfEmpty[]=art.39
HideExportIfEmpty[]=art.42

# Schemi ANAC (identificativi ExportErrorTracker, es. art.13-pa) per cui un
# EmptyExportException (nessun dato trovato, non un errore di validazione)
# non viene registrato come errore bloccante nel banner frontend - vedi
# cronjobs/anac_export.php, recordAnacExportError(). Il file non viene
# comunque pubblicato (lo schema ANAC richiede i dati anche quando sono
# zero), ma i redattori non vengono avvisati: caso atteso per la maggior
# parte degli enti (es. nessun ufficio sotto organi politici), non un
# problema di tagging - a differenza di HideLiveRenderingBlockIfEmpty sopra,
# questo riguarda l'errore del cron, non la tabella live (decisione con
# Marco il 2026-11-18). Altri errori (es. InvalidVocabolarioException)
# continuano a essere sempre segnalati, su tutti gli schemi.
# Ruoli che vedono nella toolbar il bottone con l'elenco degli errori di export
# di tutti gli schemi (pallino rosso con il numero). Nome esatto del ruolo.
ErrorsOverviewRoleName[]
ErrorsOverviewRoleName[]=Editor Trasparenza
ErrorsOverviewRoleName[]=Editor Struttura Amministrazione trasparente
HideExportErrors[]
HideExportErrors[]=art.13-pa
HideExportErrors[]=art.13-se
# art.4-bis: dataset "Dati sui pagamenti" ancora senza righe (caso normale all'inizio)
HideExportErrors[]=art.4-bis
# art.35: pagina agganciata ma ancora nessun procedimento (caso normale all'inizio)
HideExportErrors[]=art.35-proc
HideExportErrors[]=art.35-uff
HideExportErrors[]=art.35-uff-istanze
HideExportErrors[]=art.35-uff-sost
HideExportErrors[]=art.35

# Ambito soggettivo da riportare nell'export art.36 (IBAN e pagamenti
# informatici) per un ente C2: "SocietaInControlloPubblico" o
# "EntiDiDirittoPrivato" - non derivabile dal solo profilo C2, va
# configurato per singolo ente (override via
# EZINI_openpa__Trasparenza__Art36AmbitoSoggettivoC2). Ignorato sui siti C1.
Art36AmbitoSoggettivoC2=SocietaInControlloPubblico

# Tag (document_type, per remote_id) che fanno comparire un Documento in
# Amministrazione Trasparente/Societa' trasparente - usati per mostrare un
# avviso al redattore nell'editing del campo "Tipo di documento" (vedi
# design/bootstrapitalia2/override/templates/datatype/edit/document_type.tpl).
# Lista mantenuta a mano: va aggiornata se cambiano le pagine trasparenza
# che filtrano per document_type (OIV/Organi di revisione, Provvedimenti
# dirigenti/organi di indirizzo politico).
DocumentTypeTrasparenzaHintTagRemoteIds[]=anac_doctype_valid_relaz_perf
DocumentTypeTrasparenzaHintTagRemoteIds[]=anac_doctype_relaz_sist_valut
DocumentTypeTrasparenzaHintTagRemoteIds[]=anac_doctype_altri_atti_organ
DocumentTypeTrasparenzaHintTagRemoteIds[]=anac_doctype_relaz_bil_previs
DocumentTypeTrasparenzaHintTagRemoteIds[]=anac_doctype_relaz_conto_cons
DocumentTypeTrasparenzaHintTagRemoteIds[]=5cf98dba69d46a79d7afa5fcbeea364a
DocumentTypeTrasparenzaHintTagRemoteIds[]=4271686f78f9dbc0fb871f32553ffb6c
DocumentTypeTrasparenzaHintTagRemoteIds[]=7634e3355a07d671094fe120d7919653
DocumentTypeTrasparenzaHintTagRemoteIds[]=7bda99bae095fde15daa1fe54af6861c
DocumentTypeTrasparenzaHintTagRemoteIds[]=5b1e0b73926e47e0e8691c727a2a57df
DocumentTypeTrasparenzaHintTagRemoteIds[]=2a8a6817a8f54531c77be68f03655833
DocumentTypeTrasparenzaHintTagRemoteIds[]=173d943cedd25729d8707a753b12280c
DocumentTypeTrasparenzaHintTagRemoteIds[]=a5994c0e99b79cd4ca5ed1285135a461
DocumentTypeTrasparenzaHintTagRemoteIds[]=f3431b7c90f441bab1a0b2e3068325d4
DocumentTypeTrasparenzaHintTagRemoteIds[]=99af81198d42521cfc45090770824e26

[MotoreRicerca]
IncludiClassi[]=administrative_area
IncludiClassi[]=topic
IncludiClassi[]=article
IncludiClassi[]=dataset
IncludiClassi[]=employee
IncludiClassi[]=document
IncludiClassi[]=event
IncludiClassi[]=place
IncludiClassi[]=organization
IncludiClassi[]=person
IncludiClassi[]=public_person
IncludiClassi[]=private_organization
IncludiClassi[]=public_organization
IncludiClassi[]=pagina_sito
IncludiClassi[]=pagina_trasparenza
IncludiClassi[]=politico
IncludiClassi[]=online_contact_point
IncludiClassi[]=public_service
#IncludiClassi[]=trasparenza
IncludiClassi[]=political_body
IncludiClassi[]=office
IncludiClassi[]=public_project
IncludiClassi[]=insight
IncludiClassi[]=howto

[ExcludedClassesAsChild]
FromFolder[]
FromFolder[]=global_layout
FromFolder[]=infobox

[AttributeHandlers]
#Handlers[datatype/classIdentifier/attributeIdentifier]=PhpClassname
Handlers[ezobjectrelationlist/*/*]=OpenPAAttributeRelations
Handlers[ezinteger/*/*]=OpenPAAttributeIntegerHandler
Handlers[ezobjectrelationlist/howto/steps]=OpenPAAttributeRelationsWithoutPermissionHandler
Handlers[ezprice/*/*]=OpenPAAttributePriceHandler
UniqueStringCheck[]
#UniqueStringCheck[]=document/has_code
#UniqueStringCheck[]=lotto/cig
#UniqueStringCheck[]=public_service/identifier
UniqueStringCheck[]=public_project/identifier
UniqueStringCheck[]=bando/codice_identificativo_gara
UniqueStringAllowedValue[bando/codice_identificativo_gara]=in definizione
DefaultIntegerIsNull[]
DefaultIntegerIsNull[]=public_service/average_processing_time
DefaultIntegerIsNull[]=public_service/has_processing_time
#DefaultContent_has_processing_time=I tempi e le scadenze non sono al momento disponibili
DefaultContent_status_note=Il servizio online al momento non è disponibile
InputValidators[]
InputValidators[]=DocumentFileValidator
InputValidators[]=PublicServiceStatusValidator
InputValidators[]=PublicServiceProcessingTimeValidator
InputValidators[]=UniqueStringValidator
InputValidators[]=EventCostsValidator
InputValidators[]=EventContactPointValidator
InputValidators[]=EventPlacesValidator
#InputValidators[]=OneOfFieldValidator:class_identifier;attribute_identifier,attribute_identifier,...
InputValidators[]=MaxRelationsValidator
InputValidators[]=StrictUrlValidator
# Validazione rigorosa degli indirizzi nei campi "link esterno" (attributi ezurl): form di modifica e API ocopendata.
# Se enabled: toglie gli spazi a inizio e fine e rifiuta ciò che non è un indirizzo valido tra gli schemi ammessi.
# I campi con valori già salvati non validi danno errore al salvataggio: attivare per ente solo dopo la bonifica dei dati.
StrictUrlValidation=disabled
StrictUrlAllowedSchemes[]
StrictUrlAllowedSchemes[]=https
StrictUrlAllowedSchemes[]=http
StrictUrlAllowedSchemes[]=mailto
StrictUrlAllowedSchemes[]=tel
# Attributi esclusi dal controllo, nel formato classe/attributo
StrictUrlSkip[]
#StrictUrlSkip[]=classe/attributo
#MaxRelations[class_identifier/attribute_identifier]=max_count
MaxRelations[document/image]=1
MaxRelations[urban_variant/adoption_document]=1
MaxRelations[urban_variant/notice_document]=1
MaxRelations[urban_variant/approval_document]=1
MaxRelations[urban_proposal/document]=1
MaxRelations[public_service/image]=1
# art.35 Tipologie di procedimento: lo schema ANAC vuole un solo oggetto per ufficio/servizio/titolare
MaxRelations[administrative_procedure/responsible_office]=1
MaxRelations[administrative_procedure/competent_office]=1
MaxRelations[administrative_procedure/organizational_unit]=1
MaxRelations[administrative_procedure/related_public_service]=1
MaxRelations[administrative_procedure/substitute_power_holder]=1
MaxRelations[administrative_procedure/application_office]=1
# Regola "almeno un contenuto per fase" del bando di gara (file, documenti correlati, note, link esterno).
# Se disabled la regola non viene applicata (es. enti che pubblicano con il solo link alla BDNCP).
# Restano attivi i controlli su CIG e link alla procedura (BDNCP).
BandoPhaseValidation=enabled
InputValidators[]=BandoPhaseValidator:bando;pubblicazione,pubblicazione_relations,notes_pubblicazione,pubblicazione_external_link
InputValidators[]=BandoPhaseValidator:bando;affidamento,affidamento_relations,notes_affidamento,affidamento_external_link
InputValidators[]=BandoPhaseValidator:bando;esecutiva,esecutiva_relations,notes_esecutiva,esecutiva_external_link
InputValidators[]=BandoPhaseValidator:bando;sponsorizzazioni,sponsorizzazioni_relations,notes_sponsorizzazioni,sponsorizzazioni_external_link
InputValidators[]=BandoPhaseValidator:bando;somma_urgenza,somma_urgenza_relations,notes_somma_urgenza,somma_urgenza_external_link
InputValidators[]=BandoPhaseValidator:bando;finanza,finanza_relations,notes_finanza,finanza_external_link
InputValidators[]=BandoCigValidator:bando;codice_identificativo_gara
InputValidators[]=BandoCigValidator:bando;location
# Campi che compaiono in alto nella pagina di modifica del contenuto, prima dei tab
MainContentFields[]
MainContentFields[]=name
MainContentFields[]=alternative_name
MainContentFields[]=alt_name
MainContentFields[]=type
MainContentFields[]=identifier
MainContentFields[]=content_type
MainContentFields[]=status_note
MainContentFields[]=has_public_event_typology
MainContentFields[]=document_type
MainContentFields[]=announcement_type
MainContentFields[]=is_draft
MainContentFields[]=codice_identificativo_gara
MainContentFields[]=tender_types
MainContentFields[]=tender_result_types
MainContentFields[]=tender_status_types
#MatrixColumnSuggestionByTag[class_identifier-attribute_identifier-column_identifier]=Root tag

[WebsiteToolbar]
ShowEditorRoles=disabled

[GeneralSettings]
AnnounceKit=BvwBO
Valuation=1
ShowRssInSocialList=disabled
ShowUeLogo=enabled
HideSlimHeaderIfUseless=disabled
PerformanceLink=https://link.opencontent.it/piano-di-miglioramento-delle-performance-sito
ShowFooterBanner=disabled
# Allinea a sinistra il logo (header e footer) quando sono attivi "solo logo" e la tagline; se disabled il logo è centrato sulla tagline
LogoAlignLeft=disabled
# Mostra nel footer il testo del campo "Informazioni nel footer" (note_footer) della homepage
ShowFooterNotes=disabled
# Mostra sotto il logo del footer (campo "footer_logo" della homepage) il payoff impostato in tag_line
ShowFooterLogoTagline=disabled
MinifyHtml=enabled

[InstanceSettings]
InstallerDirectory=./extension/openpa_bootstrapitalia/data/installer

[ImageSettings]
LazyLoadImages=disabled
FlyImgBaseUrl=
BackendBaseUrl=
BackendBaseScheme=
#FlyImgBaseUrl=http://flyimg.localtest.me/upload/
#BackendBaseUrl=minio:9000
#BackendBaseScheme=http
FlyImgDefaultFilter=o_auto
UseSizeAndSrcSet=disabled

[RelationsBrowse]
AllowAllBrowse=enabled
#AllowAllBrowseAttributes[]=article/attachment

[AreeTematiche]
IdentificatoreAreaTematica[]

[HideRelationsTitle]
AttributeIdentifiers[]
AttributeIdentifiers[]=has_spatial_coverage
AttributeIdentifiers[]=has_online_contact_point
AttributeIdentifiers[]=opening_hours_specification
AttributeIdentifiers[]=has_channel
AttributeIdentifiers[]=temporal

[RelationsPagination]
NoPaginationAttributeIdentifiers[]
NoPaginationAttributeIdentifiers[]=topics

[NetworkSettings]
SyncTrasparenza=disabled

[CreditsSettings]
ShowCredits=enabled
# Link "Sito web" nel footer (catalogo Developers Italia), sovrascrivibile per siteaccess
SiteUrl=https://catalogo-software.developers.italia.it/software/933033cd-4a00-42dd-97c4-9469acc8495b
Partners[opencontent]=OpenContent|https://www.opencontent.it
Partners[opencitylabs]=OpenCity Labs|https://www.opencontent.it

[CookiesSettings]
#simple or advanced
Consent=advanced

[SecurityNoticeSettings]
ScriptUrl=
Id=
Layout=

[LockEdit_homepage]
EnableBackgroundImage=enabled
AllowRemoveMainNews=disabled
BoostSearchBlock=disabled
SectionNewsLimit=6
SectionManagementLimit=3
SectionCalendarLimit=6
SectionBannerLimit=9

[LockEdit_pagina_sito]
EnableTimelineRemoteIds[]
EnableTimelineRemoteIds[]=history
EnableDatasetMapRemoteIds[]
DatasetMapLimit=10

[OpenpaAgenda]
EnableDiscussion=enabled

[EditSettings]
ModerationInToolbar=disabled
AvoidInContextCreation[]
SelectImageFolder=disabled

[Seo]
AnalyticsSegments[]=type
AnalyticsSegments[]=organization
AnalyticsSegments[]=service

[RemoteIndexSettings]
EnableRemoteIndex=disabled
ConnectionTimeout=1
ProcessTimeout=1
EndpointUrl=
Headers[]
#Headers[]=X-Foo: Bar

[AlboPretorioSettings]
AllowApiSequentialId=disabled

[BandoCigSettings]
AnacImport=disabled
AnacImportedFields[]=oggetto
AnacImportedFields[]=published
AnacImportedFields[]=anno
AnacImportedFields[]=location
AnacImportedFields[]=cpv_link
AnacImportedFields[]=extra_info
AnacImportedFields[]=tender_types
AnacImportedFields[]=tender_result_types
AnacImportedFields[]=tender_status_types
AnacImportedFields[]=tender_contract_types
AnacImportedFields[]=contract_value
AnacImportedFields[]=award_value
AnacImportedFields[]=award_winners
CigField[]=codice_identificativo_gara
  
# Attributi ezinteger che non supportano default dinamici nel backend eZ.
# Il valore viene pre-popolato con l'anno corrente via JS al momento della creazione.
[EditDefaults]
PrePopulateCurrentYearOnCreate[]=bando/anno

*/ ?>
