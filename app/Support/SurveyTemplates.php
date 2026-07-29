<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Catalogo de plantillas de encuesta.
 *
 * Vivia dentro de SurveyController, donde solo servia para crear una encuesta
 * nueva. Al extraerlo, el builder tambien puede ofrecer las mismas plantillas
 * sin duplicar definiciones: una plantilla se agrega una sola vez y aparece en
 * los dos flujos.
 */
class SurveyTemplates
{
    /**
     * @return array<string, array>
     */
    public static function catalog(): array
    {
        return [
            'customer_satisfaction' => [
                'title' => 'Satisfaccion del cliente',
                'description' => 'Mide experiencia, recomendacion y oportunidades de mejora despues de una compra o servicio.',
                'tag' => 'Clientes',
                'accent' => '#1f6f5c',
                'icon' => 'CS',
                'questions' => [
                    self::radio('Como calificarias la calidad del producto o servicio?', ['Excelente', 'Muy buena', 'Buena', 'Regular', 'Mala']),
                    self::yesNo('El producto o servicio cumplio con tus expectativas?'),
                    self::stars('Como calificarias la atencion recibida?'),
                    self::numeric('Del 1 al 10, que tan probable es que nos recomiendes?', 1, 10),
                    self::radio('Que aspecto fue mas importante para tu experiencia?', ['Calidad', 'Precio', 'Tiempo de respuesta', 'Atencion', 'Facilidad de uso']),
                    self::textQuestion('Que deberiamos mejorar?', 'Escribe tu sugerencia principal'),
                ],
            ],
            'event_registration' => [
                'title' => 'Registro de evento',
                'description' => 'Recopila datos de asistentes, preferencias y requerimientos para organizar un evento.',
                'tag' => 'Eventos',
                'accent' => '#2563a8',
                'icon' => 'EV',
                'questions' => [
                    self::textQuestion('Nombre completo', 'Escribe tu nombre completo'),
                    self::textQuestion('Correo electronico', 'tu@correo.com'),
                    self::textQuestion('Telefono', '(55) 1234 5678'),
                    self::select('Tipo de entrada', ['General', 'VIP', 'Invitado', 'Prensa']),
                    self::radio('Como asistiras?', ['Presencial', 'En linea']),
                    self::check('Que temas te interesan?', ['Networking', 'Talleres', 'Conferencias', 'Demostraciones']),
                    self::textQuestion('Requerimientos especiales', 'Alergias, accesibilidad u otro comentario'),
                ],
            ],
            'product_feedback' => [
                'title' => 'Feedback de producto',
                'description' => 'Obtiene comentarios accionables sobre funciones, facilidad de uso y valor percibido.',
                'tag' => 'Producto',
                'accent' => '#5b4bb5',
                'icon' => 'PF',
                'questions' => [
                    self::numeric('Del 1 al 10, que tan util te resulta el producto?', 1, 10),
                    self::radio('Que tan facil fue usarlo?', ['Muy facil', 'Facil', 'Neutral', 'Dificil', 'Muy dificil']),
                    self::check('Que funciones usas con mas frecuencia?', ['Panel principal', 'Reportes', 'Plantillas', 'Colaboracion', 'Exportaciones']),
                    self::textQuestion('Que problema intentabas resolver?', 'Describe el contexto de uso'),
                    self::textQuestion('Que funcion agregarias o cambiarias?', 'Comparte tu idea'),
                    self::yesNo('Recomendarias este producto a otra persona?'),
                ],
            ],
            'employee_evaluation' => [
                'title' => 'Evaluacion de empleados',
                'description' => 'Evalua desempeno, comunicacion, colaboracion y oportunidades de desarrollo.',
                'tag' => 'Equipo',
                'accent' => '#4453a8',
                'icon' => 'HR',
                'questions' => [
                    self::textQuestion('Nombre de la persona evaluada', 'Nombre completo'),
                    self::select('Area o departamento', ['Ventas', 'Operacion', 'Producto', 'Administracion', 'Soporte']),
                    self::numeric('Cumplimiento de objetivos', 1, 5),
                    self::numeric('Comunicacion y seguimiento', 1, 5),
                    self::numeric('Trabajo en equipo', 1, 5),
                    self::textQuestion('Fortalezas principales', 'Describe comportamientos concretos'),
                    self::textQuestion('Oportunidades de mejora', 'Describe acciones recomendadas'),
                ],
            ],
            'market_research' => [
                'title' => 'Encuesta de mercado',
                'description' => 'Explora preferencias, habitos de compra y sensibilidad de precio de una audiencia.',
                'tag' => 'Marketing',
                'accent' => '#9a6a24',
                'icon' => 'MR',
                'show_footer' => false,
                'questions' => [
                    self::select('Rango de edad', ['18-24', '25-34', '35-44', '45-54', '55+']),
                    self::radio('Con que frecuencia compras este tipo de producto?', ['Semanal', 'Mensual', 'Cada 3 meses', 'Rara vez', 'Nunca']),
                    self::check('Que factores influyen en tu decision?', ['Precio', 'Calidad', 'Marca', 'Recomendaciones', 'Disponibilidad']),
                    self::radio('Donde sueles comprar?', ['Tienda fisica', 'Sitio web', 'Marketplace', 'Redes sociales']),
                    self::numeric('Del 1 al 10, que tan interesado estas en una nueva solucion?', 1, 10),
                    self::textQuestion('Que necesidad no esta bien resuelta hoy?', 'Cuentanos tu experiencia'),
                ],
            ],
            'support_request' => [
                'title' => 'Contacto y soporte',
                'description' => 'Recibe solicitudes de ayuda con datos suficientes para priorizar y responder mejor.',
                'tag' => 'Soporte',
                'accent' => '#a83f3a',
                'icon' => 'SP',
                'questions' => [
                    self::textQuestion('Nombre', 'Tu nombre'),
                    self::textQuestion('Correo de contacto', 'tu@correo.com'),
                    self::select('Tipo de solicitud', ['Duda general', 'Problema tecnico', 'Facturacion', 'Sugerencia']),
                    self::select('Prioridad', ['Baja', 'Media', 'Alta', 'Urgente']),
                    self::textQuestion('Describe tu solicitud', 'Incluye el mayor contexto posible'),
                    self::yesNo('Podemos contactarte para pedir mas informacion?'),
                ],
            ],
            'course_evaluation' => [
                'title' => 'Evaluacion de curso',
                'description' => 'Mide claridad, contenido, ritmo y utilidad de una clase, curso o capacitacion.',
                'tag' => 'Educacion',
                'accent' => '#256e86',
                'icon' => 'ED',
                'show_footer' => false,
                'questions' => [
                    self::stars('Califica la calidad general del curso'),
                    self::numeric('Claridad del instructor', 1, 5),
                    self::numeric('Utilidad del contenido', 1, 5),
                    self::radio('El ritmo del curso fue...', ['Muy rapido', 'Adecuado', 'Muy lento']),
                    self::check('Que recursos fueron mas utiles?', ['Videos', 'Ejercicios', 'Lecturas', 'Sesiones en vivo', 'Proyecto final']),
                    self::textQuestion('Que tema te gustaria profundizar?', 'Escribe tu respuesta'),
                    self::yesNo('Recomendarias este curso?'),
                ],
            ],
            'job_application' => [
                'title' => 'Solicitud de empleo',
                'description' => 'Captura informacion basica de candidatos para iniciar un proceso de seleccion.',
                'tag' => 'Reclutamiento',
                'accent' => '#2f6feb',
                'icon' => 'JA',
                'questions' => [
                    self::textQuestion('Nombre completo', 'Nombre y apellidos'),
                    self::textQuestion('Correo electronico', 'tu@correo.com'),
                    self::textQuestion('Telefono', 'Numero de contacto'),
                    self::select('Area de interes', ['Ventas', 'Operacion', 'Producto', 'Marketing', 'Soporte']),
                    self::radio('Disponibilidad', ['Inmediata', '2 semanas', '1 mes', 'Mas de 1 mes']),
                    self::textQuestion('Experiencia relevante', 'Resume tu experiencia en pocas lineas'),
                    self::textQuestion('Enlace a CV o portafolio', 'https://'),
                ],
            ],
            'appointment_booking' => [
                'title' => 'Reserva de cita',
                'description' => 'Permite solicitar citas con fecha, horario preferido y motivo de la visita.',
                'tag' => 'Servicios',
                'accent' => '#6b4a9e',
                'icon' => 'BK',
                'questions' => [
                    self::textQuestion('Nombre completo', 'Tu nombre'),
                    self::textQuestion('Correo o telefono', 'Dato de contacto'),
                    self::date('Fecha preferida'),
                    self::select('Horario preferido', ['Manana', 'Mediodia', 'Tarde', 'Noche']),
                    self::select('Tipo de cita', ['Consulta inicial', 'Seguimiento', 'Soporte', 'Otro']),
                    self::textQuestion('Motivo de la cita', 'Describe brevemente lo que necesitas'),
                    self::yesNo('Aceptas recibir recordatorios?'),
                ],
            ],
            'post_purchase' => [
                'title' => 'Encuesta post-compra',
                'description' => 'Evalua la experiencia despues de una compra: entrega, producto y servicio.',
                'tag' => 'E-commerce',
                'accent' => '#2e7a4f',
                'icon' => 'PC',
                'questions' => [
                    self::stars('Como calificas tu experiencia de compra?'),
                    self::yesNo('Recibiste tu pedido en el tiempo esperado?'),
                    self::radio('El producto llego en buen estado?', ['Si, perfecto', 'Con detalles menores', 'Con problemas importantes']),
                    self::numeric('Del 1 al 10, que tan facil fue comprar?', 1, 10),
                    self::check('Que mejorarias del proceso?', ['Informacion del producto', 'Pago', 'Envio', 'Seguimiento', 'Atencion']),
                    self::textQuestion('Comentarios adicionales', 'Cuentanos cualquier detalle relevante'),
                ],
            ],
        ];
    }

