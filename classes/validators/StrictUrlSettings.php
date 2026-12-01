<?php

/**
 * Impostazioni (openpa.ini, [AttributeHandlers]) della validazione rigorosa degli URL.
 *
 * StrictUrlValidation=enabled|disabled        default: disabled
 * StrictUrlAllowedSchemes[]=https             schemi ammessi (default: http, https, mailto, tel)
 * StrictUrlSkip[]=classe/attributo            attributi esclusi dal controllo
 */
final class StrictUrlSettings
{
    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return OpenPAINI::variable('AttributeHandlers', 'StrictUrlValidation', 'disabled') === 'enabled';
    }

    /**
     * @return string[]
     */
    public static function allowedSchemes()
    {
        $schemes = array_values(array_filter(
            (array)OpenPAINI::variable('AttributeHandlers', 'StrictUrlAllowedSchemes', []),
            function ($scheme) {
                return trim((string)$scheme) !== '';
            }
        ));

        return empty($schemes) ? StrictUrlChecker::DEFAULT_SCHEMES : $schemes;
    }

    /**
     * @param string $classIdentifier
     * @param string $attributeIdentifier
     * @return bool
     */
    public static function isSkipped($classIdentifier, $attributeIdentifier)
    {
        $skip = (array)OpenPAINI::variable('AttributeHandlers', 'StrictUrlSkip', []);

        return in_array($classIdentifier . '/' . $attributeIdentifier, $skip, true);
    }
}
