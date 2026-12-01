<?php

/**
 * Validatore del form di modifica: controlla gli attributi ezurl ("link esterno") alla pubblicazione.
 * Attivo solo con openpa.ini [AttributeHandlers] StrictUrlValidation=enabled.
 */
class StrictUrlValidator extends AbstractBootstrapItaliaInputValidator
{
    public function validate(): array
    {
        if (!StrictUrlSettings::isEnabled()) {
            return [];
        }

        $classIdentifier = $this->class->attribute('identifier');
        $schemes = StrictUrlSettings::allowedSchemes();
        $items = [];

        foreach ($this->contentObjectAttributes as $contentObjectAttribute) {
            $contentClassAttribute = $contentObjectAttribute->contentClassAttribute();
            if ($contentClassAttribute->attribute('data_type_string') !== eZURLType::DATA_TYPE_STRING) {
                continue;
            }
            $attributeIdentifier = $contentClassAttribute->attribute('identifier');
            if (StrictUrlSettings::isSkipped($classIdentifier, $attributeIdentifier)) {
                continue;
            }

            $value = $this->hasUrl($contentObjectAttribute);
            if ($value === null) {
                continue; // campo non presente nel form
            }

            $value = StrictUrlChecker::normalize($value);
            if ($value === '') {
                // Il kernel confronta con "" senza togliere gli spazi: qui chiudiamo il caso "solo spazi"
                if ($contentObjectAttribute->validateIsRequired()
                    && empty($this->validationParameters['skip-isRequired'])) {
                    $items[] = [
                        'identifier' => $attributeIdentifier,
                        'text' => sprintf('%s: campo obbligatorio', $contentClassAttribute->attribute('name')),
                    ];
                }
                continue;
            }

            $error = StrictUrlChecker::check($value, $schemes);
            if ($error !== null) {
                $items[] = [
                    'identifier' => $attributeIdentifier,
                    'text' => sprintf('%s: %s', $contentClassAttribute->attribute('name'), $error),
                ];
            }
        }

        return empty($items) ? [] : ['items' => $items];
    }
}
