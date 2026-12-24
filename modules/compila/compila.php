<?php

/**
 * /compila/<object_id>?service_id=<uuid>: modulo del servizio compilato dentro il sito.
 * L'uuid sta in query string e non nel path: widget-formio interpreta ogni uuid nel path come
 * id di una pratica (convenzione del core /pratiche/compila/{uuid}).
 * La configurazione (script custom, sorgente del widget) è quella dell'app service-form.
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$Module->setExitStatus(eZModule::STATUS_IDLE);
$http = eZHTTPTool::instance();

$app = new ServiceCompileBuiltinApp(
    $Module->ViewParameters[0] ?? null,
    $http->hasGetVariable('service_id') ? $http->getVariable('service_id') : null
);

$Result = $app->getModuleResult($Module);
