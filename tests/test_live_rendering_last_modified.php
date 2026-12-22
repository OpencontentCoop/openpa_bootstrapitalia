<?php
/**
 * LiveRenderingRegistry::lastModifiedFor(): data di ultima modifica di una
 * tabella live, letta da Solr con lo STESSO filtro della tabella (classe e tag).
 *
 * Crea oggetti veri (documenti con tag diversi, organizzazione, procedimento,
 * variante), con date di modifica note e successive a tutto il resto, li indicizza
 * e controlla che ogni schema si muova solo per i contenuti che la sua tabella
 * mostra. Rimuove gli oggetti a fine esecuzione.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_live_rendering_last_modified.php 2>&1); echo "$OUT"'
 */

use OpenPABootstrapItalia\Anac\LiveRenderingRegistry;
use OpenPABootstrapItalia\Anac\Serializer\Art12DocumentiSerializer;
use OpenPABootstrapItalia\Anac\Serializer\Art23Serializer;
use OpenPABootstrapItalia\Anac\Serializer\Art31Serializer;

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description' => 'lastModifiedFor delle tabelle live',
    'use-session' => false,
    'use-modules' => true,
    'use-extensions' => true,
]);
$script->startup();
$script->initialize();

$PASSED = 0;
$FAILED = 0;
function assert_true(bool $condition, string $label): void
{
    global $PASSED, $FAILED;
    if ($condition) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else            { echo "\033[31m[FAIL]\033[0m $label\n"; $FAILED++; }
}
function assert_eq($actual, $expected, string $label): void
{
    global $PASSED, $FAILED;
    if ($actual === $expected) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else { echo "\033[31m[FAIL]\033[0m $label (ottenuto " . var_export($actual, true) . ", atteso " . var_export($expected, true) . ")\n"; $FAILED++; }
}

$createdObjectIds = [];
register_shutdown_function(function () use (&$createdObjectIds) {
    if (empty($createdObjectIds)) return;
    echo "\nCleanup: rimuovo " . count($createdObjectIds) . " oggetti di test...\n";
    foreach ($createdObjectIds as $id) {
        if (eZContentObject::fetch($id) instanceof eZContentObject) {
            eZContentObjectOperations::remove($id);
        }
    }
    echo "Rimossi.\n";
});

$adminUser = eZUser::fetchByName('admin');
assert_true($adminUser instanceof eZUser, "Precondizione: utente 'admin' esiste");
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);
$ownerId = $adminUser->attribute('contentobject_id');
$section = eZSection::fetchByIdentifier('standard');
$sectionId = $section ? $section->attribute('id') : 1;
$db = eZDB::instance();
$solr = eZSearch::getEngine();

/**
 * Genitore neutro (la home): gli oggetti di prova non devono finire sotto pagine
 * vere, perche' pubblicarli o cancellarli sposterebbe le loro date.
 */
function parentNodeFor(string $classIdentifier): int
{
    return 2;
}

function tagString(eZTagsObject $tag): string
{
    return $tag->attribute('id') . '|#' . $tag->attribute('keyword') . '|#' . $tag->attribute('parent_id') . '|#ita-IT';
}

/** Crea e pubblica un oggetto, gli assegna la data di modifica indicata e lo indicizza. */
function makeObject(string $classIdentifier, string $name, int $modified, ?eZTagsObject $tag = null): eZContentObject
{
    global $ownerId, $sectionId, $createdObjectIds, $solr;
    $class = eZContentClass::fetchByIdentifier($classIdentifier);
    $object = $class->instantiate($ownerId, $sectionId, false, 'ita-IT');
    eZNodeAssignment::create([
        'contentobject_id' => $object->attribute('id'),
        'contentobject_version' => 1,
        'parent_node' => parentNodeFor($classIdentifier),
        'is_main' => 1,
        'sort_field' => eZContentObjectTreeNode::SORT_FIELD_PUBLISHED,
        'sort_order' => eZContentObjectTreeNode::SORT_ORDER_DESC,
    ])->store();
    foreach ($object->version(1)->contentObjectAttributes('ita-IT') as $attr) {
        $identifier = $attr->contentClassAttributeIdentifier();
        if ($identifier === 'name' || $identifier === 'title') {
            $attr->fromString($name);
            $attr->store();
        }
        if ($tag !== null && $identifier === 'document_type') {
            $attr->fromString(tagString($tag));
            $attr->store();
        }
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $object->attribute('id'), 'version' => 1]);
    $createdObjectIds[] = (int)$object->attribute('id');
    $object = eZContentObject::fetch((int)$object->attribute('id'));
    $object->setAttribute('modified', $modified);
    $object->store();
    $solr->addObject(eZContentObject::fetch((int)$object->attribute('id')), false);
    $solr->commit();

    return eZContentObject::fetch((int)$object->attribute('id'));
}

