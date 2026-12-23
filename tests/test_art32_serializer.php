<?php
/**
 * Art32Serializer (cms#528, art. 32 "Servizi erogati", profilo C1): CSV e JSON
 * di costi contabilizzati (cc), servizi in rete (qs), class action (ca) e
 * carta dei servizi (cs). Logica pura con righe finte (override dei
 * fetchRighe*()), intestazione stub; serve solo il vendor di Composer per
 * JsonSchemaValidator (ogni toJson*() valida l'output contro lo schema reale).
 *
 * Run (immagine cms, worktree montato al path dell'estensione):
 *   docker run --rm --entrypoint php -v "$PWD:/var/www/html/extension/openpa_bootstrapitalia" \
 *     registry.gitlab.com/opencity-labs/sito-istituzionale/cms/app:latest \
 *     /var/www/html/extension/openpa_bootstrapitalia/tests/test_art32_serializer.php
 */
require_once '/var/www/html/vendor/autoload.php';
require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidVocabolarioException.php';
require __DIR__ . '/../classes/anac/InvalidDateException.php';
require __DIR__ . '/../classes/anac/DateRules.php';
require __DIR__ . '/../classes/anac/ExcludedRows.php';
require __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require __DIR__ . '/../classes/anac/Serializer/Art32Serializer.php';
require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';

// stub: l'intestazione reale richiede il kernel eZ, qui non interessa
eval('namespace OpenPABootstrapItalia\\Anac; class IntestazioneProvider { public static function getAmministrazione() { return ["codiceFiscale" => "00000000000", "denominazione" => "Test"]; } }');

use OpenPABootstrapItalia\Anac\Serializer\Art32Serializer;

$passed = 0;
$failed = 0;
function check($label, $expected, $actual)
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

function throws($label, callable $fn, $class, $needle = null)
{
    global $passed, $failed;
    try {
        $fn();
    } catch (\Exception $e) {
        if ($e instanceof $class && ($needle === null || strpos($e->getMessage(), $needle) !== false)) {
            $passed++;
            return;
        }
        $failed++;
        echo "FAIL $label\n  eccezione inattesa: " . get_class($e) . ': ' . $e->getMessage() . "\n";
        return;
    }
    $failed++;
    echo "FAIL $label\n  nessuna eccezione, attesa $class\n";
}

function s(array $costi = [], array $qs = [], array $ca = [])
{
    return new class($costi, $qs, $ca) extends Art32Serializer {
        private $c; private $q; private $a;
        public function __construct($c, $q, $a) { $this->c = $c; $this->q = $q; $this->a = $a; }
        public function fetchRigheCosti() { return $this->c; }
        public function fetchRigheServiziInRete() { return $this->q; }
        public function fetchRigheClassAction() { return $this->a; }
    };
}

function rileggiCsv($csv)
{
    $fh = fopen('php://memory', 'r+');
    fwrite($fh, $csv);
    rewind($fh);
    $righe = [];
    while (($r = fgetcsv($fh, 0, ';')) !== false) {
        $righe[] = $r;
    }
    fclose($fh);

    return $righe;
}

function ca($oggetto, $numero, $data, $url = 'https://h.it/s.pdf', $misure = '')
{
    return ['oggetto' => $oggetto, 'numero' => $numero, 'data_sentenza' => $data, 'url_sentenza' => $url, 'misure' => $misure];
}

// --- identificativi ---
check('identificativo cs', 'art.32-cs', Art32Serializer::SCHEMA_IDENTIFIER_CS);
check('identificativo cc', 'art.32-cc', Art32Serializer::SCHEMA_IDENTIFIER_CC);
check('identificativo qs', 'art.32-qs', Art32Serializer::SCHEMA_IDENTIFIER_QS);
check('identificativo ca', 'art.32-ca', Art32Serializer::SCHEMA_IDENTIFIER_CA);

