<?php

class BootstrapItaliaPdf
{
    private $gotenbergUrl;

    private $templateUri;

    private $object;

    /**
     * @var array
     */
    private $templateVariables;

    /**
     * @var string
     */
    private $filename;

    /**
     * @var bool
     */
    private $declarePdfUa = false;

    public function __construct(
        eZContentObject $object,
        string $templateUri,
        string $filename,
        array $templateVariables = []
    ) {
        $this->gotenbergUrl = OpenPAINI::variable('PdfSettings', 'GotenbergUri');
        $this->object = $object;
        $this->templateUri = $templateUri;
        $this->templateVariables = $templateVariables;
        $this->filename = $filename;
    }

    /**
     * Aggiunge al pdf i metadati XMP che lo dichiarano PDF/UA-1 (ISO 14289-1).
     * Usare solo con template il cui contenuto sia stato validato (es. con veraPDF, profilo ua1).
     */
    public function declarePdfUa($declare = true)
    {
        $this->declarePdfUa = (bool)$declare;
    }

    private function hasValidUrl()
    {
        return !empty($this->gotenbergUrl);
    }

    public function generateHtml()
    {
        $tpl = eZTemplate::factory();
        $tpl->setVariable('object', $this->object);
        foreach ($this->templateVariables as $key => $value) {
            $tpl->setVariable($key, $value);
        }
        return $tpl->fetch($this->templateUri);
    }

    /**
     * Genera il pdf tramite Gotenberg 9 (route chromium/convert/html).
     * Con Gotenberg 8 il campo nativeTaggedPdf si chiama generateTaggedPdf.
     *
     * @param array $options campi del form Gotenberg (le dimensioni sono in pollici).
     *                       Non usare pdfua=true: Gotenberg rielabora il file con LibreOffice, che sostituisce i font e rompe l'impaginazione.
     * @see https://gotenberg.dev/docs/routes#html-file-into-pdf-route
     */
    public function generatePdf(
        $options = [
            'paperWidth' => '8.27',
            'paperHeight' => '11.7',
            'marginTop' => '0.04',
            'marginBottom' => '0.04',
            'marginLeft' => '0.04',
            'marginRight' => '0.04',
            'preferCssPageSize' => 'false',
            'printBackground' => 'true',
            'nativeTaggedPdf' => 'true',
        ]
    ) {
        if (!$this->hasValidUrl()) {
            throw new RuntimeException('Invalid Gotenberg uri');
        }

        $html = trim($this->generateHtml());
        $tmpDir = rtrim(sys_get_temp_dir(), '/');
        $htmlFile = tempnam($tmpDir, 'pdf_');
        if ($htmlFile === false || file_put_contents($htmlFile, $html) === false) {
            throw new RuntimeException('Unable to write temporary html file');
        }

        try {
            $fields = $options;
            $fields['files'] = new CURLFile($htmlFile, 'text/html', 'index.html');

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, rtrim($this->gotenbergUrl, '/') . '/forms/chromium/convert/html');
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            $data = curl_exec($ch);
            $errno = curl_errno($ch);
            $curlError = curl_error($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } finally {
            @unlink($htmlFile);
        }

        if ($errno) {
            throw new RuntimeException('Unable to generate pdf: ' . $curlError);
        }
        if ($httpCode !== 200 || strpos((string)$data, '%PDF') !== 0) {
            throw new RuntimeException('Unable to generate pdf: http ' . $httpCode . ' ' . substr((string)$data, 0, 300));
        }

        if ($this->declarePdfUa) {
            $data = $this->addPdfUaMetadata($data, $html);
        }

        return $data;
    }

