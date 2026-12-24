<?php
/**
 * Elenco degli errori di export di tutti gli schemi, in JSON, per il modale
 * della toolbar dei redattori. Solo per i ruoli Editor Trasparenza e Editor
 * Struttura Amministrazione trasparente (ExportErrorsOverview::canView()):
 * gli altri ricevono 403. Mai in cache.
 *
 * @var eZModule $Module
 */
use OpenPABootstrapItalia\Anac\ExportErrorsOverview;

ob_get_clean();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!ExportErrorsOverview::canView(eZUser::currentUser())) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    eZExecution::cleanExit();
}

try {
    $items = ExportErrorsOverview::fetchAll();
    echo json_encode(['count' => count($items), 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
} catch (\Throwable $e) {
    eZDebug::writeError($e->getMessage(), 'anac_export/errors');
    http_response_code(500);
    echo json_encode(['error' => 'server']);
}

eZExecution::cleanExit();