// --- costi contabilizzati ---
$costi = s([
    ['anno' => '2026', 'servizio' => 'Asili nido', 'costi' => '120.000,55'],
    ['anno' => '2025', 'servizio' => 'Trasporto pubblico locale', 'costi' => ' 2.650.449,88 '],
]);
check('cc CSV ordinato per anno', "ANNO;SERVIZIO;COSTI\n2025;Trasporto pubblico locale;2.650.449,88\n2026;Asili nido;120.000,55\n", $costi->toCsvCosti());
$j = json_decode($costi->toJsonCosti('01/12/2026', '02/12/2026'), true);
check('cc JSON $schema', \OpenPABootstrapItalia\Anac\AnacSchema::url('art.32'), $j['$schema']);
check('cc JSON anno intero', 2025, $j['costiContabilizzati'][0]['anno']);
check('cc JSON costi stringa', '2.650.449,88', $j['costiContabilizzati'][0]['costi']);
check('cc JSON date intestazione', ['01/12/2026', '02/12/2026'], [$j['intestazione']['dataPrimaPubblicazione'], $j['intestazione']['dataUltimaModifica']]);
check('cc JSON un solo ramo', ['$schema', 'intestazione', 'costiContabilizzati'], array_keys($j));

$stessoAnno = s([
    ['anno' => '2026', 'servizio' => 'Musei', 'costi' => '1,00'],
    ['anno' => '2025', 'servizio' => 'Biblioteche', 'costi' => '2,00'],
    ['anno' => '2026', 'servizio' => 'Teatri', 'costi' => '3,00'],
]);
check('cc stesso anno: ordine di input preservato', "ANNO;SERVIZIO;COSTI\n2025;Biblioteche;2,00\n2026;Musei;1,00\n2026;Teatri;3,00\n", $stessoAnno->toCsvCosti());

$accenti = s([['anno' => '2026', 'servizio' => "Servizi cimiteriali – Sant'Anna à", 'costi' => '10,00']]);
check('cc servizio con accenti nel CSV', "Servizi cimiteriali – Sant'Anna à", rileggiCsv($accenti->toCsvCosti())[1][1]);
$jsonAccenti = $accenti->toJsonCosti('01/12/2026', '01/12/2026');
check('cc servizio con accenti nel JSON (non escapato)', true, strpos($jsonAccenti, "Sant'Anna à") !== false);

$vuoto = s();
check('cc vuoto: CSV sola intestazione', "ANNO;SERVIZIO;COSTI\n", $vuoto->toCsvCosti());
check('cc vuoto: JSON omesso', null, $vuoto->toJsonCosti('01/12/2026', '01/12/2026'));
check('cc vuoto: nessuna riga pubblicabile', false, $vuoto->hasRighePubblicabili('costi'));

$vecchi = s([
    ['anno' => '1999', 'servizio' => 'Musei', 'costi' => '1,00'],
    ['anno' => '', 'servizio' => 'Teatri', 'costi' => '2,00'],
    ['anno' => '2024', 'servizio' => 'Parcheggi', 'costi' => '3,00'],
]);
check('cc anno < 2000 e vuoto esclusi dal CSV', "ANNO;SERVIZIO;COSTI\n2024;Parcheggi;3,00\n", $vecchi->toCsvCosti());
$msg = $vecchi->messaggioRigheEscluse('costi');
check('cc messaggio righe escluse cita 1999', true, $msg !== null && strpos($msg, '1999') !== false && strpos($msg, 'Musei') !== false);
check('cc messaggio righe escluse cita la riga senza anno', true, $msg !== null && strpos($msg, 'Teatri') !== false);
$soloVecchi = s([['anno' => '1998', 'servizio' => 'Musei', 'costi' => '1,00']]);
check('cc solo righe < 2000: JSON omesso', null, $soloVecchi->toJsonCosti('01/12/2026', '01/12/2026'));
check('nessuna riga esclusa: messaggio null', null, $costi->messaggioRigheEscluse('costi'));