function last(string $schema): int
{
    return LiveRenderingRegistry::lastModifiedFor($schema);
}

// Tutte le date dei test sono nel futuro: nessun contenuto vero puo' superarle.
$T = time() + 7200;
$suffix = date('His') . '-' . substr(md5(uniqid()), 0, 6);

$art23 = new Art23Serializer();
$organiTag = $dirigentiTag = null;
foreach ($art23->resolveTagMap() as $tagId => $info) {
    $candidate = eZTagsObject::fetch((int)$tagId);
    if (!$candidate instanceof eZTagsObject) continue;
    if ($info['group'] === 'organi' && $organiTag === null) $organiTag = $candidate;
    if ($info['group'] === 'dirigenti' && $dirigentiTag === null) $dirigentiTag = $candidate;
}
assert_true($organiTag !== null && $dirigentiTag !== null, 'Precondizione: esistono tag art.23 di entrambi i gruppi');
$programmazioneRemoteIds = array_values(Art12DocumentiSerializer::TAG_PROGRAMMAZIONE);
$programmazioneTag = eZTagsObject::fetchByRemoteID($programmazioneRemoteIds[0]);
$oivRemoteId = array_search(Art31Serializer::KEY_VALIDAZIONE_PERFORMANCE, Art31Serializer::TAG_REMOTE_ID_TO_KEY, true);
$oivTag = eZTagsObject::fetchByRemoteID($oivRemoteId);
assert_true($programmazioneTag instanceof eZTagsObject && $oivTag instanceof eZTagsObject, 'Precondizione: esistono i tag art.12 (programmazione) e art.31 (OIV)');

// --- Valori di partenza (contenuti veri del sito)
$base = [];
foreach (array_keys(LiveRenderingRegistry::PROVIDERS) as $schema) {
    $base[$schema] = last($schema);
}
assert_true($base['art.23-org'] < $T, 'I contenuti veri sono piu\' vecchi dei dati di prova');

// --- art.23: conta solo il gruppo e solo i documenti con i suoi tag
$docOrgani = makeObject('document', "Test provv organi $suffix", $T + 10, $organiTag);
assert_eq(last('art.23-org'), $T + 10, 'art.23-org: un documento con un tag degli organi sposta la data');
assert_eq(last('art.23-altra-tipologia'), $base['art.23-altra-tipologia'], 'art.23-altra-tipologia: non si muove per un documento degli organi');

makeObject('document', "Test senza tag $suffix", $T + 20);
assert_eq(last('art.23-org'), $T + 10, 'art.23-org: un documento senza tag non sposta la data');

makeObject('document', "Test programmazione $suffix", $T + 30, $programmazioneTag);
assert_eq(last('art.23-org'), $T + 10, 'art.23-org: un documento con un tag di art.12 non sposta la data');
assert_eq(last('art.12-prog'), $T + 30, 'art.12-prog: un documento con un tag di programmazione sposta la data');
assert_eq(last('art.12-cod'), $base['art.12-cod'], 'art.12-cod: non si muove per un documento di programmazione');

makeObject('document', "Test dirigenti $suffix", $T + 40, $dirigentiTag);
assert_eq(last('art.23-org'), $T + 10, 'art.23-org: un documento dei dirigenti non sposta la tabella degli organi');
assert_eq(last('art.23-altra-tipologia'), $T + 40, 'art.23-altra-tipologia: un documento dei dirigenti sposta la data');

// --- art.31
makeObject('document', "Test OIV $suffix", $T + 50, $oivTag);
assert_eq(last('art.31-oiv'), $T + 50, 'art.31-oiv: un documento con un tag OIV sposta la data');
assert_eq(last('art.31-or'), $base['art.31-or'], 'art.31-or: non si muove per un documento OIV');
assert_eq(last('art.23-org'), $T + 10, 'art.23-org: non si muove per un documento OIV');

// --- art.13: organizzazioni e contatti
makeObject('organization', "Test ufficio $suffix", $T + 60);
assert_eq(last('art.13-op'), $T + 60, 'art.13-op: una organizzazione sposta la data');
assert_eq(last('art.13-oa'), $T + 60, 'art.13-oa: una organizzazione sposta la data');
assert_eq(last('art.13-rif'), $T + 60, 'art.13-rif: una organizzazione sposta la data');
assert_eq(last('art.23-org'), $T + 10, 'art.23-org: non si muove per una organizzazione');