    public static function find(string $templateId): ?array
    {
        return self::catalog()[$templateId] ?? null;
    }

    /**
     * Catalogo aplanado para el panel de plantillas del builder.
     *
     * @return array<int, array{id: string, name: string, description: string, tag: string, blocks: array}>
     */
    public static function forBuilder(): array
    {
        $list = [];

        foreach (self::catalog() as $id => $template) {
            $list[] = [
                'id' => $id,
                'name' => $template['title'],
                'description' => $template['description'],
                'tag' => $template['tag'] ?? '',
                'blocks' => self::blocks($template),
            ];
        }

        return $list;
    }

    /**
     * Convierte una plantilla en la lista de bloques de builder_state.
     */
    /**
     * Convierte una plantilla en la lista de bloques de builder_state.
     *
     * La composicion importa tanto como las preguntas: encabezado, bajada,
     * instrucciones, preguntas separadas por secciones y cierre. El pie va
     * DESPUES del contenido, no en una y fija: antes se encimaba en cuanto la
     * plantilla tenia muchas preguntas.
     */
    /** A4 vertical a 96 dpi. */
    private const ALTO_HOJA = 1123;

    /** Ultimo pixel utilizable: debajo va el pie. */
    /** Ultimo pixel utilizable. El pie solo existe en la ultima hoja, asi
     *  que reservar 96px en todas dejaba un hueco grande en cada una. */
    private const ALTO_UTIL = self::ALTO_HOJA - 56;

