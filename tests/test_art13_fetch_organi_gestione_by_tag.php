<?php
/**
 * Organi di gestione (art.13-oa) per tag configurato (Art13OrganiGestioneTagRemoteId):
 *  - elenco vuoto => nessun organo (e nessuna query);
 *  - con il tag "Area" => organi = organization con quel tag, ANCHE se hanno
 *    hold_employment valorizzato (il vecchio criterio "Area senza genitore" non c'e' piu');
 *  - un organization con un altro tag (Ufficio) non e' mai un organo.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art13_fetch_organi_gestione_by_tag.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['description' => 'organi gestione by tag', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();
require_once __DIR__ . '/art13_test_helpers.php';

use OpenPABootstrapItalia\Anac\Serializer\Art13Serializer;

$PASSED = 0;
$FAILED = 0;
$ctx = art13_login();
$areaTagId = art13_tagId(Art13Serializer::TAG_REMOTE_ID_AREA);
$ufficioTagId = art13_tagId(ART13_TAG_UFFICIO);
$suffix = date('Ymd-His') . '-' . substr(md5(uniqid()), 0, 6);

$padre = art13_createOrganization("Spike Padre $suffix", $areaTagId, [], null, $ctx);
// Organo di gestione CON un genitore: con il vecchio criterio sarebbe escluso
$gestione = art13_createOrganization("Spike Gestione $suffix", $areaTagId, [(int)$padre->attribute('id')], null, $ctx);
$figlio = art13_createOrganization("Spike Figlio $suffix", $ufficioTagId, [(int)$gestione->attribute('id')], null, $ctx);
$altro = art13_createOrganization("Spike Altro Ufficio $suffix", $ufficioTagId, [], null, $ctx);
art13_index([$padre, $gestione, $figlio, $altro]);

$ini = eZINI::instance('openpa.ini');
$names = function (array $organi) use ($suffix) {
    $n = [];
    foreach ($organi as $organo) {
        if (strpos($organo['denominazione'], $suffix) !== false) {
            $n[] = $organo['denominazione'];
        }
    }
    sort($n);

    return $n;
};

$ini->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', []);
art13_check('elenco vuoto: nessun organo di gestione', [], (new Art13Serializer())->fetchOrganiAmministrativi());

$ini->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', [Art13Serializer::TAG_REMOTE_ID_AREA]);
$organi = (new Art13Serializer())->fetchOrganiAmministrativi();
art13_check('con tag Area: gli organi sono gli organization taggati Area, anche con genitore', ["Spike Gestione $suffix", "Spike Padre $suffix"], $names($organi));

$uffici = [];
foreach ($organi as $organo) {
    if ($organo['denominazione'] === "Spike Gestione $suffix") {
        foreach ($organo['uffici'] as $u) {
            $uffici[] = $u['denominazione'];
        }
    }
}
art13_check('gli uffici di un organo sono i figli via hold_employment', ["Spike Figlio $suffix"], $uffici);

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
