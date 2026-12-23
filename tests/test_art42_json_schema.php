<?php
/**
 * Fixture classes/anac/schema/art.42-v1.0.schema.json (cms#530): i JSON
 * prodotti da Art42Serializer validano, e la fixture applica davvero i
 * vincoli dello schema ANAC (minItems, additionalProperties, required,
 * pattern Importo e Data).
 *
 * Run: vedi tests/test_art42_serializer.php (stessa immagine e mount).
 */
require_once '/var/www/html/vendor/autoload.php';
require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidVocabolarioException.php';
require __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require __DIR__ . '/../classes/anac/Serializer/Art42Serializer.php';
require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';

eval('namespace OpenPABootstrapItalia\\Anac; class IntestazioneProvider { public static function getAmministrazione() { return ["codiceFiscale" => "00000000000", "denominazione" => "Test"]; } }');

use OpenPABootstrapItalia\Anac\JsonSchemaValidator;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;
use OpenPABootstrapItalia\Anac\Serializer\Art42Serializer;

$passed = 0;
$failed = 0;
function valida($label, $json, $atteso)
{
    global $passed, $failed;
    try {
        JsonSchemaValidator::validate(\OpenPABootstrapItalia\Anac\AnacSchema::file('art.42'), $json);
        $esito = true;
    } catch (InvalidAnacSchemaException $e) {
        $esito = false;
    }
    if ($esito === $atteso) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAIL $label: atteso " . ($atteso ? 'valido' : 'rifiutato') . "\n";
}

function s(array $righe)
{
    return new class($righe) extends Art42Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRighe() { return $this->r; }
    };
}

$obbligatori = [
    'data_adozione' => '01/07/2024', 'normativa' => 'Art. 50 co. 7-bis TUEL', 'soggetto_proponente' => 'Sindaco',
    'tipologia' => 'Ordinanza', 'oggetto' => 'Ripristino', 'numero' => '321/2024',
    'provvedimento' => 'https://www.ente.it/o.pdf', 'termine_iniziale' => '01/09/2024', 'termine_finale' => '01/01/2026',
    'costi_previsti' => '234,50',
];
$completa = array_merge($obbligatori, [
    'soggetto_che_adotta' => 'Giunta', 'norme_derogate' => 'L. 241/1990', 'motivi_deroga' => 'Urgenza',
    'proroga_termine' => '01/06/2026', 'costi_sostenuti' => '1.000.000,00',
]);

valida('json con tutti i campi valido', s([$completa])->toJson('01/12/2026', '01/12/2026'), true);
valida('json con soli obbligatori valido', s([$obbligatori])->toJson('01/12/2026', '01/12/2026'), true);
valida('json con importo negativo valido', s([array_merge($obbligatori, ['costi_previsti' => '-9.999,99'])])->toJson('01/12/2026', '01/12/2026'), true);
valida('json con piu\' provvedimenti valido', s([$completa, $obbligatori])->toJson('01/12/2026', '01/12/2026'), true);

$intestazione = ['amministrazione' => ['codiceFiscale' => '00000000000'], 'dataPrimaPubblicazione' => '01/12/2026', 'dataUltimaModifica' => '01/12/2026'];
$p = json_decode(s([$obbligatori])->toJson('01/12/2026', '01/12/2026'), true)['provvedimenti'][0];
$doc = function (array $provvedimenti) use ($intestazione) {
    return json_encode(['$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.42'), 'intestazione' => $intestazione, 'provvedimenti' => $provvedimenti]);
};

valida('provvedimenti vuoto rifiutato (minItems)', $doc([]), false);
valida('chiave estranea nel provvedimento rifiutata', $doc([array_merge($p, ['dataAdozioneBis' => '01/01/2025'])]), false);
valida('chiave estranea nella root rifiutata', json_encode(['$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.42'), 'intestazione' => $intestazione, 'provvedimenti' => [$p], 'altro' => 1]), false);
valida('importo con un decimale rifiutato (esempio ANAC 234,5)', $doc([array_merge($p, ['costiPrevisti' => '234,5'])]), false);
valida('importo senza decimali rifiutato', $doc([array_merge($p, ['costiPrevisti' => '1500'])]), false);
valida('data anteriore al 2000 rifiutata', $doc([array_merge($p, ['dataAdozione' => '01/01/1999'])]), false);
$senzaCosti = $p;
unset($senzaCosti['costiPrevisti']);
valida('costiPrevisti mancante rifiutato', $doc([$senzaCosti]), false);
$senzaSchema = json_decode($doc([$p]), true);
unset($senzaSchema['$schema']);
valida('$schema mancante rifiutato', json_encode($senzaSchema), false);
valida('chiave CSV SOGGETTO_CHE_ADOTTA come attributo rifiutata', $doc([array_merge($p, ['soggettoCheAdotta' => 'Giunta'])]), false);

echo "PASSED $passed, FAILED $failed\n";
exit($failed > 0 ? 1 : 0);