// --- servizi in rete ---
$testo = "riga1\nriga2; \"citato\"";
$qs = s([], [
    ['anno' => '2026', 'oggetto' => $testo],
    ['anno' => '2025', 'oggetto' => 'Statistiche 2025'],
    ['anno' => '1990', 'oggetto' => 'Troppo vecchio'],
]);
$righeQs = rileggiCsv($qs->toCsvServiziInRete());
check('qs CSV: intestazione + 2 righe dati', 3, count($righeQs));
check('qs CSV intestazione', ['ANNO', 'OGGETTO'], $righeQs[0]);
check('qs CSV ordinato per anno', '2025', $righeQs[1][0]);
check('qs CSV campo multilinea riletto identico', ['2026', $testo], $righeQs[2]);
$jqs = json_decode($qs->toJsonServiziInRete('01/12/2026', '01/12/2026'), true);
check('qs JSON un solo ramo', ['$schema', 'intestazione', 'indaginiServiziInRete'], array_keys($jqs));
check('qs JSON anno intero e oggetto', ['anno' => 2025, 'oggetto' => 'Statistiche 2025'], $jqs['indaginiServiziInRete'][0]);
check('qs riga 1990 segnalata', true, strpos((string)$qs->messaggioRigheEscluse('servizi_in_rete'), '1990') !== false);
check('qs motivo: anno anteriore al 2000', true, strpos((string)$qs->messaggioRigheEscluse('servizi_in_rete'), 'anteriore al 2000') !== false);
check('qs vuoto: JSON omesso', null, s()->toJsonServiziInRete('01/12/2026', '01/12/2026'));
check('qs vuoto: CSV sola intestazione', "ANNO;OGGETTO\n", s()->toCsvServiziInRete());

// --- class action ---
$caS = s([], [], [
    ca('Ricorso A', 'N. 1/2026', '03/02/2026', 'https://h.it/b.pdf'),
    ca('Ricorso B', 'N. 7/2025', '10/06/2025', 'https://h.it/a.pdf', 'Misure adottate'),
]);
check('ca CSV ordinato per data, misure vuota resta vuota',
    "OGGETTO;NUMERO_SENTENZA;DATA_SENTENZA;LINK;MISURE\nRicorso B;N. 7/2025;10/06/2025;https://h.it/a.pdf;Misure adottate\nRicorso A;N. 1/2026;03/02/2026;https://h.it/b.pdf;\n",
    $caS->toCsvClassAction());
$jca = json_decode($caS->toJsonClassAction('01/12/2026', '01/12/2026'), true);
check('ca JSON un solo ramo', ['$schema', 'intestazione', 'classAction'], array_keys($jca));
check('ca JSON oggetto singolo = sentenza piu recente, senza misure', [
    'oggetto' => 'Ricorso A', 'numero' => 'N. 1/2026', 'dataSentenza' => '03/02/2026', 'urlSentenza' => 'https://h.it/b.pdf',
], $jca['classAction']);
$jcaMisure = json_decode(s([], [], [ca('R', 'N. 2', '10/06/2025', 'https://h.it/a.pdf', 'M')])->toJsonClassAction('01/12/2026', '01/12/2026'), true);
check('ca JSON misure presente quando valorizzata', 'M', $jcaMisure['classAction']['misure']);

$parita = s([], [], [
    ca('Primo', 'N. 1', '10/06/2025'),
    ca('Secondo', 'N. 2', '10/06/2025'),
]);
check('ca parita di data: vince l\'ultima nell\'ordine del repository', 'N. 2', json_decode($parita->toJsonClassAction('01/12/2026', '01/12/2026'), true)['classAction']['numero']);

// Formati ammessi: gg/mm/aaaa e g/m/aaaa (DateRules). ISO, solo cifre (aaaammgg diventerebbe una data del 1970),
// timestamp, testo e date impossibili non bloccano lo schema: la riga e' esclusa e segnalata.
$formati = s([], [], [
    ca('P', 'N. pad', '5/6/2025'),
    ca('I', 'N. iso', '2025-06-11'),
    ca('C', 'N. 97', '20250610'),
    ca('T', 'N. 96', (string)mktime(0, 0, 0, 6, 10, 2025)),
    ca('B', 'N. 99', 'boh'),
    ca('X', 'N. 98', '31/02/2025'),
]);
$righeFormati = rileggiCsv($formati->toCsvClassAction());
check('ca solo la data g/m/aaaa e\' pubblicata, normalizzata', [['N. pad', '05/06/2025']], array_map(function ($r) { return [$r[1], $r[2]]; }, array_slice($righeFormati, 1)));
$msgFormati = $formati->messaggioRigheEscluse('class_action');
check('ca 5 righe escluse', true, strpos((string)$msgFormati, '5 righe') === 0);
foreach (['N. iso', 'N. 97', 'N. 96', 'N. 99'] as $n) {
    check("ca messaggio cita $n e il formato", true, strpos((string)$msgFormati, "$n: la data della sentenza") !== false);
}
check('ca messaggio: data impossibile', true, strpos((string)$msgFormati, "N. 98: la data della sentenza '31/02/2025' non esiste nel calendario") !== false);

