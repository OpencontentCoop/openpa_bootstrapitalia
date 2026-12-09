<?php

/**
 * Compilazione del modulo di un servizio dentro il sito: modulo /compila/<object_id>?service_id=<uuid>.
 *
 * Riusa l'app service-form (stesso widget, stessa configurazione) con parametri validati:
 * - <object_id> (path) è il contenuto public_service del sito, da cui si costruisce la breadcrumb;
 * - <uuid> (query string) è il servizio dell'area personale passato al widget, e deve comparire
 *   nel link di uno dei canali del Servizio (coerenza: un indirizzo modificato a mano non può
 *   mostrare il modulo di un servizio sotto la breadcrumb di un altro).
 *   Non sta nel path perché widget-formio interpreta ogni uuid nel path come id di una pratica.
 * Se uno dei controlli fallisce il servizio risulta assente e il template mostra
 * "Servizio momentaneamente non disponibile".
 */
class ServiceCompileBuiltinApp extends ServiceFormBuiltinApp
{
    /** @var eZContentObject|null */
    private $compileServiceObject;

    /** @var string|null */
    private $compileServiceId;

    public function __construct($objectId, $serviceId)
    {
        parent::__construct('Fill out the form');
        $serviceId = is_string($serviceId) ? strtolower($serviceId) : '';
        $object = self::fetchServiceObject($objectId);
        if ($object instanceof eZContentObject
            && ServiceSync::isUuid($serviceId)
            && self::hasChannelWithServiceId($object, $serviceId)) {
            $this->compileServiceObject = $object;
            $this->compileServiceId = $serviceId;
        }
    }

    protected function getServiceId(): ?string
    {
        return $this->compileServiceId;
    }

    protected function getServiceObject()
    {
        return $this->compileServiceObject;
    }

    private static function fetchServiceObject($objectId): ?eZContentObject
    {
        if (!is_string($objectId) && !is_int($objectId)) {
            return null;
        }
        if (!preg_match('/^[1-9][0-9]{0,9}$/', (string)$objectId)) {
            return null;
        }
        $object = eZContentObject::fetch((int)$objectId);
        if (!$object instanceof eZContentObject
            || $object->attribute('class_identifier') !== 'public_service'
            || !$object->attribute('can_read')
            || !$object->mainNode() instanceof eZContentObjectTreeNode) {
            return null;
        }

        return $object;
    }

    private static function hasChannelWithServiceId(eZContentObject $object, string $serviceId): bool
    {
        $dataMap = $object->dataMap();
        if (!isset($dataMap['has_channel']) || !$dataMap['has_channel']->hasContent()) {
            return false;
        }
        $channelIdList = array_filter(array_map('intval', explode('-', $dataMap['has_channel']->toString())));
        foreach (OpenPABase::fetchObjects($channelIdList) as $channel) {
            if (!$channel instanceof eZContentObject) {
                continue;
            }
            $channelDataMap = $channel->dataMap();
            if (!isset($channelDataMap['channel_url'])) {
                continue;
            }
            $url = (string)$channelDataMap['channel_url']->attribute('content');
            if (stripos($url, $serviceId) !== false) {
                return true;
            }
        }

        return false;
    }
}
