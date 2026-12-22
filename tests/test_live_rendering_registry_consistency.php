<?php
/**
 * Coerenza tra le tre dichiarazioni che devono muoversi insieme quando si aggiunge uno schema live
 * o una famiglia di tag (data "Ultimo aggiornamento", issue #596):
 *   1. LiveRenderingRegistry::PROVIDERS            - quali schemi hanno una tabella live
 *   2. LiveRenderingRegistry::lastModifiedQuery()  - da dove si legge la data di quella tabella
 *   3. ezfIndexLiveRenderingCacheBust              - quando si svuota la cache HTML della pagina
 * Se uno schema viene registrato e gli altri due si dimenticano, la data resta vecchia senza errori:
 * questo test lo fa fallire.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_live_rendering_registry_consistency.php 2>&1); echo "$OUT"'
 */

use OpenPABootstrapItalia\Anac\LiveRenderingRegistry;
use OpenPABootstrapItalia\Anac\Serializer\Art12DocumentiSerializer;
use OpenPABootstrapItalia\Anac\Serializer\Art23Serializer;
use OpenPABootstrapItalia\Anac\Serializer\Art31Serializer;

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance(['description' => 'registry consistency', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

$PASSED = 0;
$FAILED = 0;
function check(bool $ok, string $label): void
{
    global $PASSED, $FAILED;
    echo ($ok ? "\033[32m[PASS]\033[0m " : "\033[31m[FAIL]\033[0m ") . $label . "\n";
    $ok ? $PASSED++ : $FAILED++;
}

$providers = array_keys(LiveRenderingRegistry::PROVIDERS);
$byClass = LiveRenderingRegistry::LAST_MODIFIED_CLASSES;

// 1. Ogni schema con tabella live ha una fonte per la data
foreach ($providers as $schema) {
    $query = null;
    $error = null;
    try {
        $query = LiveRenderingRegistry::lastModifiedQuery($schema);
    } catch (\Throwable $e) {
        $error = $e->getMessage();
    }
    check($query !== null && $query !== '' && $error === null,
        "$schema: ha una query per la data" . ($error ? " ($error)" : ''));
}

// 2. Nessuna voce orfana: le classi dichiarate riguardano schemi che esistono
foreach (array_keys($byClass) as $schema) {
    check(in_array($schema, $providers, true), "$schema: e' in LAST_MODIFIED_CLASSES ed e' anche un fornitore registrato");
}

// 3. Ogni classe contata svuota la cache della pagina quando viene pubblicata
$busted = ezfIndexLiveRenderingCacheBust::relevantClasses();
foreach ($byClass as $schema => $classes) {
    foreach ($classes as $class) {
        check(in_array($class, $busted, true), "$schema: la classe $class svuota la cache della pagina alla pubblicazione");
    }
}

// 4. Ogni tag letto da una tabella live di documenti svuota la cache
$relevant = ezfIndexLiveRenderingCacheBust::relevantDocumentTagRemoteIds();
$tagSources = [
    'art.12-cod' => [Art12DocumentiSerializer::codiceTagRemoteId()],
    'art.12-prog' => Art12DocumentiSerializer::TAG_PROGRAMMAZIONE,
    'art.31-oiv/or' => array_keys(Art31Serializer::TAG_REMOTE_ID_TO_KEY),
    'art.23' => array_keys(Art23Serializer::REMOTE_ID_TO_INFO),
];
foreach ($tagSources as $label => $remoteIds) {
    $missing = array_values(array_diff(array_filter($remoteIds), $relevant));
    check(empty($missing), "$label: tutti i tag letti svuotano la cache" . ($missing ? ' - mancano: ' . implode(', ', $missing) : ''));
}

// 5. Ban preciso: ogni classe/tag svuota SOLO le pagine dei propri schemi
$same = function (array $a, array $b): bool { sort($a); sort($b); return $a === $b; };
check($same(LiveRenderingRegistry::schemasForClass('public_person'), ['art.13-op', 'art.13-oa']), 'public_person: solo art.13-op e art.13-oa');
check($same(LiveRenderingRegistry::schemasForClass('administrative_procedure'), ['art.35-proc']), 'administrative_procedure: solo art.35-proc');
check($same(LiveRenderingRegistry::schemasForClass('urban_proposal'), ['art.39-varianti']), 'urban_proposal: solo art.39-varianti');
check(!in_array('art.35-proc', LiveRenderingRegistry::schemasForClass('organization'), true), 'organization: non svuota la pagina dei procedimenti');
check(LiveRenderingRegistry::schemasForClass('folder') === [], 'una classe qualunque non svuota nulla');
check($same(LiveRenderingRegistry::schemasForDocumentTags([Art12DocumentiSerializer::TAG_PEG]), ['art.12-prog']), 'documento PEG: solo art.12-prog');
check($same(LiveRenderingRegistry::schemasForDocumentTags(['anac_doctype_relaz_conto_cons']), ['art.31-or']), 'documento relazione conto consuntivo: solo art.31-or (non OIV)');
check($same(LiveRenderingRegistry::schemasForDocumentTags(['anac_doctype_valid_relaz_perf']), ['art.31-oiv']), 'documento validazione performance: solo art.31-oiv');
check(LiveRenderingRegistry::schemasForDocumentTags(['altro_tag']) === [], 'documento con un altro tag: nessuno schema');
$orgTag = null; $dirTag = null;
foreach (Art23Serializer::REMOTE_ID_TO_INFO as $remoteId => $info) {
    if ($info['group'] === 'organi' && $orgTag === null) { $orgTag = $remoteId; }
    if ($info['group'] === 'dirigenti' && $dirTag === null) { $dirTag = $remoteId; }
}
check($orgTag !== null && $same(LiveRenderingRegistry::schemasForDocumentTags([$orgTag]), ['art.23-org']), 'provvedimento di organi: solo art.23-org');
check($dirTag !== null && $same(LiveRenderingRegistry::schemasForDocumentTags([$dirTag]), ['art.23-altra-tipologia']), 'provvedimento di dirigenti: solo art.23-altra-tipologia');

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
