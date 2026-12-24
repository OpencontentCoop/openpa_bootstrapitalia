<?php
/**
 * Art2627Serializer: le righe con un anno < 2000 (minimo dello schema ANAC,
 * commons#/definitions/Anno) non vanno nell'export, il resto si'; il
 * serializer le riporta in messaggioRigheEscluse() per il banner del
 * redattore (cms#489). Logica pura, non richiede il kernel eZ.
 * Run: php tests/test_art2627_anno_minimo.php
 */
require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidDateException.php';
require __DIR__ . '/../classes/anac/DateRules.php';
require __DIR__ . '/../classes/anac/ExcludedRows.php';
require __DIR__ . '/../classes/anac/ImportoNormalizer.php';
require __DIR__ . '/../classes/anac/TelefonoNormalizer.php';
require __DIR__ . '/../classes/anac/InvalidImportoException.php';
require __DIR__ . '/../classes/anac/InvalidTelefonoException.php';
require __DIR__ . '/../classes/anac/Serializer/Art2627Serializer.php';

// stub: l'intestazione reale richiede il kernel eZ, qui non interessa
eval('namespace OpenPABootstrapItalia\\Anac; class IntestazioneProvider { public static function getAmministrazione() { return ["codiceFiscale" => "00000000000", "denominazione" => "Test"]; } }');

use OpenPABootstrapItalia\Anac\Serializer\Art2627Serializer;