    /** La primera pagina arranca debajo de la franja del titulo. */
    private const Y_INICIAL_PRIMERA = 138;

    /** Las siguientes no llevan franja, solo margen. */
    private const Y_INICIAL_SIGUIENTES = 70;

    /** Alto del encabezado numerado con el enunciado en una sola linea. */
    private const ALTO_ENCABEZADO = 76;

    /** Lo que crece por cada linea de mas del enunciado. */
    private const ALTO_LINEA_ENUNCIADO = 29;

    /** Ancho que consume el encabezado antes del texto: relleno + el numero. */
    private const ANCHO_NUMERO = 90;

    /** Ancho medio de un caracter del enunciado, a 15px y peso 800. */
    private const ANCHO_CARACTER = 8.0;

    /** Separacion entre una pregunta y la siguiente. */
    private const AIRE_ENTRE_PREGUNTAS = 18;

    /** Hueco entre las dos columnas. */
    private const AIRE_COLUMNAS = 22;

    /** Lo que ocupan el separador y el "Gracias" del final. */
    private const ALTO_CIERRE = 64 + 80;

    /**
     * Preguntas que no necesitan el ancho entero.
     *
     * Un si/no o unas estrellas ocupaban 654px de ancho para dibujar dos
     * botones, y a lo alto costaban lo mismo que una de cinco opciones. En
     * pareja caben dos por franja y la hoja deja de tener una pregunta por
     * pagina.
     */
    private const PREGUNTAS_ESTRECHAS = [
        'q_yesno', 'q_stars', 'q_numeric', 'q_date', 'q_scale', 'q_email', 'q_phone', 'q_text',
    ];

