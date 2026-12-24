<?php
/**
 * Impostazioni art.13: elenco dei tag degli organi di gestione e interruttore
 * dell'articolazione degli uffici. Logica sulle INI, nessun contenuto creato:
 * usa i tag standard della tassonomia dell'installer (remote_id gia' usati da
 * Art13Serializer).
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art13_settings.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance(['description' => 'art13 settings test', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

$PASSED = 0;
$FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) {
        $PASSED++;
        return;
    }
    $FAILED++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

$ini = eZINI::instance('openpa.ini');
use OpenPABootstrapItalia\Anac\Art13Settings;
use OpenPABootstrapItalia\Anac\Serializer\Art13Serializer;

// Default: nessun tag configurato, articolazione attiva
$ini->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', []);
$ini->setVariable('Trasparenza', 'EnableArt13ArticolazioneUffici', 'enabled');
check('elenco vuoto: nessun tag', [], Art13Settings::organiGestioneTagIds());
check('elenco vuoto: hasOrganiGestione falso', false, Art13Settings::hasOrganiGestione());
check('articolazione attiva', true, Art13Settings::isArticolazioneUfficiEnabled());

// Un remote_id reale (tag "Area" della tassonomia standard)
$areaTag = eZTagsObject::fetchByRemoteID(Art13Serializer::TAG_REMOTE_ID_AREA);
check('precondizione: il tag Area esiste su questo sito', true, $areaTag instanceof eZTagsObject);
$ini->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', [Art13Serializer::TAG_REMOTE_ID_AREA]);
check('un tag configurato: id risolto', [(int)$areaTag->attribute('id')], Art13Settings::organiGestioneTagIds());
check('un tag configurato: hasOrganiGestione vero', true, Art13Settings::hasOrganiGestione());

// Remote_id inesistente: scartato, nessuna eccezione
$ini->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', ['remote-id-che-non-esiste']);
check('remote_id inesistente: nessun tag', [], Art13Settings::organiGestioneTagIds());
check('remote_id inesistente: hasOrganiGestione falso', false, Art13Settings::hasOrganiGestione());

// Valori vuoti e doppioni nell'elenco INI
$ini->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', ['', Art13Serializer::TAG_REMOTE_ID_AREA, Art13Serializer::TAG_REMOTE_ID_AREA]);
check('vuoti e doppioni ignorati', [(int)$areaTag->attribute('id')], Art13Settings::organiGestioneTagIds());

// Interruttore articolazione
$ini->setVariable('Trasparenza', 'EnableArt13ArticolazioneUffici', 'disabled');
check('articolazione disattivata', false, Art13Settings::isArticolazioneUfficiEnabled());

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown($FAILED === 0 ? 0 : 1);
