<?php
/**
 * Art42Serializer (cms#530, art. 42 "Interventi straordinari e di emergenza",
 * profilo C1): CSV e JSON dei provvedimenti dal dataset
 * `provvedimenti_straordinari`. Logica pura con righe finte (override di
 * fetchRighe()), intestazione stub; serve solo il vendor di Composer per
 * JsonSchemaValidator (toJson() valida l'output contro lo schema reale).
 *
 * Run (immagine cms, worktree montato al path dell'estensione):
 *   docker run --rm --entrypoint php -v "$PWD:/var/www/html/extension/openpa_bootstrapitalia" \
 *     registry.gitlab.com/opencity-labs/sito-istituzionale/cms/app:latest \
 *     /var/www/html/extension/openpa_bootstrapitalia/tests/test_art42_serializer.php
 */
require_once '/var/www/html/vendor/autoload.php';
require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidVocabolarioException.php';
require __DIR__ . '/../classes/anac/InvalidDateException.php';
require __DIR__ . '/../classes/anac/DateRules.php';
require __DIR__ . '/../classes/anac/ExcludedRows.php';
require __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require __DIR__ . '/../classes/anac/Serializer/Art42Serializer.php';
require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';

// stub: l'intestazione reale richiede il kernel eZ, qui non interessa
eval('namespace OpenPABootstrapItalia\\Anac; class IntestazioneProvider { public static function getAmministrazione() { return ["codiceFiscale" => "00000000000", "denominazione" => "Test"]; } }');

use OpenPABootstrapItalia\Anac\Serializer\Art42Serializer;
use OpenPABootstrapItalia\Anac\InvalidVocabolarioException;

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