$caVecchia = s([], [], [
    ca('Vecchia', 'N. 3/1998', '05/05/1998'),
    ca('Senza data', 'N. 4', ''),
    ca('Buona', 'N. 5', '01/01/2024'),
]);
check('ca data < 2000 e data vuota esclusi dal CSV', 2, count(rileggiCsv($caVecchia->toCsvClassAction())));
$msgCa = $caVecchia->messaggioRigheEscluse('class_action');
check('ca messaggio righe escluse', true, $msgCa !== null && strpos($msgCa, 'N. 3/1998') !== false && strpos($msgCa, 'N. 4') !== false);
check('ca solo righe escluse: JSON omesso', null, s([], [], [ca('V', 'N. 1', '01/01/1999')])->toJsonClassAction('01/12/2026', '01/12/2026'));
check('ca vuoto: CSV sola intestazione', "OGGETTO;NUMERO_SENTENZA;DATA_SENTENZA;LINK;MISURE\n", s()->toCsvClassAction());

throws('ca url senza schema rifiutato (per riga, con numero)', function () {
    s([], [], [ca('X', 'N. 1', '01/01/2024', 'www.x.it')])->toJsonClassAction('01/12/2026', '01/12/2026');
}, \OpenPABootstrapItalia\Anac\InvalidVocabolarioException::class, 'N. 1');
throws('ca url con spazio rifiutato (format uri, per riga)', function () {
    s([], [], [ca('X', 'N. 1', '01/01/2024', 'https://h.it/carta servizi.pdf')])->toJsonClassAction('01/12/2026', '01/12/2026');
}, \OpenPABootstrapItalia\Anac\InvalidVocabolarioException::class, 'N. 1');

// link validato per OGNI riga (non solo per la sentenza piu' recente che va nel JSON):
// anche il CSV deve contenere solo url conformi a Url (^https?:// + format uri)
throws('ca link non valido su una sentenza piu vecchia: anche il CSV fallisce', function () {
    s([], [], [
        ca('Vecchia', 'N. 1', '01/01/2024', 'www.bad it/a b.pdf'),
        ca('Nuova', 'N. 2', '01/01/2025', 'https://h.it/ok.pdf'),
    ])->toCsvClassAction();
}, \OpenPABootstrapItalia\Anac\InvalidVocabolarioException::class, 'N. 1');
throws('ca link javascript: rifiutato nel CSV', function () {
    s([], [], [ca('X', 'N. 3', '01/01/2024', 'javascript:alert(1)')])->toCsvClassAction();
}, \OpenPABootstrapItalia\Anac\InvalidVocabolarioException::class, 'N. 3');
throws('ca link con spazio sulla sentenza piu recente: messaggio con il numero', function () {
    s([], [], [ca('X', 'N. 4', '01/01/2024', 'https://h.it/a b.pdf')])->toJsonClassAction('01/12/2026', '01/12/2026');
}, \OpenPABootstrapItalia\Anac\InvalidVocabolarioException::class, 'N. 4');

// --- carta dei servizi ---
check('cs CSV', "LINK\nhttps://h/f.pdf\n", s()->toCsvCarta('https://h/f.pdf'));
$jcs = json_decode(s()->toJsonCarta('https://h.it/f.pdf', '01/12/2026', '02/12/2026'), true);
check('cs JSON solo il proprio ramo', ['$schema', 'intestazione', 'urlCartaServiziStandardQualita'], array_keys($jcs));
check('cs JSON url', 'https://h.it/f.pdf', $jcs['urlCartaServiziStandardQualita']);
throws('cs url non valido rifiutato dal JSON', function () {
    \OpenPABootstrapItalia\Anac\AnacSchema::validate('art.32-cs', s()->toJsonCarta('www.esempio.it/carta.pdf', '01/12/2026', '01/12/2026'));
}, \OpenPABootstrapItalia\Anac\InvalidAnacSchemaException::class);

echo "PASSED $passed, FAILED $failed\n";
exit($failed > 0 ? 1 : 0);
