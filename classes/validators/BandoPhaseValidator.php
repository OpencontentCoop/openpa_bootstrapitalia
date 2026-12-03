<?php

/**
 * Regola "almeno un contenuto per fase" del bando di gara (file, documenti correlati, note, link esterno).
 *
 * Si può spegnere per ente con openpa.ini [AttributeHandlers] BandoPhaseValidation=disabled
 * (default: enabled), ad esempio per chi pubblica i bandi con il solo link alla BDNCP.
 */
class BandoPhaseValidator extends BandoCigValidator
{
    public function validate(): array
    {
        if (OpenPAINI::variable('AttributeHandlers', 'BandoPhaseValidation', 'enabled') === 'disabled') {
            return [];
        }

        return parent::validate();
    }
}