function s(array $righe)
{
    return new class($righe) extends Art42Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRighe() { return $this->r; }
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

/** Riga del dataset con i soli campi obbligatori, sovrascrivibili. */
function riga(array $override = [])
{
    return array_merge([
        'data_adozione' => '01/07/2024',
        'normativa' => 'Art. 50 co. 7-bis D.Lgs. 267/2000',
        'soggetto_proponente' => 'Sindaco',
        'soggetto_che_adotta' => '',
        'tipologia' => 'Ordinanza',
        'oggetto' => 'Ripristino sicurezza',
        'numero' => '321/2024',
        'norme_derogate' => '',
        'motivi_deroga' => '',
        'provvedimento' => 'https://www.ente.it/ordinanza_321.pdf',
        'termine_iniziale' => '01/09/2024',
        'termine_finale' => '01/01/2026',
        'proroga_termine' => '',
        'costi_previsti' => '234,50',
        'costi_sostenuti' => '',
    ], $override);
}

$intestazione = 'NORMATIVA;SOGGETTO_PROPONENTE;SOGGETTO_CHE_ADOTTA;TIPOLOGIA;OGGETTO;NUMERO;DATA;NORME_DEROGATE;MOTIVI_DEROGA;PROVVEDIMENTO;TERMINE_INIZIALE;TERMINE_FINALE;PROROGA_TERMINE;COSTI_PREVISTI;COSTI_SOSTENUTI';

// --- costanti ---
check('identificativo', 'art.42', Art42Serializer::SCHEMA_IDENTIFIER);
check('schema url', 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.42-v1.0.schema.json', \OpenPABootstrapItalia\Anac\AnacSchema::url('art.42'));

// --- riga completa: ogni colonna al suo posto (valori distinti per campo) ---
$completa = [
    'data_adozione' => '02/03/2025',
    'normativa' => 'normativa',
    'soggetto_proponente' => 'soggetto_proponente',
    'soggetto_che_adotta' => 'soggetto_che_adotta',
    'tipologia' => 'tipologia',
    'oggetto' => 'oggetto',
    'numero' => 'numero',
    'norme_derogate' => 'norme_derogate',
    'motivi_deroga' => 'motivi_deroga',
    'provvedimento' => 'https://h.it/provvedimento.pdf',
    'termine_iniziale' => '03/03/2025',
    'termine_finale' => '04/03/2025',
    'proroga_termine' => '05/03/2025',
    'costi_previsti' => '1.500,00',
    'costi_sostenuti' => '450,66',
];
$s = s([$completa]);
$csv = $s->toCsv();
$righeCsv = rileggiCsv($csv);
check('intestazione csv esatta', $intestazione, explode("\n", $csv)[0]);
check('riga completa: colonne nell\'ordine ANAC', [
    'normativa', 'soggetto_proponente', 'soggetto_che_adotta', 'tipologia', 'oggetto', 'numero',
    '02/03/2025', 'norme_derogate', 'motivi_deroga', 'https://h.it/provvedimento.pdf',
    '03/03/2025', '04/03/2025', '05/03/2025', '1.500,00', '450,66',
], $righeCsv[1]);
check('csv: una riga dati', 2, count($righeCsv));
$json = json_decode($s->toJson('01/01/2026', '02/01/2026'), true);
check('json $schema', \OpenPABootstrapItalia\Anac\AnacSchema::url('art.42'), $json['$schema']);
check('json chiavi root', ['$schema', 'intestazione', 'provvedimenti'], array_keys($json));
check('json intestazione date', ['01/01/2026', '02/01/2026'], [$json['intestazione']['dataPrimaPubblicazione'], $json['intestazione']['dataUltimaModifica']]);
check('json provvedimento completo, chiavi e valori nell\'ordine', [
    'normativa' => 'normativa',
    'proponente' => 'soggetto_proponente',
    'responsabile' => 'soggetto_che_adotta',
    'tipologia' => 'tipologia',
    'oggetto' => 'oggetto',
    'numero' => 'numero',
    'dataAdozione' => '02/03/2025',
    'normeDerogate' => 'norme_derogate',
    'motivazioniDeroga' => 'motivi_deroga',
    'provvedimento' => 'https://h.it/provvedimento.pdf',
    'termineIniziale' => '03/03/2025',
    'termineFinale' => '04/03/2025',
    'proroga' => '05/03/2025',
    'costiPrevisti' => '1.500,00',
    'costiSostenuti' => '450,66',
], $json['provvedimenti'][0]);
check('nessuna riga esclusa', null, $s->messaggioRigheEscluse());

// --- ordinamento per data di adozione decrescente ---
$s = s([
    riga(['numero' => 'A', 'data_adozione' => '10/03/2025']),
    riga(['numero' => 'B', 'data_adozione' => '01/12/2025']),
    riga(['numero' => 'C', 'data_adozione' => '15/06/2024']),
]);
check('csv ordinato per data decrescente', ['B', 'A', 'C'], array_column(array_slice(rileggiCsv($s->toCsv()), 1), 5));
$json = json_decode($s->toJson('01/01/2026', '01/01/2026'), true);
check('json ordinato per data decrescente', ['B', 'A', 'C'], array_column($json['provvedimenti'], 'numero'));

// --- stessa data: resta l'ordine del repository, uguale in CSV e JSON ---
// Input NON alfabetico (C, A, B): senza l'indice come tie-break array_multisort
// confronterebbe le righe intere e le metterebbe in ordine di NUMERO.
$s = s([
    riga(['numero' => 'X', 'data_adozione' => '01/01/2024']),
    riga(['numero' => 'C', 'data_adozione' => '05/05/2025', 'normativa' => 'A-normativa']),
    riga(['numero' => 'A', 'data_adozione' => '05/05/2025', 'normativa' => 'B-normativa']),
    riga(['numero' => 'B', 'data_adozione' => '05/05/2025', 'normativa' => 'C-normativa']),
]);
check('stessa data: ordine di input nel csv', ['C', 'A', 'B', 'X'], array_column(array_slice(rileggiCsv($s->toCsv()), 1), 5));
$json = json_decode($s->toJson('01/01/2026', '01/01/2026'), true);
check('stessa data: ordine di input nel json', ['C', 'A', 'B', 'X'], array_column($json['provvedimenti'], 'numero'));

// --- opzionali vuoti: celle vuote nel CSV, chiavi omesse nel JSON ---
$s = s([riga()]);
$r = rileggiCsv($s->toCsv())[1];
check('opzionali vuoti: celle csv vuote', ['', '', '', '', ''], [$r[2], $r[7], $r[8], $r[12], $r[14]]);
$p = json_decode($s->toJson('01/01/2026', '01/01/2026'), true)['provvedimenti'][0];
foreach (['responsabile', 'normeDerogate', 'motivazioniDeroga', 'proroga', 'costiSostenuti'] as $chiave) {
    check("opzionale vuoto: chiave $chiave omessa", false, array_key_exists($chiave, $p));
}
// spazi soli contano come vuoto
$p = json_decode(s([riga(['soggetto_che_adotta' => '  ', 'costi_sostenuti' => ' '])])->toJson('01/01/2026', '01/01/2026'), true)['provvedimenti'][0];
check('opzionale di soli spazi: chiave omessa', [false, false], [array_key_exists('responsabile', $p), array_key_exists('costiSostenuti', $p)]);

// --- testo con a-capo, ; e virgolette: CSV parsabile ---
$testo = "riga1\nriga2; \"citato\"";
$s = s([riga(['oggetto' => $testo, 'motivi_deroga' => "a;b\nc"])]);
$righeCsv = rileggiCsv($s->toCsv());
check('a-capo e ;: una sola riga dati', 2, count($righeCsv));
check('a-capo e ;: 15 colonne', 15, count($righeCsv[1]));
check('a-capo e ;: oggetto identico', $testo, $righeCsv[1][4]);
check('a-capo e ;: motivi identici', "a;b\nc", $righeCsv[1][8]);

// --- accenti e apostrofi tali e quali ---
$accenti = "Art. 50 co. 7-bis – Sant'Anna à";
$s = s([riga(['normativa' => $accenti])]);
check('accenti nel csv', $accenti, rileggiCsv($s->toCsv())[1][0]);
$raw = $s->toJson('01/01/2026', '01/01/2026');
check('accenti nel json non escapati', true, strpos($raw, $accenti) !== false);

// --- date: formati ammessi (g/m/aaaa e gg/mm/aaaa), le altre righe sono escluse e segnalate ---
$s = s([riga(['data_adozione' => '5/6/2025', 'termine_iniziale' => '5/6/2025', 'termine_finale' => '31/1/2026', 'proroga_termine' => '7/2/2026'])]);
$r = rileggiCsv($s->toCsv())[1];
check('date normalizzate gg/mm/aaaa', ['05/06/2025', '05/06/2025', '31/01/2026', '07/02/2026'], [$r[6], $r[10], $r[11], $r[12]]);

$casi = [
    ['N.97', ['data_adozione' => '20250605'], "il campo data di adozione '20250605' non è scritto nel formato gg/mm/aaaa"],
    ['N.96', ['termine_iniziale' => '2025-06-05'], "il campo termine iniziale '2025-06-05' non è scritto nel formato gg/mm/aaaa"],
    ['N.95', ['termine_finale' => '2026-01-31T00:00:00'], "il campo termine finale '2026-01-31T00:00:00' non è scritto"],
    ['N.98', ['termine_finale' => '31/02/2025'], "il campo termine finale '31/02/2025' non esiste nel calendario"],
    ['N.99', ['proroga_termine' => 'boh'], "il campo proroga del termine 'boh' non è scritto nel formato gg/mm/aaaa"],
];
foreach ($casi as list($numero, $campi, $atteso)) {
    $s = s([riga(['numero' => $numero] + $campi), riga(['numero' => 'OK'])]);
    check("$numero: riga esclusa, le altre escono", ['OK'], array_column(array_slice(rileggiCsv($s->toCsv()), 1), 5));
    $msg = (string)$s->messaggioRigheEscluse();
    check("$numero: banner col motivo", true, strpos($msg, "$numero (") !== false && strpos($msg, $atteso) !== false);
}
// una riga gia' incompleta: il motivo e' il campo obbligatorio mancante, non la data
$s = s([riga(['numero' => 'INCOMPLETA', 'data_adozione' => '20250605', 'costi_previsti' => '']), riga(['numero' => 'OK2'])]);
check('data invalida + obbligatorio vuoto: riga esclusa, nessuna eccezione', ['OK2'], array_column(array_slice(rileggiCsv($s->toCsv()), 1), 5));
check('data invalida + obbligatorio vuoto: citata nel banner', true, strpos((string)$s->messaggioRigheEscluse(), 'INCOMPLETA') !== false);
check('data invalida + obbligatorio vuoto: motivo = campo mancante', true, strpos((string)$s->messaggioRigheEscluse(), 'manca il campo costi previsti') !== false);

// --- righe escluse: data < 2000 o obbligatorio mancante ---
$s = s([
    riga(['numero' => 'OK', 'data_adozione' => '01/01/2025']),
    riga(['numero' => 'VECCHIO', 'data_adozione' => '05/05/1998']),
    riga(['numero' => 'PROROGA', 'proroga_termine' => '01/01/1999']),
    riga(['numero' => 'SENZA-NORMATIVA', 'normativa' => '']),
    riga(['numero' => 'SENZA-COSTI', 'costi_previsti' => ' ']),
    riga(['numero' => 'SENZA-DATA', 'data_adozione' => '']),
]);
check('escluse: nel csv solo la riga valida', ['OK'], array_column(array_slice(rileggiCsv($s->toCsv()), 1), 5));
check('escluse: nel json solo la riga valida', ['OK'], array_column(json_decode($s->toJson('01/01/2026', '01/01/2026'), true)['provvedimenti'], 'numero'));
$msg = (string)$s->messaggioRigheEscluse();
foreach (['VECCHIO', 'PROROGA', 'SENZA-NORMATIVA', 'SENZA-COSTI', 'SENZA-DATA'] as $numero) {
    check("messaggio cita $numero", true, strpos($msg, $numero) !== false);
}
check('messaggio non cita la riga valida', false, strpos($msg, 'OK (') !== false);
$s = s([riga(['numero' => 'SOLO-VECCHIO', 'data_adozione' => '05/05/1998'])]);
check('solo righe escluse: nessuna riga pubblicabile', false, $s->hasRighePubblicabili());
check('solo righe escluse: json null', null, $s->toJson('01/01/2026', '01/01/2026'));

// --- obbligatori vuoti con etichetta di ripiego; url vuoto escluso, non eccezione ---
$s = s([
    riga(['numero' => '', 'data_adozione' => '01/01/2025', 'normativa' => '']),
    riga(['numero' => 'SENZA-URL', 'provvedimento' => '']),
    riga(['numero' => 'DOPPIO', 'normativa' => '']),
    riga(['numero' => 'DOPPIO', 'normativa' => '']),
]);
check('obbligatori vuoti: nessuna riga pubblicabile', false, $s->hasRighePubblicabili());
$msg = (string)$s->messaggioRigheEscluse();
check('numero vuoto: etichetta "senza numero"', true, strpos($msg, 'senza numero (01/01/2025)') !== false);
check('url vuoto: riga esclusa e citata', true, strpos($msg, 'SENZA-URL') !== false);
check('due righe con la stessa etichetta: contate entrambe', true, strpos($msg, '4 provvedimenti') === 0);
check('data adozione vuota: etichetta "senza data"', true, strpos((string)s([riga(['numero' => 'N', 'data_adozione' => ''])])->messaggioRigheEscluse(), 'N (senza data)') !== false);

// --- URL del provvedimento ---
foreach (['www.x.it/a.pdf', 'https://h.it/a b.pdf', 'https://h.it/qualità.pdf', '/content/download/1/2'] as $url) {
    throws("url non valido '$url' => eccezione con numero", function () use ($url) {
        s([riga(['numero' => 'N.URL', 'provvedimento' => $url])])->toCsv();
    }, InvalidVocabolarioException::class, 'N.URL');
}
throws('url con schema maiuscolo (lo schema ANAC e\' case-sensitive) => eccezione con numero', function () {
    s([riga(['numero' => 'N.MAIU', 'provvedimento' => 'HTTPS://h.it/a.pdf'])])->toCsv();
}, InvalidVocabolarioException::class, 'N.MAIU');

// --- importi non nel formato ANAC (API/import che salta il normalizer): eccezione con numero e campo ---
foreach (['1500', '1.500', '234,5', '1500,00 €'] as $importo) {
    throws("importo '$importo' => eccezione con numero e campo", function () use ($importo) {
        s([riga(['numero' => 'N.IMP', 'costi_sostenuti' => $importo])])->toCsv();
    }, InvalidVocabolarioException::class, "campo costi sostenuti del provvedimento 'N.IMP'");
}

check('url http accettato', 'http://h.it/a.pdf', rileggiCsv(s([riga(['provvedimento' => 'http://h.it/a.pdf'])])->toCsv())[1][9]);

// --- importi tali e quali ---
$r = rileggiCsv(s([riga(['costi_previsti' => '1.500,00', 'costi_sostenuti' => '-9.999,99'])])->toCsv())[1];
check('importi tali e quali', ['1.500,00', '-9.999,99'], [$r[13], $r[14]]);

// --- righe lette una sola volta: se il dataset cambia tra hasRighePubblicabili()
// e toJson() (cron in corso mentre il redattore cancella), CSV e JSON restano coerenti ---
$mutevole = new class([riga(['numero' => 'M1'])]) extends Art42Serializer {
    private $r; public $letture = 0;
    public function __construct($r) { $this->r = $r; }
    public function fetchRighe() { $this->letture++; return $this->letture === 1 ? $this->r : []; }
};
check('memo: pubblicabile', true, $mutevole->hasRighePubblicabili());
check('memo: csv con la riga', 'M1', rileggiCsv($mutevole->toCsv())[1][5]);
check('memo: json non null dopo modifica del dataset', true, $mutevole->toJson('01/01/2026', '01/01/2026') !== null);
check('memo: una sola lettura del dataset', 1, $mutevole->letture);

// --- dataset vuoto ---
$s = s([]);
check('vuoto: nessuna riga pubblicabile', false, $s->hasRighePubblicabili());
check('vuoto: json null', null, $s->toJson('01/01/2026', '01/01/2026'));
check('vuoto: csv sola intestazione', $intestazione . "\n", $s->toCsv());
check('vuoto: nessun messaggio', null, $s->messaggioRigheEscluse());
check('una riga valida: pubblicabile', true, s([riga()])->hasRighePubblicabili());

echo "\n$passed controlli ok, $failed falliti\n";
exit($failed === 0 ? 0 : 1);