    public static function blocks(array $template): array
    {
        $accent = $template['accent'] ?? '#2f6feb';
        $ancho = 654;
        $margen = 70;

        $blocks = [];
        $z = 1;
        $pagina = 0;

        $push = function (string $kind, int $x, int $y, int $w, ?int $h, array $props) use (&$blocks, &$z, &$pagina) {
            $props['page'] = $pagina;
            $blocks[] = self::block($kind, $x, $y, $w, $h, $props, $z);
            $z++;
        };

        /**
         * Reserva alto en la hoja actual, o abre una nueva.
         *
         * Antes todo iba en una sola columna y defaultPage estiraba la hoja a
         * la altura que hiciera falta: una encuesta de diez preguntas salia
         * como un rollo de tres metros. Ahora la hoja es A4 y lo que no entra
         * pasa a la pagina siguiente.
         *
         * Devuelve la y donde colocar el bloque.
         */
        $y = self::Y_INICIAL_PRIMERA;

        $reservar = function (int $alto) use (&$pagina, &$y) {
            if ($y + $alto > self::ALTO_UTIL) {
                $pagina++;
                $y = self::Y_INICIAL_SIGUIENTES;
            }

            $actual = $y;
            $y += $alto;

            return $actual;
        };

        // Franja superior con el titulo
        $push('header_band', 0, 0, 794, 104, [
            'html' => $template['title'],
            'fontSize' => 21,
            'color' => '#ffffff',
            'bg' => $accent,
            'font' => 'poppins',
            'align' => 'left',
            'borderColor' => $accent,
            'borderWidth' => 0,
            'rotation' => 0,
            'padding' => 28,
        ]);

        // Etiqueta de categoria, alineada a la derecha de la franja
        if (! empty($template['tag'])) {
            $push('badge', 574, 36, 150, null, [
                'html' => strtoupper($template['tag']),
                'fontSize' => 10,
                'color' => $accent,
                'bg' => '#ffffff',
                'align' => 'center',
                'font' => 'poppins',
                'badgeVariant' => 'pill',
                'borderColor' => '#ffffff',
                'letterSpacing' => 1,
            ]);
        }

        // Bajada
        $push('text', $margen, $reservar(80 + 16), $ancho, null, [
            'html' => $template['description'],
            'fontSize' => 14,
            'color' => '#5b636d',
            'font' => 'system',
            'align' => 'left',
            'lineHeight' => 1.6,
        ]);

        // Instrucciones
        $push('callout', $margen, $reservar(120 + 16), $ancho, null, [
            'html' => 'Tus respuestas son confidenciales y toma unos pocos minutos completarla.',
            'fontSize' => 13,
            'color' => '#464d56',
            'bg' => '#f7f8f9',
            'font' => 'system',
            'align' => 'left',
            'calloutIcon' => 'i',
            'calloutTitle' => 'Antes de empezar',
            'borderColor' => $accent,
            'radius' => 8,
            'padding' => 14,
        ]);

        $push('divider', $margen, $reservar(46 + 12), $ancho, null, [
            'dividerVariant' => 'simple',
            'dividerColor' => '#e3e6e9',
            'dividerThickness' => 1,
        ]);

        // Preguntas, numeradas. Las estrechas se emparejan de dos en dos.
        $anchoColumna = (int) (($ancho - self::AIRE_COLUMNAS) / 2);
        $preguntas = array_values($template['questions']);
        $i = 0;

        $colocar = function (array $pregunta, int $numero, int $x, int $y, int $w) use ($push, $accent) {
            $altoTitulo = self::altoEncabezado($pregunta['label'] ?? '', $w);

            $push('number_heading', $x, $y, $w, null, [
                'html' => $pregunta['label'],
                'fontSize' => 15,
                'color' => '#14171a',
                'font' => 'system',
                'align' => 'left',
                'sectionNumber' => str_pad((string) $numero, 2, '0', STR_PAD_LEFT),
                'numberColor' => $accent,
            ]);

            $props = self::questionProps($pregunta);
            // El enunciado ya va en el encabezado numerado
            $props['html'] = '';

            $push($pregunta['kind'], $x, $y + $altoTitulo, $w, null, $props);
        };

        while ($i < count($preguntas)) {
            $actual = $preguntas[$i];
            $siguiente = $preguntas[$i + 1] ?? null;

            $pareja = $siguiente !== null
                && in_array($actual['kind'], self::PREGUNTAS_ESTRECHAS, true)
                && in_array($siguiente['kind'], self::PREGUNTAS_ESTRECHAS, true);

            if ($pareja) {
                // La franja mide lo que la mas alta de las dos
                $alto = max(
                    self::questionSpacing($actual['kind'], count($actual['options'] ?? [])),
                    self::questionSpacing($siguiente['kind'], count($siguiente['options'] ?? []))
                );

                // El cierre se pide junto a la ultima pregunta: si se pidiera
                // aparte y no cupiera, abriria una hoja para una linea de
                // agradecimiento y quedaria una pagina al 19%.
                $conCierre = ($i + 2 >= count($preguntas)) ? self::ALTO_CIERRE : 0;

                // Nombre propio: $y es el cursor de la hoja, y asignarle el
                // inicio de esta franja lo dejaba clavado ahi. La pregunta
                // siguiente se dibujaba encima de esta.
                $encabezado = max(
                    self::altoEncabezado($actual['label'] ?? '', $anchoColumna),
                    self::altoEncabezado($siguiente['label'] ?? '', $anchoColumna)
                );

                $yFila = $reservar($encabezado + $alto + $conCierre);

                $colocar($actual, $i + 1, $margen, $yFila, $anchoColumna);
                $colocar($siguiente, $i + 2, $margen + $anchoColumna + self::AIRE_COLUMNAS, $yFila, $anchoColumna);

                $i += 2;

                continue;
            }

            // El enunciado y su respuesta se reservan juntos: separarlos
            // dejaria la pregunta al pie de una hoja y las opciones en la
            // siguiente, que es justo lo que no se quiere ver.
            $alto = self::altoEncabezado($actual['label'] ?? '', $ancho)
                + self::questionSpacing($actual['kind'], count($actual['options'] ?? []));

            $conCierre = ($i + 1 >= count($preguntas)) ? self::ALTO_CIERRE : 0;

            // reservar() devuelve el inicio de todo el bloque reservado; la
            // pregunta va ahi y el cierre queda debajo, en la misma hoja.
            $colocar($actual, $i + 1, $margen, $reservar($alto + $conCierre), $ancho);
            $i++;
        }

        // El sitio del cierre ya se pidio junto a la ultima pregunta; se
        // devuelve el puntero para que las dos llamadas de abajo lo ocupen en
        // vez de pedir mas y salirse de la hoja.
        $y -= self::ALTO_CIERRE;

        // Cierre
        $push('divider', $margen, $reservar(46 + 18), $ancho, null, [
            'dividerVariant' => 'simple',
            'dividerColor' => '#e3e6e9',
            'dividerThickness' => 1,
        ]);

        $push('text', $margen, $reservar(80), $ancho, null, [
            'html' => 'Gracias por tu tiempo.',
            'fontSize' => 15,
            'color' => '#14171a',
            'font' => 'system',
            'align' => 'center',
            'bold' => true,
        ]);

        if ($template['show_footer'] ?? true) {
            // El pie no abre pagina por su cuenta: si el cierre acaba de saltar
            // de hoja, la ultima quedaria con una franja de color y nada mas.
            $pagina = max(array_map(fn ($b) => $b['props']['page'] ?? 0, $blocks));

            // Al pie de la ultima hoja, no flotando detras del contenido
            $push('footer_band', 0, self::ALTO_HOJA - 64, 794, 64, [
                'html' => null,
                'fontSize' => 13,
                'color' => '#ffffff',
                'bg' => $accent,
                'font' => 'system',
                'align' => 'center',
                'borderColor' => $accent,
                'borderWidth' => 0,
                'rotation' => 0,
            ]);
        }

        return $blocks;
    }

