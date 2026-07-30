<?php

namespace App\Support;

/**
 * Limpia el HTML que escribe el autor antes de mostrarlo a quien responde.
 *
 * El editor guarda props.html tal como se escribio y la vista publica lo
 * renderiza con {!! !!} en diez sitios, porque el formato (negrita, cursiva,
 * saltos) tiene que verse. Sin limpieza, cualquier autor podia meter un
 * <script> y ejecutarlo en el navegador de cada persona que abriera el
 * enlace: la encuesta se comparte con gente que no conoce a quien la creo.
 *
 * Lista blanca y no lista negra: enumerar lo que se prohibe siempre deja
 * fuera algo. Aqui pasa lo que se nombra y nada mas — misma decision que las
 * extensiones permitidas de los archivos subidos.
 */
class SafeHtml
{
    /** Etiquetas de formato, sin atributos. */
    private const PERMITIDAS = ['b', 'strong', 'i', 'em', 'u', 's', 'br', 'span', 'p'];

    public static function clean(?string $html): string
    {
        $html = (string) $html;

        if ($html === '' || ! str_contains($html, '<')) {
            // Sin etiquetas no hay nada que limpiar, pero si que escapar
            return e($html);
        }

        $doc = new \DOMDocument;

        // El HTML del editor es un fragmento: se envuelve para que DOMDocument
        // no le agregue <html><body> por su cuenta, y se declara UTF-8 o los
        // acentos se rompen.
        libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="utf-8" ?><div id="raiz">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();

        $raiz = $doc->getElementById('raiz');

        if (! $raiz) {
            return e(strip_tags($html));
        }

        self::limpiarNodo($raiz);

        $salida = '';

        foreach ($raiz->childNodes as $hijo) {
            $salida .= $doc->saveHTML($hijo);
        }

        return $salida;
    }

    /**
     * Recorre el arbol quitando lo que no esta en la lista.
     *
     * Una etiqueta no permitida se reemplaza por su contenido en vez de
     * borrarse entera: si alguien escribio <div>texto</div>, el texto se
     * queda. Pero <script> y <style> se van con todo su contenido, porque ahi
     * el contenido *es* el codigo.
     */
    private static function limpiarNodo(\DOMNode $nodo): void
    {
        // Copia: la lista viva cambia al mover o borrar nodos
        foreach (iterator_to_array($nodo->childNodes) as $hijo) {
            if ($hijo instanceof \DOMComment) {
                $hijo->parentNode->removeChild($hijo);

                continue;
            }

            if (! $hijo instanceof \DOMElement) {
                continue; // texto: se queda tal cual, y saveHTML lo escapa
            }

            $tag = strtolower($hijo->nodeName);

            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg'], true)) {
                $hijo->parentNode->removeChild($hijo);

                continue;
            }

            self::limpiarNodo($hijo);

            if (! in_array($tag, self::PERMITIDAS, true)) {
                // Se desenvuelve: los hijos suben al lugar de la etiqueta
                while ($hijo->firstChild) {
                    $hijo->parentNode->insertBefore($hijo->firstChild, $hijo);
                }

                $hijo->parentNode->removeChild($hijo);

                continue;
            }

            // Ningun atributo sobrevive: ahi viven onclick, style con url() y href
            foreach (iterator_to_array($hijo->attributes ?? []) as $attr) {
                $hijo->removeAttribute($attr->nodeName);
            }
        }
    }
}