    /**
     * Aggiunge (aggiornamento incrementale) un metadata stream XMP con dc:title, dc:language e pdfuaid:part.
     * Chromium genera pdf taggati ma non scrive questi metadati: senza, il file non risulta PDF/UA.
     * Se il pdf non ha la struttura attesa lo restituisce invariato.
     */
    private function addPdfUaMetadata($pdf, $html)
    {
        $title = $this->filename;
        if (preg_match('#<title>(.*?)</title>#is', $html, $m) && trim($m[1]) !== '') {
            $title = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        $lang = preg_match('#<html[^>]*\blang="([A-Za-z-]+)"#i', $html, $m) ? $m[1] : 'it';

        $trailerPos = strrpos($pdf, 'trailer');
        if ($trailerPos === false
            || !preg_match('#startxref\s+(\d+)\s+%%EOF\s*$#', $pdf, $startXref)
            || !preg_match('#/Size\s+(\d+)#', substr($pdf, $trailerPos), $size)
            || !preg_match('#/Root\s+(\d+)\s+0\s+R#', substr($pdf, $trailerPos), $root)
        ) {
            eZDebug::writeWarning('Struttura pdf non riconosciuta: metadati PDF/UA non aggiunti', __METHOD__);
            return $pdf;
        }

        $rootId = (int)$root[1];
        $metadataId = (int)$size[1];
        $catalogStart = strpos($pdf, "\n" . $rootId . " 0 obj\n");
        $catalogEnd = $catalogStart === false ? false : strpos($pdf, 'endobj', $catalogStart);
        if ($catalogStart === false || $catalogEnd === false) {
            eZDebug::writeWarning('Catalogo pdf non trovato: metadati PDF/UA non aggiunti', __METHOD__);
            return $pdf;
        }
        $catalog = trim(substr($pdf, $catalogStart + strlen("\n" . $rootId . " 0 obj\n"), $catalogEnd - $catalogStart - strlen("\n" . $rootId . " 0 obj\n")));
        if (strpos($catalog, '<<') !== 0 || substr($catalog, -2) !== '>>'
            || strpos($catalog, 'stream') !== false || strpos($catalog, '/Metadata') !== false
        ) {
            eZDebug::writeWarning('Catalogo pdf non modificabile: metadati PDF/UA non aggiunti', __METHOD__);
            return $pdf;
        }
        $catalog = substr($catalog, 0, -2) . "\n/Metadata " . $metadataId . " 0 R>>";

        $escape = function ($value) {
            return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        $xmp = '<?xpacket begin="' . "\xEF\xBB\xBF" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>' . "\n"
            . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:pdfuaid="http://www.aiim.org/pdfua/ns/id/">'
            . '<dc:title><rdf:Alt><rdf:li xml:lang="x-default">' . $escape($title) . '</rdf:li></rdf:Alt></dc:title>'
            . '<dc:language><rdf:Bag><rdf:li>' . $escape($lang) . '</rdf:li></rdf:Bag></dc:language>'
            . '<pdfuaid:part>1</pdfuaid:part>'
            . '</rdf:Description></rdf:RDF></x:xmpmeta>' . "\n"
            . '<?xpacket end="w"?>';

        $info = preg_match('#/Info\s+\d+\s+0\s+R#', substr($pdf, $trailerPos), $infoMatch) ? $infoMatch[0] . "\n" : '';
        $id = preg_match('#/ID\s*\[.*?\]#s', substr($pdf, $trailerPos), $idMatch) ? $idMatch[0] . "\n" : '';

        $out = $pdf . "\n";
        $metadataOffset = strlen($out);
        $out .= $metadataId . " 0 obj\n<</Type /Metadata\n/Subtype /XML\n/Length " . strlen($xmp) . ">>\nstream\n" . $xmp . "\nendstream\nendobj\n";
        $catalogOffset = strlen($out);
        $out .= $rootId . " 0 obj\n" . $catalog . "\nendobj\n";
        $xrefOffset = strlen($out);
        $out .= "xref\n"
            . $rootId . " 1\n" . sprintf('%010d 00000 n ', $catalogOffset) . "\n"
            . $metadataId . " 1\n" . sprintf('%010d 00000 n ', $metadataOffset) . "\n"
            . "trailer\n<</Size " . ($metadataId + 1) . "\n/Root " . $rootId . " 0 R\n" . $info . $id
            . "/Prev " . (int)$startXref[1] . ">>\nstartxref\n" . $xrefOffset . "\n%%EOF\n";

        return $out;
    }

    public function handleDownload($disposition = 'attachment')
    {
        $data = $this->generatePdf();
        $size = strlen($data);
        ob_clean();
        header("Pragma: ");
        header("Cache-Control: ");
        header("Last-Modified: ");
        header("Expires: " . gmdate('D, d M Y H:i:s', time() + 1) . ' GMT');
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $this->filename . '"');
        header('Content-Length: ' . $size);
        header('Content-Transfer-Encoding: binary');
        header('Accept-Ranges: bytes');
        ob_end_clean();
        echo $data;
        eZExecution::cleanExit();
    }
}