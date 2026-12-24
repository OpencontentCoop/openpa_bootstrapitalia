<?php
/**
 * Riga incompleta o scritta male: esce da CSV e JSON, il resto si pubblica e il redattore legge quale riga
 * correggere (decisione 2026-12-23). Logica pura, non richiede il kernel eZ.
 * Run: php tests/test_anac_row_exclusion.php
 */
foreach (['CsvLineBuilder', 'ImportoNormalizer', 'TelefonoNormalizer', 'InvalidImportoException', 'InvalidTelefonoException',
    'InvalidVocabolarioException', 'InvalidAnacSchemaException', 'JsonSchemaValidator', 'AnacSchema',
    'OfficeDirectory',
    'Serializer/Art2627Serializer', 'Serializer/Art36Serializer', 'Serializer/Art13Serializer', 'Serializer/Art31Serializer'] as $class) {
    require_once __DIR__ . "/../classes/anac/$class.php";
}
require_once __DIR__ . '/anac_ini_stub.php';
class eZContentObjectAttribute {}
eval('namespace OpenPABootstrapItalia\\Anac; class IntestazioneProvider { public static function getAmministrazione() { return ["codiceFiscale" => "00000000000", "denominazione" => "Test"]; } }');

use OpenPABootstrapItalia\Anac\AnacSchema;
use OpenPABootstrapItalia\Anac\Serializer\Art2627Serializer;
use OpenPABootstrapItalia\Anac\Serializer\Art36Serializer;
use OpenPABootstrapItalia\Anac\Serializer\Art13Serializer;
use OpenPABootstrapItalia\Anac\Serializer\Art31Serializer;

$passed = 0; $failed = 0;
function check($label, $expected, $actual)
{
    global $passed, $failed;
    if ($expected === $actual) { $passed++; return; }
    $failed++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}
function contains($label, $needle, $haystack) { check("$label [$needle]", true, strpos((string)$haystack, $needle) !== false); }

// --- art.26-27 ---
$atto = function ($numero, array $extra = []) {
    return array_merge(['numero' => $numero, 'anno' => '2026', 'beneficiario' => 'x', 'importo' => '10', 'identificativo_norma' => 'n',
        'nominativo_resp_proc' => 'n', 'qualifica_resp_proc' => 'q', 'ufficio_resp_proc' => 'u', 'telefono_resp_proc' => '06 12345678',
        'peo' => 'a@ente.it', 'modalita_individuazione' => 'm', 'numero_atto_revoca' => '', 'anno_atto_revoca' => '', 'motivazione_revoca' => ''], $extra);
};
$atti = [
    $atto('OK'),
    $atto('REV', ['numero_atto_revoca' => 'R1']),
    $atto('TEL', ['telefono_resp_proc' => '06 12345678 / 333 1234567']),
    $atto('MAIL', ['peo' => 'a@ente.it; b@ente.it']),
    $atto('IMP', ['importo' => 'circa mille']),
    $atto('LINK', ['link_progetto' => 'www.ente.it/progetto']),
    $atto('NOMAIL', ['peo' => '']),
];
$s = new class([], $atti) extends Art2627Serializer {
    private $c; private $a;
    public function __construct($c, $a) { $this->c = $c; $this->a = $a; }
    public function fetchRigheCriteri() { return $this->c; }
    public function fetchRigheAtti() { return $this->a; }
};
$json = json_decode($s->toJsonAtti('01/12/2026', '01/12/2026'), true);
check('art.26-27 JSON: resta solo la riga corretta', ['OK'], array_column($json['attiDiConcessione'], 'numero'));
check('art.26-27 CSV: intestazione + la riga corretta', 2, count(array_filter(explode("\n", $s->toCsvAttiConcessione()))));
check('art.26-27 JSON conforme', null, (function () use ($s) { AnacSchema::validate('art.26-27-atti', $s->toJsonAtti('01/12/2026', '01/12/2026')); })());
$msg = $s->messaggioRigheEscluse('atti');
contains('messaggio senza email', 'NOMAIL (manca un indirizzo email (PEO o PEC))', $msg);
check('art.26-27: 6 righe segnalate, senza duplicati', 6, count($s->getRigheEscluse('atti')));
contains('messaggio revoca: riga', 'REV', $msg);
contains('messaggio revoca: campo', "manca 'attoDiRevoca.anno'", $msg);
contains('messaggio telefono', 'telefono', $msg);
contains('messaggio email: campo', "'responsabile.contatti.postaElettronicaOrdinaria' non nel formato richiesto", $msg);
contains('messaggio importo', 'IMP', $msg);
contains('messaggio link: campo', "'linkProgetto' non nel formato richiesto", $msg);

