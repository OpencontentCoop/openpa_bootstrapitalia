<?php

/**
 * Token rifiutato dalla Stanza del Cittadino (HTTP 401) o già scaduto prima della chiamata.
 * Chi la riceve non deve riprovare con lo stesso token.
 */
class StanzaDelCittadinoUnauthorizedException extends Exception
{
    const TOKEN_EXPIRED = 'token_expired';

    public function __construct(string $message = 'Authorization Required', ?Throwable $previous = null)
    {
        parent::__construct($message, 401, $previous);
    }
}