    public static function defaultTheme(string $primary = '#0f766e'): array
    {
        return [
            'primary' => $primary,
            'background' => '#F8FAFC',
            'text' => '#0F172A',
            'radius' => 12,
        ];
    }

    public static function defaultSettings(): array
    {
        return [
            'anonymous' => true,
            'one_per_page' => true,
        ];
    }

    /**
     * Estado de hoja de una plantilla.
     *
     * Si se le pasan los bloques, calcula el alto necesario en vez de declarar
     * una A4: las plantillas miden entre 1.1 y 1.6 A4, y decir "A4" cuando el
     * contenido no entra es mentir sobre el documento.
     */
    public static function defaultPage(string $background = '#ffffff', ?array $blocks = null): array
    {
        $page = [
            'preset' => 'a4',
            'ori' => 'portrait',
            'unit' => 'mm',
            'w' => 210,
            'h' => 297,
            'margins' => ['top' => 18, 'right' => 18, 'bottom' => 18, 'left' => 18],
            'bg' => [
                'type' => 'solid',
                'c1' => $background,
                'c2' => $background,
                'dir' => '135deg',
                'mosaic' => 'none',
            ],
        ];

        // La hoja ya no se estira. Antes crecia hasta donde llegara el ultimo
        // bloque, asi que una encuesta larga salia como un rollo continuo en
        // vez de paginas; ahora blocks() reparte en A4 y esto se queda fijo.
        return $page;
    }

