<?php
/**
 * La riga di un ufficio (responsabile, contatti, competenze, url) si calcola UNA volta
 * per istanza del serializer, anche se la stessa struttura serve piu' tabelle della
 * stessa pagina (organi di gestione, articolazione degli uffici): senza cache, su un
 * tenant con migliaia di organization il lavoro si triplica.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art13_ufficio_row_memoization.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['description' => 'ufficio row memoization', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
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

$gestione = art13_createOrganization("Spike Gestione $suffix", $areaTagId, [], null, $ctx);
$ufficio = art13_createOrganization("Spike Ufficio $suffix", $ufficioTagId, [(int)$gestione->attribute('id')], null, $ctx);
art13_index([$gestione, $ufficio]);

// OfficeDirectory che conta quante volte si chiede il responsabile di ciascun oggetto
$counting = new class extends \OpenPABootstrapItalia\Anac\OfficeDirectory {
    public $calls = [];

    public function fetchResponsabile(\eZContentObject $organizationObject)
    {
        $id = (int)$organizationObject->attribute('id');
        $this->calls[$id] = ($this->calls[$id] ?? 0) + 1;

        return parent::fetchResponsabile($organizationObject);
    }
};

eZINI::instance('openpa.ini')->setVariable('Trasparenza', 'Art13OrganiGestioneTagRemoteId', [Art13Serializer::TAG_REMOTE_ID_AREA]);
$serializer = new Art13Serializer(['codiceFiscale' => '00000000019']);
$property = new ReflectionProperty(Art13Serializer::class, 'officeDirectory');
$property->setAccessible(true);
$property->setValue($serializer, $counting);

// Prima la tabella degli organi (costruisce la riga dell'ufficio), poi l'articolazione
$serializer->fetchOrganiAmministrativi();
$serializer->fetchStruttureAmministrative();
$serializer->fetchStruttureAmministrative();

art13_check('il responsabile dell\'ufficio e\' cercato una sola volta, qualunque tabella lo mostri', 1, $counting->calls[(int)$ufficio->attribute('id')] ?? 0);

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