$passed = 0; $failed = 0;
function check($label, $expected, $actual)
{
    global $passed, $failed;
    if ($expected === $actual) { $passed++; return; }
    $failed++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

$criteri = [
    ['numero_atto_normativo' => 'L. 241', 'anno_atto_normativo' => '1990', 'link_atto_normativo' => 'https://a.it', 'numero_atto_attuativo' => '', 'anno_atto_attuativo' => '', 'link_atto_attuativo' => ''],
    ['numero_atto_normativo' => 'N. 5', 'anno_atto_normativo' => '2022', 'link_atto_normativo' => 'https://b.it', 'numero_atto_attuativo' => 'Bando 1', 'anno_atto_attuativo' => '1991', 'link_atto_attuativo' => 'https://c.it'],
    ['numero_atto_normativo' => 'N. 6', 'anno_atto_normativo' => '2000', 'link_atto_normativo' => 'https://d.it', 'numero_atto_attuativo' => 'Bando 2', 'anno_atto_attuativo' => '2023', 'link_atto_attuativo' => 'https://e.it'],
];
$atto = function ($numero, $anno, $annoRevoca = '') {
    return ['numero' => $numero, 'anno' => $anno, 'beneficiario' => 'x', 'importo' => '10', 'identificativo_norma' => 'n',
        'nominativo_resp_proc' => 'n', 'qualifica_resp_proc' => 'q', 'ufficio_resp_proc' => 'u', 'telefono_resp_proc' => '06 12345678',
        'modalita_individuazione' => 'm', 'numero_atto_revoca' => $annoRevoca !== '' ? 'R1' : '', 'anno_atto_revoca' => $annoRevoca, 'motivazione_revoca' => $annoRevoca !== '' ? 'm' : ''];
};
$atti = [$atto('A', '1999'), $atto('B', '2024'), $atto('C', '2024', '1998'), $atto('D', '2025', '2026')];

$s = new class($criteri, $atti) extends Art2627Serializer {
    private $c; private $a;
    public function __construct($c, $a) { $this->c = $c; $this->a = $a; }
    public function fetchRigheCriteri() { return $this->c; }
    public function fetchRigheAtti() { return $this->a; }
};

// anno mancante: ammesso, la riga non va esclusa (solo un anno presente e < 2000 e' un errore)
$conAnnoMancante = new class([['numero_atto_normativo' => 'N. 9', 'anno_atto_normativo' => '', 'link_atto_normativo' => 'https://x.it', 'numero_atto_attuativo' => 'B 1', 'anno_atto_attuativo' => '', 'link_atto_attuativo' => 'https://y.it']], [$atto('M', '', '')]) extends Art2627Serializer {
    private $c; private $a;
    public function __construct($c, $a) { $this->c = $c; $this->a = $a; }
    public function fetchRigheCriteri() { return $this->c; }
    public function fetchRigheAtti() { return $this->a; }
};
$csvCriteriVuoto = $conAnnoMancante->toCsvCriteri();
$csvAttiVuoto = $conAnnoMancante->toCsvAttiConcessione();
// CSV: la cella dell'anno resta vuota (non 0)
check('anno mancante: CSV criteri con celle anno vuote', "N. 9;;https://x.it;B 1;;https://y.it", explode("\n", trim($csvCriteriVuoto))[1]);
check('anno mancante: CSV atti con anno vuoto (non 0)', 'M;;', substr(explode("\n", trim($csvAttiVuoto))[1], 0, 3));
// JSON: la chiave anno e' omessa (non null, non 0)
$jsonCriteriVuoto = json_decode($conAnnoMancante->toJsonCriteri('01/01/2026', '01/01/2026'), true);
check('anno mancante: JSON atto normativo senza chiave anno', false, array_key_exists('anno', $jsonCriteriVuoto['criteriModalita'][0]['attoNormativo']));
check('anno mancante: JSON atto attuativo senza chiave anno', false, array_key_exists('anno', $jsonCriteriVuoto['criteriModalita'][0]['attiAmministrativi'][0]));
$jsonAttiVuoto = json_decode($conAnnoMancante->toJsonAtti('01/01/2026', '01/01/2026'), true);
check('anno mancante: JSON atto di concessione senza chiave anno', false, array_key_exists('anno', $jsonAttiVuoto['attiDiConcessione'][0]));
check('anno mancante: nessuna riga criteri esclusa', null, $conAnnoMancante->messaggioRigheEscluse('criteri'));
check('anno mancante: nessuna riga atti esclusa', null, $conAnnoMancante->messaggioRigheEscluse('atti'));
check('anno mancante: la riga degli atti e\' pubblicata', true, $conAnnoMancante->hasRigheAttiPubblicabili());

check('nessuna esclusione prima di generare', null, $s->messaggioRigheEscluse('criteri'));

$csv = $s->toCsvCriteri();
check('criteri CSV: 1 intestazione + 1 riga valida (2000 incluso)', 2, count(array_filter(explode("\n", $csv))));
check('criteri CSV: la norma del 1990 non c\'e\'', false, strpos($csv, 'L. 241') !== false);
check('criteri CSV: riga con attuativo 1991 esclusa', false, strpos($csv, 'N. 5') !== false);
$json = json_decode($s->toJsonCriteri('01/01/2026', '01/01/2026') ?? 'null', true);
check('criteri JSON: un solo atto normativo (N. 6)', ['N. 6'], array_column(array_column($json['criteriModalita'], 'attoNormativo'), 'numero'));
check('criteri: 2 righe escluse (senza duplicati tra CSV e JSON)', 2, count($s->getRigheEscluse('criteri')));
check('criteri: il messaggio nomina la norma', true, strpos((string)$s->messaggioRigheEscluse('criteri'), 'L. 241 (1990)') !== false);

$csvAtti = $s->toCsvAttiConcessione();
check('atti CSV: restano solo B e D (A anno 1999, C revoca 1998 esclusi)', 3, count(array_filter(explode("\n", $csvAtti))));
check('atti revoca CSV: D ha revoca 2026, C escluso', 2, count(array_filter(explode("\n", $s->toCsvAttoRevoca()))));
$jsonAtti = json_decode($s->toJsonAtti('01/01/2026', '01/01/2026'), true);
check('atti JSON: 2 atti', 2, count($jsonAtti['attiDiConcessione']));
check('atti: 2 righe escluse', 2, count($s->getRigheEscluse('atti')));
check('atti: il dataset criteri non e\' influenzato', 2, count($s->getRigheEscluse('criteri')));
check('atti pubblicabili', true, $s->hasRigheAttiPubblicabili());

// anno non numerico o con piu' di 4 cifre: prima (int)'abc' = 0 o un anno enorme; ora riga esclusa e motivo nel banner
$strano = new class([], [$atto('X1', 'abc'), $atto('X2', '20255'), $atto('X3', '2024')]) extends Art2627Serializer {
    private $c; private $a;
    public function __construct($c, $a) { $this->c = $c; $this->a = $a; }
    public function fetchRigheCriteri() { return $this->c; }
    public function fetchRigheAtti() { return $this->a; }
};
check('anno non valido: resta solo la riga con anno 2024', 2, count(array_filter(explode("\n", $strano->toCsvAttiConcessione()))));
$msgStrano = (string)$strano->messaggioRigheEscluse('atti');
check('anno non valido: 2 righe escluse', true, strpos($msgStrano, '2 righe') === 0);
check('anno non valido: motivo formato', true, strpos($msgStrano, "X1 (abc): l'anno 'abc' non è un anno valido (servono quattro cifre") !== false);
check('anno non valido: 20255 segnalato', true, strpos($msgStrano, 'X2 (20255)') !== false);

$vuoto = new class([], [$atto('A', '1990')]) extends Art2627Serializer {
    private $c; private $a;
    public function __construct($c, $a) { $this->c = $c; $this->a = $a; }
    public function fetchRigheCriteri() { return $this->c; }
    public function fetchRigheAtti() { return $this->a; }
};
check('tutte le righe escluse: nessun atto pubblicabile, JSON omesso', [false, null], [$vuoto->hasRigheAttiPubblicabili(), $vuoto->toJsonAtti('x', 'y')]);

echo "\n$passed controlli ok, $failed falliti\n";
exit($failed === 0 ? 0 : 1);
