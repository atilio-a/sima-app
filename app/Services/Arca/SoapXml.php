<?php
namespace App\Services\Arca;

/**
 * Lectura de respuestas SOAP de ARCA con DOM/XPath, por nombre local del elemento
 * (independiente de prefijos y namespaces). Reemplaza el parseo con expresiones regulares,
 * que confundía etiquetas con prefijo común (p. ej. <FchVto> y <FchVtoPago>, <CAE> y <CAEFchVto>).
 */
class SoapXml
{
    /** @var \DOMXPath|null */
    private $xp;

    public function __construct($xml)
    {
        $xml = (string)$xml;
        if (trim($xml) === '') {
            $this->xp = null;
            return;
        }
        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        // LIBXML_NONET: nunca resolver entidades/DTD externas
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $this->xp = $ok ? new \DOMXPath($doc) : null;
    }

    public function isValid()
    {
        return $this->xp !== null;
    }

    /**
     * Nodos descendientes con ese nombre local (opcionalmente dentro de $context).
     * @return \DOMElement[]
     */
    public function nodes($localName, ?\DOMNode $context = null)
    {
        if ($this->xp === null) {
            return array();
        }
        $expr = ($context ? './/' : '//') . "*[local-name()='" . self::safeName($localName) . "']";
        $list = $context ? $this->xp->query($expr, $context) : $this->xp->query($expr);
        $out = array();
        if ($list) {
            foreach ($list as $n) {
                $out[] = $n;
            }
        }
        return $out;
    }

    /**
     * Texto del primer nodo con ese nombre local, o $default si no existe.
     */
    public function text($localName, ?\DOMNode $context = null, $default = '')
    {
        $nodes = $this->nodes($localName, $context);
        return !empty($nodes) ? trim($nodes[0]->textContent) : $default;
    }

    /**
     * Lista de mensajes "[Code] Msg" de un contenedor (Err dentro de Errors, Obs dentro de Observaciones).
     */
    public function messages($itemName, ?\DOMNode $context = null)
    {
        $list = array();
        foreach ($this->nodes($itemName, $context) as $node) {
            $list[] = '[' . $this->text('Code', $node) . '] ' . $this->text('Msg', $node);
        }
        return $list;
    }

    /**
     * Mensaje de un SOAP Fault (SOAP 1.1 faultstring o SOAP 1.2 Reason/Text).
     */
    public function fault()
    {
        $f = $this->text('faultstring');
        if ($f === '') {
            $f = $this->text('Text');
        }
        return $f;
    }

    /**
     * Convierte AAAAMMDD a AAAA-MM-DD; devuelve null si no tiene ese formato.
     */
    public static function fecha($raw)
    {
        $raw = trim((string)$raw);
        if (!preg_match('/^\d{8}$/', $raw)) {
            return null;
        }
        return substr($raw, 0, 4) . '-' . substr($raw, 4, 2) . '-' . substr($raw, 6, 2);
    }

    private static function safeName($name)
    {
        return preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$name);
    }
}
