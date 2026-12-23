<?php
/**
 * ObjectHandlerServiceContentTrasparenza::limitPreviousVersions(): in pagina si
 * elencano al massimo 5 versioni precedenti di ciascun export (le piu'
 * recenti), la versione corrente non conta e non si perde mai.
 * Logica pura, nessun kernel eZ. Run: php tests/test_anac_previous_versions_limit.php
 */
$source = file_get_contents(__DIR__ . '/../classes/services/content_trasparenza.php');
preg_match("/public static function limitPreviousVersions\\(.*?\\n    }\\n/s", $source, $m);
preg_match("/public static function withoutCurrentVersion\\(.*?\\n    }\\n/s", $source, $w);
eval('class LimitUnderTest { const X = 1; ' . $m[0] . (isset($w[0]) ? $w[0] : '') . ' }');

$PASSED = 0; $FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) { $PASSED++; return; }
    $FAILED++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}
function versions($total)
{
    $v = [['id' => 'corrente', 'isLatest' => true]];
    for ($i = 1; $i <= $total; $i++) { $v[] = ['id' => "v$i", 'isLatest' => false]; }

    return $v;
}
$ids = function ($r) { return array_column($r['versions'], 'id'); };

$r = LimitUnderTest::limitPreviousVersions(versions(0), 5);
check('nessuna versione precedente: resta la corrente, non troncato', [['corrente'], false], [$ids($r), $r['truncated']]);
$r = LimitUnderTest::limitPreviousVersions(versions(3), 5);
check('3 precedenti: tutte, non troncato', [['corrente', 'v1', 'v2', 'v3'], false], [$ids($r), $r['truncated']]);
$r = LimitUnderTest::limitPreviousVersions(versions(5), 5);
check('esattamente 5 precedenti: tutte, non troncato', [['corrente', 'v1', 'v2', 'v3', 'v4', 'v5'], false], [$ids($r), $r['truncated']]);
$r = LimitUnderTest::limitPreviousVersions(versions(6), 5);
check('6 precedenti: le prime 5 e troncato', [['corrente', 'v1', 'v2', 'v3', 'v4', 'v5'], true], [$ids($r), $r['truncated']]);
$r = LimitUnderTest::limitPreviousVersions(versions(40), 5);
check('40 precedenti: le prime 5 (le piu\' recenti) e troncato', [['corrente', 'v1', 'v2', 'v3', 'v4', 'v5'], true], [$ids($r), $r['truncated']]);
$r = LimitUnderTest::limitPreviousVersions([], 5);
check('nessuna versione', [[], false], [$ids($r), $r['truncated']]);

// dataset nascosto: sparisce il file corrente, restano le versioni precedenti (anche una sola)
$export = ['latest_urls' => ['csv' => 'u'], 'last_modified' => '01/12/2026', 'last_modified_time' => '10:00', 'versions' => versions(1), 'schema' => 's'];
$h = LimitUnderTest::withoutCurrentVersion($export);
check('nascosto: nessun file corrente', [[], null, null], [$h['latest_urls'], $h['last_modified'], $h['last_modified_time']]);
check('nascosto: resta solo la versione precedente', ['v1'], array_column($h['versions'], 'id'));
check('nascosto senza versioni precedenti: nessuna voce', null, LimitUnderTest::withoutCurrentVersion(['versions' => versions(0)] + $export));

echo "\n$PASSED controlli ok, $FAILED falliti\n";
exit($FAILED === 0 ? 0 : 1);
