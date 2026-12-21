<?php
/**
 * Articolazione degli uffici: fetchStruttureAmministrative() restituisce una
 * riga per coppia struttura padre -> struttura figlia (padre da hold_employment),
 * con le strutture di vertice a padre vuoto; solo organization sotto "Struttura
 * amministrativa" (ne' Struttura politica, ne' "Ente"); ordine deterministico.
 * toCsvArticolazioneUffici(): intestazione e una riga per coppia.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art13_fetch_strutture_amministrative.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['description' => 'strutture amministrative', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();
require_once __DIR__ . '/art13_test_helpers.php';

use OpenPABootstrapItalia\Anac\Serializer\Art13Serializer;

$PASSED = 0;
$FAILED = 0;
$ctx = art13_login();
$areaTagId = art13_tagId(Art13Serializer::TAG_REMOTE_ID_AREA);
$ufficioTagId = art13_tagId(ART13_TAG_UFFICIO);
$enteTagId = art13_tagId(ART13_TAG_ENTE);
$politicaTagId = art13_tagId(Art13Serializer::TAG_REMOTE_ID_STRUTTURA_POLITICA);
$suffix = date('Ymd-His') . '-' . substr(md5(uniqid()), 0, 6);

$areaV = art13_createOrganization("Spike AreaV $suffix", $areaTagId, [], null, $ctx);
$areaW = art13_createOrganization("Spike AreaW $suffix", $areaTagId, [], null, $ctx);
$uff1 = art13_createOrganization("Spike Uff1 $suffix", $ufficioTagId, [(int)$areaV->attribute('id')], null, $ctx);
// Un ufficio con DUE padri: una riga per padre
$uff2 = art13_createOrganization("Spike Uff2 $suffix", $ufficioTagId, [(int)$areaV->attribute('id'), (int)$areaW->attribute('id')], null, $ctx);
$ente = art13_createOrganization("Spike Ente $suffix", $enteTagId, [], null, $ctx);
$politico = art13_createOrganization("Spike Politico $suffix", $politicaTagId, [], null, $ctx);
// Padre non pubblicato (archiviato/cestinato): il suo nome non deve comparire come
// "struttura di appartenenza" del figlio, che diventa una struttura di vertice.
$areaGone = art13_createOrganization("Spike AreaGone $suffix", $areaTagId, [], null, $ctx);
$uffGone = art13_createOrganization("Spike UffGone $suffix", $ufficioTagId, [(int)$areaGone->attribute('id')], null, $ctx);
eZDB::instance()->query('UPDATE ezcontentobject SET status = ' . eZContentObject::STATUS_ARCHIVED . ' WHERE id = ' . (int)$areaGone->attribute('id'));
eZContentObject::clearCache((int)$areaGone->attribute('id'));
art13_index([$areaV, $areaW, $uff1, $uff2, $ente, $politico, $areaGone, $uffGone]);

$serializer = new Art13Serializer();
$righe = array_values(array_filter($serializer->fetchStruttureAmministrative(), function ($r) use ($suffix) {
    return strpos($r['denominazione'], $suffix) !== false && strpos($r['denominazione'], 'Gone') === false;
}));
$coppie = array_map(function ($r) use ($suffix) {
    return str_replace(" $suffix", '', $r['struttura']) . ' > ' . str_replace(" $suffix", '', $r['denominazione']);
}, $righe);

art13_check(
    'una riga per coppia padre>figlio, vertici a padre vuoto, ordinate per struttura poi denominazione; niente Ente/politici',
    [' > Spike AreaV', ' > Spike AreaW', 'Spike AreaV > Spike Uff1', 'Spike AreaV > Spike Uff2', 'Spike AreaW > Spike Uff2'],
    $coppie
);
$leak = array_values(array_filter($serializer->fetchStruttureAmministrative(), function ($r) use ($suffix) {
    return $r['struttura'] === "Spike AreaGone $suffix";
}));
art13_check('un padre non pubblicato non compare come struttura di appartenenza', [], $leak);
$gone = array_values(array_filter($serializer->fetchStruttureAmministrative(), function ($r) use ($suffix) {
    return $r['denominazione'] === "Spike UffGone $suffix";
}));
art13_check('il figlio di un padre non pubblicato e\' una struttura di vertice', ['', 1], [$gone[0]['struttura'] ?? null, count($gone)]);

art13_check('ogni riga porta i campi dell\'ufficio', true, isset($righe[0]['tipologia'], $righe[0]['competenze'], $righe[0]['competenzeStruttura'], $righe[0]['contatti'], $righe[0]['nominativo'], $righe[0]['qualifica']));

$csv = $serializer->toCsvArticolazioneUffici($righe);
$lines = explode("\n", trim($csv));
art13_check(
    'intestazione CSV: come art.13-op con struttura di appartenenza al posto dell\'organo',
    'DENOMINAZIONE_STRUTTURA_DI_APPARTENENZA;COMPETENZE_STRUTTURA_DI_APPARTENENZA;DENOMINAZIONE_UFFICIO_DIRIGENZIALE;DENOMINAZIONE_UFFICIO_NON_DIRIGENZIALE;COMPETENZE_UFFICIO;NOMINATIVO_DIRIGENTE;QUALIFICA_DIRIGENTE;RECAPITO_TELEFONICO;POSTA_ELETTRONICA_ORDINARIA;POSTA_ELETTRONICA_CERTIFICATA',
    str_replace('"', '', $lines[0])
);
art13_check('CSV: una riga per coppia', 5, count($lines) - 1);

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
