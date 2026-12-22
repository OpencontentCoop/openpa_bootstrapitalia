<?php
/**
 * Verifica ezfIndexLiveRenderingCacheBust: interviene solo per le classi
 * rilevanti (organization, time_indexed_role, online_contact_point, documenti con
 * i tag delle tabelle live di art.12/art.31) e non
 * lancia eccezioni per nessuna classe, rilevante o meno - il plugin gira su
 * ogni pubblicazione di quelle classi su tutti i tenant, quindi deve essere
 * innocuo anche quando non c'e' nessuna pagina_trasparenza con rendering
 * live attivo su questo sito.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_index_live_rendering_cache_bust.php 2>&1); echo "$OUT"'
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description'    => 'ezfIndexLiveRenderingCacheBust test',
    'use-session'    => false,
    'use-modules'    => true,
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

$plugin = new ezfIndexLiveRenderingCacheBust();

// Home (id 2) è una classe non rilevante (`homepage`/`folder`, a seconda
// dell'ambiente) - il plugin deve ignorarla senza errori.
$irrelevantObject = eZContentObjectTreeNode::fetch(2)->attribute('object');
assert_true(
    !in_array($irrelevantObject->attribute('class_identifier'), ['organization', 'time_indexed_role', 'online_contact_point'], true),
    'Fixture di test: la Home non è una delle classi rilevanti (precondizione del test)'
);

$docList = [];
try {
    $plugin->modify($irrelevantObject, $docList);
    assert_true(true, 'modify() su una classe non rilevante non lancia eccezioni');
} catch (\Throwable $e) {
    assert_true(false, 'modify() su una classe non rilevante non lancia eccezioni (' . $e->getMessage() . ')');
}

// "Giunta comunale" (id 226) è una fixture di sviluppo nota, classe
// `organization` - classe rilevante, il plugin deve eseguire
// LiveRenderingRegistry::clearAllCaches() senza errori anche quando nessuna
// pagina_trasparenza ha un fornitore di rendering live attivo.
$relevantObject = eZContentObject::fetch(226);
if ($relevantObject instanceof eZContentObject && $relevantObject->attribute('class_identifier') === 'organization') {
    try {
        $plugin->modify($relevantObject, $docList);
        assert_true(true, 'modify() su una classe rilevante (organization) non lancia eccezioni');
    } catch (\Throwable $e) {
        assert_true(false, 'modify() su una classe rilevante (organization) non lancia eccezioni (' . $e->getMessage() . ')');
    }
} else {
    echo "\033[33m[SKIP]\033[0m Fixture di sviluppo attesa (id 226, classe organization) non trovata in questo ambiente\n";
}

// Documenti: contano solo se hanno uno dei tag che le tabelle live leggono (art.12 e art.31).
use OpenPABootstrapItalia\Anac\Serializer\Art12DocumentiSerializer;
use OpenPABootstrapItalia\Anac\Serializer\Art31Serializer;

$relevantTags = ezfIndexLiveRenderingCacheBust::relevantDocumentTagRemoteIds();
assert_true(in_array(Art12DocumentiSerializer::DEFAULT_CODICE_TAG_REMOTE_ID, $relevantTags, true), 'Tag rilevanti: codice di comportamento');
assert_true(!in_array(Art12DocumentiSerializer::LEGACY_DISCIPLINARE_TAG_REMOTE_ID, $relevantTags, true), 'Tag rilevanti: il vecchio "Disciplinare" non conta se l\'INI non lo imposta');
foreach (Art12DocumentiSerializer::TAG_PROGRAMMAZIONE as $remoteId) {
    assert_true(in_array($remoteId, $relevantTags, true), 'Tag rilevanti: programmazione ' . $remoteId);
}
foreach (array_keys(Art31Serializer::TAG_REMOTE_ID_TO_KEY) as $remoteId) {
    assert_true(in_array($remoteId, $relevantTags, true), 'Tag rilevanti: art.31 ' . $remoteId);
}
assert_true(count($relevantTags) === count(array_unique($relevantTags)), 'Tag rilevanti: nessun doppione');
assert_true(!in_array('', $relevantTags, true), 'Tag rilevanti: nessun valore vuoto');

assert_true(ezfIndexLiveRenderingCacheBust::hasRelevantTag([Art12DocumentiSerializer::TAG_PEG]), 'Documento con tag PEG: rilevante');
assert_true(ezfIndexLiveRenderingCacheBust::hasRelevantTag(['altro_tag', Art12DocumentiSerializer::TAG_PIAO]), 'Documento con un tag rilevante tra altri: rilevante');
assert_true(ezfIndexLiveRenderingCacheBust::hasRelevantTag(['anac_doctype_relaz_conto_cons']), 'Documento con tag art.31: rilevante');
assert_true(!ezfIndexLiveRenderingCacheBust::hasRelevantTag(['altro_tag']), 'Documento con un altro tag: non rilevante');
assert_true(!ezfIndexLiveRenderingCacheBust::hasRelevantTag([]), 'Documento senza tag: non rilevante');

// Un documento qualunque (qui il primo trovato) non fa lanciare eccezioni al plugin.
$documents = eZContentObjectTreeNode::subTreeByNodeID(['ClassFilterType' => 'include', 'ClassFilterArray' => ['document'], 'Limit' => 1], 2);
if (!empty($documents)) {
    try {
        $plugin->modify($documents[0]->attribute('object'), $docList);
        assert_true(true, 'modify() su un documento non lancia eccezioni');
    } catch (\Throwable $e) {
        assert_true(false, 'modify() su un documento non lancia eccezioni (' . $e->getMessage() . ')');
    }
} else {
    echo "\033[33m[SKIP]\033[0m Nessun documento in questo ambiente\n";
}

// --- tag di art.23 (provvedimenti): la pagina "Provvedimenti" mostra la data nell'HTML in cache, quindi un
//     provvedimento nuovo deve svuotarla (anche quando e' taggato con un sinonimo)
$relevant = ezfIndexLiveRenderingCacheBust::relevantDocumentTagRemoteIds();
$art23Ids = array_keys(\OpenPABootstrapItalia\Anac\Serializer\Art23Serializer::REMOTE_ID_TO_INFO);
assert_true(count(array_diff($art23Ids, $relevant)) === 0, 'I tag di art.23 sono tra quelli che svuotano la cache');
$synonymRemoteIds = [];
foreach ($art23Ids as $remoteId) {
    $tag = eZTagsObject::fetchByRemoteID($remoteId);
    if ($tag instanceof eZTagsObject) {
        foreach ($tag->getSynonyms() as $synonym) {
            $synonymRemoteIds[] = $synonym->attribute('remote_id');
        }
    }
}
assert_true(!empty($synonymRemoteIds) && ezfIndexLiveRenderingCacheBust::hasRelevantTag([$synonymRemoteIds[0]]), 'Un sinonimo di un tag di art.23 svuota la cache');
assert_true(!ezfIndexLiveRenderingCacheBust::hasRelevantTag(['tag-inesistente']), 'Un tag qualunque non svuota la cache');

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);