    /**
     * Alto que ocupa de verdad un bloque en el lienzo.
     *
     * Los valores salen de medir el render, no de estimar: la tabla anterior
     * se quedaba corta entre 32 y 62px en cada tipo porque ninguna cuenta
     * incluia los 16px de relleno que .block pone arriba y abajo. Con eso, el
     * encabezado numerado se dibujaba encima de su propia pregunta.
     */
    public static function estimatedHeight(array $block): int
    {
        if (! empty($block['h'])) {
            return (int) $block['h'];
        }

        $opciones = max(count($block['props']['options'] ?? []), 2);

        return match ($block['kind'] ?? '') {
            'divider' => 46,
            'badge' => 64,
            'number_heading' => 76,
            'text' => 80,
            'callout' => 120,
            'q_radio', 'q_check' => 52 + ($opciones * 49),
            'q_select' => 106,
            'q_ranking' => 52 + ($opciones * 50),
            'q_matrix' => 72 + ($opciones * 36),
            'q_textarea' => 140,
            'q_yesno' => 106,
            'q_nps' => 112,
            'q_stars' => 92,
            'q_scale' => 120,
            'q_file' => 118,
            default => 100,
        };
    }

    private static function block(string $kind, int $x, int $y, int $w, ?int $h, array $props, int $z): array
    {
        return [
            'id' => 'blk_'.Str::random(8),
            'kind' => $kind,
            'variant' => null,
            'x' => $x,
            'y' => $y,
            'w' => $w,
            'h' => $h,
            'locked' => false,
            'z' => $z,
            'props' => array_merge([
                'html' => null,
                'fontSize' => 14,
                'color' => '#0f172a',
                'bg' => '',
                'alpha' => 100,
                'font' => 'system',
                'align' => 'left',
                'optColor' => '#475569',
                'required' => false,
            ], $props),
        ];
    }

