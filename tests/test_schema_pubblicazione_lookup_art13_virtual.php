<?php
/**
 * Schemi "virtuali" e disattivati di art.13: logica pura di
 * SchemaPubblicazioneLookup::filterAndExpandSchemas() (nessun contenuto).
 *  - `articolazione-uffici` non e' un'opzione di schema_pubblicazione: compare
 *    per ogni pagina che dichiara `art.13-as`, se l'interruttore e' attivo;
 *  - `art.13-oa` sparisce se non c'e' nessun tag degli organi di gestione.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_schema_pubblicazione_lookup_art13_virtual.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance(['description' => 'art13 virtual schemas test', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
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
$declared = ['art.13-as', 'art.13-op', 'art.13-oa', 'art.13-pa', 'art.13-rif'];

$ini->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', []);
$ini->setVariable('Trasparenza', 'EnableArt13ArticolazioneUffici', 'enabled');
check(
    'default: niente art.13-oa, articolazione come seconda tabella (dopo art.13-op)',
    ['art.13-as', 'art.13-op', 'articolazione-uffici', 'art.13-pa', 'art.13-rif'],
    SchemaPubblicazioneLookup::filterAndExpandSchemas($declared)
);

$ini->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', [OpenPABootstrapItalia\Anac\Serializer\Art13Serializer::TAG_REMOTE_ID_AREA]);
check(
    'con un tag: art.13-oa resta',
    ['art.13-as', 'art.13-op', 'articolazione-uffici', 'art.13-oa', 'art.13-pa', 'art.13-rif'],
    SchemaPubblicazioneLookup::filterAndExpandSchemas($declared)
);

$ini->setVariable('Trasparenza', 'EnableArt13ArticolazioneUffici', 'disabled');
check(
    'articolazione disattivata: non compare',
    ['art.13-as', 'art.13-op', 'art.13-oa', 'art.13-pa', 'art.13-rif'],
    SchemaPubblicazioneLookup::filterAndExpandSchemas($declared)
);

$ini->setVariable('Trasparenza', 'EnableArt13ArticolazioneUffici', 'enabled');
check(
    'senza art.13-op (non dichiarato) l\'articolazione va in coda',
    ['art.13-as', 'art.13-pa', 'articolazione-uffici'],
    SchemaPubblicazioneLookup::filterAndExpandSchemas(['art.13-as', 'art.13-pa'])
);
check(
    'pagina senza art.13-as (es. OIV): nessuno schema virtuale',
    ['art.31-oiv'],
    SchemaPubblicazioneLookup::filterAndExpandSchemas(['art.31-oiv'])
);
check('isSchemaEnabled: schema qualunque', true, SchemaPubblicazioneLookup::isSchemaEnabled('art.31-oiv'));
check('virtuale: etichetta presente', true, isset(SchemaPubblicazioneLookup::LABELS['articolazione-uffici']));
check('virtuale: non e\' un\'opzione di schema_pubblicazione', false, isset(SchemaPubblicazioneLookup::OPTION_IDS['articolazione-uffici']));

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown($FAILED === 0 ? 0 : 1);