// --- art.35 e art.39
makeObject('administrative_procedure', "Test procedimento $suffix", $T + 70);
assert_eq(last('art.35-proc'), $T + 70, 'art.35-proc: un procedimento sposta la data');
assert_eq(last('art.13-op'), $T + 60, 'art.13-op: non si muove per un procedimento');
assert_eq(last('art.35-proc'), $T + 70, 'art.35-proc: conta solo il procedimento');
makeObject('organization', "Test ufficio collegato $suffix", $T + 75);
assert_eq(last('art.35-proc'), $T + 70, 'art.35-proc: la modifica di un ufficio non sposta la data (limite dichiarato)');
makeObject('urban_variant', "Test variante $suffix", $T + 80);
assert_eq(last('art.39-varianti'), $T + 80, 'art.39-varianti: una variante sposta la data');
makeObject('urban_proposal', "Test proposta $suffix", $T + 90);
assert_eq(last('art.39-varianti'), $T + 90, 'art.39-varianti: una proposta sposta la data');

// --- permessi: la data deve essere la stessa per l'utente anonimo (e' la pagina che finisce in cache)
$anonymous = eZUser::fetch((int)eZUser::anonymousId());
eZUser::setCurrentlyLoggedInUser($anonymous, (int)eZUser::anonymousId());
assert_eq(last('art.39-varianti'), $T + 90, 'Utente anonimo: art.39-varianti vede anche le proposte (come la tabella)');
assert_eq(last('art.35-proc'), $T + 70, 'Utente anonimo: art.35-proc uguale a quella dell\'amministratore');
assert_eq(last('art.13-op'), $T + 75, 'Utente anonimo: art.13-op uguale a quella dell\'amministratore');
// Un nodo nascosto: la tabella (che ignora la visibilita') lo mostra, la data deve seguirlo
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);
$hiddenProposal = makeObject('urban_proposal', "Test proposta nascosta $suffix", $T + 95);
eZContentObjectTreeNode::hideSubTree(eZContentObjectTreeNode::fetch((int)$hiddenProposal->attribute('main_node_id')));
$solr->addObject(eZContentObject::fetch((int)$hiddenProposal->attribute('id')), false);
$solr->commit();
eZUser::setCurrentlyLoggedInUser($anonymous, (int)eZUser::anonymousId());
assert_eq(last('art.39-varianti'), $T + 95, 'Utente anonimo: un contenuto con il nodo nascosto sposta comunque la data (la tabella lo mostra)');
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);

// --- cancellazione dell'ultimo oggetto: limite dichiarato, la data puo' tornare indietro
$docOrganiId = (int)$docOrgani->attribute('id');
eZContentObjectOperations::remove($docOrganiId);
$solr->removeObject(eZContentObject::fetch($docOrganiId) ?: $docOrgani, false);
$solr->commit();
assert_true(last('art.23-org') < $T + 10, 'art.23-org: cancellando l\'ultimo documento la data scende (limite dichiarato)');

// --- casi limite
assert_eq(last('art.4-bis'), 0, 'Schema senza fornitore live: 0');
assert_eq(last('schema.inesistente'), 0, 'Schema sconosciuto: 0');

// Solr non raggiungibile (o query rifiutata): nessuna eccezione verso la pagina, valore 0
$error = null;
try {
    $value = LiveRenderingRegistry::lastModifiedFor('art.35-proc', function () {
        throw new \RuntimeException('Il server non funziona');
    });
} catch (\Throwable $e) {
    $error = $e->getMessage();
    $value = null;
}
assert_true($error === null, 'Solr non risponde: nessuna eccezione verso la pagina' . ($error ? " ($error)" : ''));
assert_eq($value, 0, 'Solr non risponde: 0');

// Un risultato non caricabile (indice Solr con un documento orfano) non nasconde i successivi
$realObject = $docOrgani2 ?? null;
$first = eZContentObject::fetch((int)eZDB::instance()->arrayQuery("select id from ezcontentobject where status = 1 order by id limit 1")[0]['id']);
assert_eq(LiveRenderingRegistry::lastModifiedFor('art.35-proc', function () use ($first) {
    return ['objects' => [false, $first], 'total' => 2];
}), (int)$first->attribute('modified'), 'Primo risultato non caricabile: si usa il successivo');

// Tag con remote_id vuoto (INI vuota): nessuna query, nessun errore
assert_eq(Art12DocumentiSerializer::tagsQuery(['']), null, 'tagsQuery: un remote_id vuoto non produce una query');

// Nessun risultato: 0
assert_eq(LiveRenderingRegistry::lastModifiedFor('art.35-proc', function () {
    return ['objects' => [], 'total' => 0];
}), 0, 'Nessun contenuto: 0');

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown();
exit($FAILED === 0 ? 0 : 1);