    private static function questionProps(array $question): array
    {
        return [
            'html' => $question['label'],
            'fontSize' => 14,
            'color' => '#0f172a',
            'bg' => '',
            'alpha' => 100,
            'optColor' => '#475569',
            'placeholder' => $question['placeholder'] ?? 'Escribe tu respuesta',
            'options' => $question['options'] ?? [],
            'min' => $question['min'] ?? 1,
            'max' => $question['max'] ?? 5,
            'stars' => $question['stars'] ?? 5,
            'required' => false,
            'font' => 'system',
            'align' => 'left',
        ];
    }

    /**
     * Alto estimado de cada tipo, para que los bloques no se encimen.
     * Enunciado (24) + aire (12) + control + separacion (30).
     */
    /**
     * Alto del encabezado numerado para un enunciado y un ancho dados.
     *
     * Se media 76px y punto, pero eso valia solo para el ancho completo. En
     * media columna el enunciado envuelve y el encabezado pasa a 90: la
     * pregunta, colocada 76px por debajo, quedaba encima de su propio titulo.
     */
    private static function altoEncabezado(string $enunciado, int $ancho): int
    {
        $porLinea = max(12, (int) floor(($ancho - self::ANCHO_NUMERO) / self::ANCHO_CARACTER));
        $lineas = max(1, (int) ceil(mb_strlen($enunciado) / $porLinea));

        return self::ALTO_ENCABEZADO + ($lineas - 1) * self::ALTO_LINEA_ENUNCIADO;
    }

    /** Alto del control mas el aire que lo separa de la pregunta siguiente. */
    private static function questionSpacing(string $kind, int $optionCount): int
    {
        $alto = self::estimatedHeight([
            'kind' => $kind,
            'props' => ['options' => array_fill(0, max($optionCount, 2), '')],
        ]);

        return $alto + self::AIRE_ENTRE_PREGUNTAS;
    }

    private static function textQuestion(string $label, string $placeholder): array
    {
        return compact('label', 'placeholder') + ['kind' => 'q_text'];
    }

    private static function radio(string $label, array $options): array
    {
        return compact('label', 'options') + ['kind' => 'q_radio'];
    }

    private static function check(string $label, array $options): array
    {
        return compact('label', 'options') + ['kind' => 'q_check'];
    }

    private static function select(string $label, array $options): array
    {
        return compact('label', 'options') + ['kind' => 'q_select'];
    }

    private static function yesNo(string $label): array
    {
        return compact('label') + ['kind' => 'q_yesno'];
    }

    private static function stars(string $label, int $stars = 5): array
    {
        return compact('label', 'stars') + ['kind' => 'q_stars'];
    }

    private static function numeric(string $label, int $min, int $max): array
    {
        return compact('label', 'min', 'max') + ['kind' => 'q_numeric'];
    }

    private static function date(string $label): array
    {
        return compact('label') + ['kind' => 'q_date'];
    }
}
