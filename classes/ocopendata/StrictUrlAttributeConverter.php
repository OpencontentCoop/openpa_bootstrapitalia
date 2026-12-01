<?php

use Opencontent\Opendata\Api\AttributeConverter\Url;
use Opencontent\Opendata\Api\Exception\InvalidInputException;
use Opencontent\Opendata\Api\PublicationProcess;

/**
 * Convertitore ocopendata per gli attributi ezurl: come Url, ma con la validazione rigorosa degli
 * indirizzi quando openpa.ini [AttributeHandlers] StrictUrlValidation=enabled (API, form
 * ocopendata_forms, import). Con il flag disabilitato si comporta esattamente come Url.
 *
 * Il valore ricevuto è "url" oppure "url|testo".
 */
class StrictUrlAttributeConverter extends Url
{
    public function validateOnCreate($identifier, $data, eZContentClassAttribute $attribute)
    {
        parent::validateOnCreate($identifier, $data, $attribute);
        $this->strictValidate($identifier, $data);
    }

    public function validateOnUpdate($identifier, $data, eZContentClassAttribute $attribute)
    {
        parent::validateOnUpdate($identifier, $data, $attribute);
        $this->strictValidate($identifier, $data);
    }

    public function set($data, PublicationProcess $process)
    {
        $data = parent::set($data, $process);
        if (is_string($data) && $data !== '' && $this->isStrictForThisAttribute()) {
            $parts = explode('|', $data, 2);
            $parts[0] = StrictUrlChecker::normalize($parts[0]);
            $data = implode('|', $parts);
        }

        return $data;
    }

    private function strictValidate($identifier, $data)
    {
        if (!is_string($data) || !$this->isStrictForThisAttribute()) {
            return;
        }

        $url = StrictUrlChecker::normalize(explode('|', $data, 2)[0]);
        $error = StrictUrlChecker::check($url, StrictUrlSettings::allowedSchemes());
        if ($error !== null) {
            throw new InvalidInputException($error, $identifier, $data);
        }
    }

    private function isStrictForThisAttribute()
    {
        return StrictUrlSettings::isEnabled()
            && !StrictUrlSettings::isSkipped($this->classIdentifier, $this->identifier);
    }
}