// --- art.36 ---
$pag = function ($modalita, $info, $link = '') { return ['modalita_pagamento' => $modalita, 'informazioni_pagamento' => $info, 'link_pagopa' => $link]; };
$art36 = function (array $righe, $isC1) {
    return new class($righe, $isC1) extends Art36Serializer {
        private $r;
        public function __construct($r, $isC1) { parent::__construct(new eZContentObjectAttribute(), $isC1); $this->r = $r; }
        public function fetchRigheGrezze() { return $this->r; }
    };
};
$s = $art36([$pag('Conto corrente', 'IT60 X054 2811 1010 0000 0123 456'), $pag('Per cassa', '')], true);
$json = json_decode($s->toJson('01/12/2026', '01/12/2026', $s->getPagamenti()), true);
check('art.36: IBAN scritto a gruppi accettato senza spazi', 'IT60X0542811101000000123456', $json['schemaPubblicheAmministrazioni']['modalitaDiPagamento']['contoCorrenteBancario']['iban'] ?? null);
check('art.36: nessuna riga esclusa', null, $s->messaggioRigheEscluse());

$pagoOk = $pag('PagoPA', 'Aderente alla piattaforma PagoPA dal 01.03.2021', 'https://ente.it/pagopa');
$s = $art36([$pagoOk, $pag('Conto corrente', 'IBAN da chiedere')], true);
$json = json_decode($s->toJson('01/12/2026', '01/12/2026', $s->getPagamenti()), true);
check('art.36: la riga con IBAN errato esce', ['pagoPA'], array_keys($json['schemaPubblicheAmministrazioni']['modalitaDiPagamento']));
check('art.36 CSV: intestazione + riga PagoPA', 2, count(array_filter(explode("\n", $s->toCsv()))));
contains('art.36 messaggio', "'iban' non nel formato richiesto", $s->messaggioRigheEscluse());

$s = $art36([$pag('PagoPA', 'dal 2021', 'https://ente.it/pagopa'), $pag('Per cassa', '')], true);
$errore = null;
try { $s->toJson('01/12/2026', '01/12/2026', $s->getPagamenti()); } catch (\OpenPABootstrapItalia\Anac\InvalidVocabolarioException $e) { $errore = $e->getMessage(); }
contains("art.36: unica riga richiesta errata, l'errore dice perche'", "'adesionePagoPA' non nel formato richiesto", $errore);

// --- art.13: un contatto scritto male esclude l'ufficio, come uno incompleto ---
$ufficio = function ($nome, $telefono) {
    return ['tipologia' => 'Ufficio non dirigenziale', 'denominazione' => $nome, 'competenze' => 'c', 'nominativo' => 'n', 'qualifica' => '',
        'contatti' => ['recapitoTelefonico' => $telefono, 'postaElettronicaOrdinaria' => 'a@ente.it']];
};
$organi = [['denominazione' => 'Giunta', 'competenze' => 'c', 'uffici' => [$ufficio('Anagrafe', '06 12345678'), $ufficio('Tributi', '06 12345678 int. 12')]]];
$art13 = new Art13Serializer();
$filtra = new ReflectionMethod(Art13Serializer::class, 'filtraUfficiValidiPerJsonSchema');
$filtra->setAccessible(true);
check('art.13: resta solo ufficio corretto', ['Anagrafe'], array_column($filtra->invoke($art13, $organi)[0]['uffici'], 'denominazione'));
contains('art.13 messaggio formato', "Giunta > Tributi ('contatti.recapitoTelefonico' non nel formato richiesto)", $art13->messaggioUfficiEsclusiDalJson($organi));

// --- art.31 organi di revisione: senza la relazione al preventivo niente JSON, ma avviso ---
$art31 = (new ReflectionClass(Art31Serializer::class))->newInstanceWithoutConstructor();
$doc = ['dataPubblicazione' => '01/12/2026', 'documento' => 'https://ente.it/d.pdf'];
contains('art.31 solo consuntivo: avviso', 'bilancio di previsione', $art31->messaggioOrSenzaJson(['relazioneContoConsuntivo' => $doc]));
check('art.31 con la relazione al preventivo: nessun avviso', null, $art31->messaggioOrSenzaJson(['relazioneBilancioDiPrevisione' => $doc]));
check('art.31 nessun documento: nessun avviso', null, $art31->messaggioOrSenzaJson([]));

// la data di adesione scritta con le barre: ANAC vuole i punti, si converte solo nel JSON
$s = $art36([$pag('PagoPA', 'Aderente alla piattaforma PagoPA dal 01/02/2021', 'https://ente.it/pagopa')], true);
$json = json_decode((string)$s->toJson('01/12/2026', '01/12/2026', $s->getPagamenti()), true);
check('art.36: data con le barre convertita nel JSON', 'Aderente alla piattaforma PagoPA dal 01.02.2021', $json['schemaPubblicheAmministrazioni']['modalitaDiPagamento']['pagoPA']['adesionePagoPA'] ?? null);
check('art.36: la riga con le barre non e\' segnalata', null, $s->messaggioRigheEscluse());
check('art.36: in pagina e CSV resta il testo del redattore', true, strpos($s->toCsv(), 'dal 01/02/2021') !== false);

echo "\n$passed controlli ok, $failed falliti\n";
exit($failed === 0 ? 0 : 1);
