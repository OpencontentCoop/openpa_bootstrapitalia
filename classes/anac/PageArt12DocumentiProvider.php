<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Espone alla tabella live della pagina "Atti generali" (art.12 co.1-2, cms#484) i documenti con tag del codice di
 * comportamento e dei documenti di programmazione. Stesso principio di PageArt31DocumentiProvider: righe
 * {tipo, data, documento, url} gia' pronte, JSON sicuro per l'incorporamento in pagina. Le righe vengono dalle stesse
 * funzioni di Art12DocumentiSerializer che alimentano il file ANAC (stessa ricerca per tag, stesso criterio di
 * validita'), quindi tabella e file non possono divergere. Registrata in LiveRenderingRegistry sotto art.12-cod e
 * art.12-prog.
 */
class PageArt12DocumentiProvider
{
    public function getCodiceRowsJson()
    {
        return $this->toSafeJson(Serializer\Art12DocumentiSerializer::fetchCodiceTableRows());
    }

    public function getProgrammazioneRowsJson()
    {
        return $this->toSafeJson(Serializer\Art12DocumentiSerializer::fetchProgrammazioneTableRows());
    }

    private function toSafeJson(array $rows)
    {
        return json_encode(
            $rows,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
    }
}
