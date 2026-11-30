<?php
/**
 * Pagine di righe per le tabelle live con paginazione lato server (art.23).
 * Richiesta GET di DataTables (draw, start, length, order, search) piu' i
 * filtri della tabella; risponde JSON. Solo dati di trasparenza pubblici: nessun
 * controllo di accesso oltre alla policy di 'file' (vedi module.php).
 *
 * Tutti i parametri sono validati/convertiti da PageProvvedimentiProvider e
 * Art23Serializer (interi, date Y-m-d, testo ripulito): nessun valore della
 * richiesta finisce non filtrato in una query.
 *
 * @var eZModule $Module
 */
$Module = $Params['Module'];

$schema = isset($_GET['schema']) ? (string)$_GET['schema'] : '';
if (!\OpenPABootstrapItalia\Anac\LiveRenderingRegistry::isServerSide($schema)) {
    return $Module->handleError(eZError::KERNEL_NOT_FOUND, 'kernel');
}
$group = \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::SERVER_SIDE_GROUPS[$schema];

try {
    $provider = new \OpenPABootstrapItalia\Anac\PageProvvedimentiProvider();
    $json = $provider->getTablePageJson($group, $_GET);
} catch (\Throwable $e) {
    eZDebug::writeError($schema . ': ' . $e->getMessage(), 'anac_export/live_rows');
    $json = json_encode(['draw' => isset($_GET['draw']) ? (int)$_GET['draw'] : 0, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => [], 'error' => 'Errore nel caricamento dei dati']);
}

ob_get_clean();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo $json;

eZExecution::cleanExit();
