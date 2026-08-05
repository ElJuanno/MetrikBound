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
            // El examen va primero porque es la unica plantilla que ademas de
            // preguntas trae la decision de calificar: se abre, se publica y ya
            // corrige, sin pasar por ningun ajuste.
            'examen_conocimientos' => [
                'title' => 'Examen de conocimientos',
                'description' => 'Un examen corto que se califica solo: cada pregunta llega con sus puntos y su respuesta correcta.',
                'tag' => 'Examen',
                'accent' => '#ac371c',
                'icon' => 'EX',
                // Lo lee SurveyController al crear: ajustes de examen y una
                // sola entrega por persona.
                'examen' => true,
                'questions' => [
                    self::conClave(
                        self::radio('¿Cuál es la capital de Australia?', ['Sídney', 'Camberra', 'Melbourne', 'Brisbane']),
                        2,
                        'Camberra',
                        'Camberra se levantó como capital justamente para no elegir entre Sídney y Melbourne.'
                    ),
                    self::conClave(
                        self::check('¿Cuáles de estos elementos son gases nobles?', ['Helio', 'Neón', 'Oxígeno', 'Argón']),
                        3,
                        ['Helio', 'Neón', 'Argón'],
                        'El oxígeno reacciona con casi todo, así que no entra en el grupo.'
                    ),
                    self::conClave(
                        self::yesNo('¿El agua hierve a 100 grados al nivel del mar?'),
                        2,
                        'Sí',
                        'Cuanto más alto estás, menos presión hay y antes hierve.'
                    ),
                    self::conClave(
                        self::numeric('¿Cuántas caras tiene un dado común?', 1, 6),
                        2,
                        '6',
                        'Un dado es un cubo, y un cubo tiene seis caras.'
                    ),
                    self::conClave(
                        self::select('¿En qué año pisó la Luna el primer ser humano?', ['1957', '1961', '1969', '1972']),
                        2,
                        '1969',
                        'El Apolo 11 alunizó el 20 de julio de 1969.'
                    ),
                    // Con puntos y sin clave a proposito: el texto libre se
                    // corrige a mano y asi la plantilla muestra tambien esa
                    // mitad del flujo.
                    self::conClave(
                        self::textQuestion('Explica con tus palabras por qué el hielo flota en el agua.', 'Escribe tu respuesta en dos o tres líneas'),
                        3
                    ),
                ],
            ],
            'customer_satisfaction' => [
                'title' => 'Satisfacción del cliente',
                'description' => 'Mide experiencia, recomendación y oportunidades de mejora después de una compra o servicio.',
                'tag' => 'Clientes',
                'accent' => '#1f6f5c',
                'icon' => 'CS',
                'questions' => [
                    self::radio('¿Cómo calificarías la calidad del producto o servicio?', ['Excelente', 'Muy buena', 'Buena', 'Regular', 'Mala']),
                    self::yesNo('¿El producto o servicio cumplió con tus expectativas?'),
                    self::stars('¿Cómo calificarías la atención recibida?'),
                    self::numeric('Del 1 al 10, ¿qué tan probable es que nos recomiendes?', 1, 10),
                    self::radio('¿Qué aspecto fue más importante para tu experiencia?', ['Calidad', 'Precio', 'Tiempo de respuesta', 'Atención', 'Facilidad de uso']),
                    self::textQuestion('¿Qué deberíamos mejorar?', 'Escribe tu sugerencia principal'),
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
                    self::textQuestion('Correo electrónico', 'tu@correo.com'),
                    self::textQuestion('Teléfono', '(55) 1234 5678'),
                    self::select('Tipo de entrada', ['General', 'VIP', 'Invitado', 'Prensa']),
                    self::radio('¿Cómo asistirás?', ['Presencial', 'En línea']),
                    self::check('¿Qué temas te interesan?', ['Networking', 'Talleres', 'Conferencias', 'Demostraciones']),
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
                    self::numeric('Del 1 al 10, ¿qué tan útil te resulta el producto?', 1, 10),
                    self::radio('¿Qué tan fácil fue usarlo?', ['Muy fácil', 'Fácil', 'Neutral', 'Difícil', 'Muy difícil']),
                    self::check('¿Qué funciones usas con más frecuencia?', ['Panel principal', 'Reportes', 'Plantillas', 'Colaboración', 'Exportaciones']),
                    self::textQuestion('¿Qué problema intentabas resolver?', 'Describe el contexto de uso'),
                    self::textQuestion('¿Qué función agregarías o cambiarías?', 'Comparte tu idea'),
                    self::yesNo('¿Recomendarías este producto a otra persona?'),
                ],
            ],
            'employee_evaluation' => [
                'title' => 'Evaluación de empleados',
                'description' => 'Evalúa desempeño, comunicación, colaboración y oportunidades de desarrollo.',
                'tag' => 'Equipo',
                'accent' => '#4453a8',
                'icon' => 'HR',
                'questions' => [
                    self::textQuestion('Nombre de la persona evaluada', 'Nombre completo'),
                    self::select('Área o departamento', ['Ventas', 'Operación', 'Producto', 'Administración', 'Soporte']),
                    self::numeric('Cumplimiento de objetivos', 1, 5),
                    self::numeric('Comunicación y seguimiento', 1, 5),
                    self::numeric('Trabajo en equipo', 1, 5),
                    self::textQuestion('Fortalezas principales', 'Describe comportamientos concretos'),
                    self::textQuestion('Oportunidades de mejora', 'Describe acciones recomendadas'),
                ],
            ],
            'market_research' => [
                'title' => 'Encuesta de mercado',
                'description' => 'Explora preferencias, hábitos de compra y sensibilidad de precio de una audiencia.',
                'tag' => 'Marketing',
                'accent' => '#9a6a24',
                'icon' => 'MR',
                'show_footer' => false,
                'questions' => [
                    self::select('Rango de edad', ['18-24', '25-34', '35-44', '45-54', '55+']),
                    self::radio('¿Con qué frecuencia compras este tipo de producto?', ['Semanal', 'Mensual', 'Cada 3 meses', 'Rara vez', 'Nunca']),
                    self::check('¿Qué factores influyen en tu decisión?', ['Precio', 'Calidad', 'Marca', 'Recomendaciones', 'Disponibilidad']),
                    self::radio('¿Dónde sueles comprar?', ['Tienda física', 'Sitio web', 'Marketplace', 'Redes sociales']),
                    self::numeric('Del 1 al 10, ¿qué tan interesado estás en una nueva solución?', 1, 10),
                    self::textQuestion('¿Qué necesidad no está bien resuelta hoy?', 'Cuéntanos tu experiencia'),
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
                    self::select('Tipo de solicitud', ['Duda general', 'Problema técnico', 'Facturación', 'Sugerencia']),
                    self::select('Prioridad', ['Baja', 'Media', 'Alta', 'Urgente']),
                    self::textQuestion('Describe tu solicitud', 'Incluye el mayor contexto posible'),
                    self::yesNo('¿Podemos contactarte para pedir más información?'),
                ],
            ],
            'course_evaluation' => [
                'title' => 'Evaluación de curso',
                'description' => 'Mide claridad, contenido, ritmo y utilidad de una clase, curso o capacitación.',
                'tag' => 'Educación',
                'accent' => '#256e86',
                'icon' => 'ED',
                'show_footer' => false,
                'questions' => [
                    self::stars('Califica la calidad general del curso'),
                    self::numeric('Claridad del instructor', 1, 5),
                    self::numeric('Utilidad del contenido', 1, 5),
                    self::radio('El ritmo del curso fue...', ['Muy rápido', 'Adecuado', 'Muy lento']),
                    self::check('¿Qué recursos fueron más útiles?', ['Videos', 'Ejercicios', 'Lecturas', 'Sesiones en vivo', 'Proyecto final']),
                    self::textQuestion('¿Qué tema te gustaría profundizar?', 'Escribe tu respuesta'),
                    self::yesNo('¿Recomendarías este curso?'),
                ],
            ],
            'job_application' => [
                'title' => 'Solicitud de empleo',
                'description' => 'Captura información básica de candidatos para iniciar un proceso de selección.',
                'tag' => 'Reclutamiento',
                'accent' => '#2f6feb',
                'icon' => 'JA',
                'questions' => [
                    self::textQuestion('Nombre completo', 'Nombre y apellidos'),
                    self::textQuestion('Correo electrónico', 'tu@correo.com'),
                    self::textQuestion('Teléfono', 'Número de contacto'),
                    self::select('Área de interés', ['Ventas', 'Operación', 'Producto', 'Marketing', 'Soporte']),
                    self::radio('Disponibilidad', ['Inmediata', '2 semanas', '1 mes', 'Más de 1 mes']),
                    self::textQuestion('Experiencia relevante', 'Resume tu experiencia en pocas líneas'),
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
                    self::textQuestion('Correo o teléfono', 'Dato de contacto'),
                    self::date('Fecha preferida'),
                    self::select('Horario preferido', ['Mañana', 'Mediodia', 'Tarde', 'Noche']),
                    self::select('Tipo de cita', ['Consulta inicial', 'Seguimiento', 'Soporte', 'Otro']),
                    self::textQuestion('Motivo de la cita', 'Describe brevemente lo que necesitas'),
                    self::yesNo('¿Aceptas recibir recordatorios?'),
                ],
            ],
            'post_purchase' => [
                'title' => 'Encuesta post-compra',
                'description' => 'Evalúa la experiencia después de una compra: entrega, producto y servicio.',
                'tag' => 'E-commerce',
                'accent' => '#2e7a4f',
                'icon' => 'PC',
                'questions' => [
                    self::stars('¿Cómo calificas tu experiencia de compra?'),
                    self::yesNo('¿Recibiste tu pedido en el tiempo esperado?'),
                    self::radio('¿El producto llegó en buen estado?', ['Sí, perfecto', 'Con detalles menores', 'Con problemas importantes']),
                    self::numeric('Del 1 al 10, ¿qué tan fácil fue comprar?', 1, 10),
                    self::check('¿Qué mejorarías del proceso?', ['Información del producto', 'Pago', 'Envío', 'Seguimiento', 'Atención']),
                    self::textQuestion('Comentarios adicionales', 'Cuéntanos cualquier detalle relevante'),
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

        // El limite no es el borde de la hoja sino el que reparte parejo: se
        // calcula mas abajo, cuando ya se sabe cuantas filas hay.
        $limite = self::ALTO_UTIL;

        $reservar = function (int $alto) use (&$pagina, &$y, &$limite) {
            if ($y + $alto > $limite) {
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

        // Primero se decide que va con que y cuanto mide cada franja; el
        // reparto entre hojas viene despues, cuando ya se sabe cuanto hay.
        $filas = [];

        while ($i < count($preguntas)) {
            $actual = $preguntas[$i];
            $siguiente = $preguntas[$i + 1] ?? null;

            $pareja = $siguiente !== null
                && in_array($actual['kind'], self::PREGUNTAS_ESTRECHAS, true)
                && in_array($siguiente['kind'], self::PREGUNTAS_ESTRECHAS, true);

            if ($pareja) {
                // La franja mide lo que la mas alta de las dos
                $encabezado = max(
                    self::altoEncabezado($actual['label'] ?? '', $anchoColumna),
                    self::altoEncabezado($siguiente['label'] ?? '', $anchoColumna)
                );

                $control = max(
                    self::questionSpacing($actual['kind'], count($actual['options'] ?? [])),
                    self::questionSpacing($siguiente['kind'], count($siguiente['options'] ?? []))
                );

                $filas[] = [
                    'alto' => $encabezado + $control,
                    'columnas' => true,
                    'preguntas' => [$actual, $siguiente],
                    'desde' => $i,
                ];

                $i += 2;

                continue;
            }

            // El enunciado y su respuesta van juntos: separarlos dejaria la
            // pregunta al pie de una hoja y las opciones en la siguiente.
            $filas[] = [
                'alto' => self::altoEncabezado($actual['label'] ?? '', $ancho)
                    + self::questionSpacing($actual['kind'], count($actual['options'] ?? [])),
                'columnas' => false,
                'preguntas' => [$actual],
                'desde' => $i,
            ];

            $i++;
        }

        // El limite que reparte parejo. Antes se llenaba de arriba abajo y la
        // ultima hoja se quedaba con las sobras: 89% en la primera y 39% en la
        // segunda. Se fija cuantas hojas hacen falta y luego se busca la altura
        // mas baja con la que todo sigue entrando en esas hojas, que es lo
        // mismo que igualar lo que lleva cada una.
        $limite = self::limiteEquilibrado($filas, $y);

        // Colocacion, ya con el limite decidido
        foreach ($filas as $indice => $fila) {
            // El cierre viaja con la ultima fila para que no abra una hoja
            // suya con una sola linea de agradecimiento.
            $conCierre = $indice === count($filas) - 1 ? self::ALTO_CIERRE : 0;

            $yFila = $reservar($fila['alto'] + $conCierre);

            if ($fila['columnas']) {
                $colocar($fila['preguntas'][0], $fila['desde'] + 1, $margen, $yFila, $anchoColumna);
                $colocar(
                    $fila['preguntas'][1],
                    $fila['desde'] + 2,
                    $margen + $anchoColumna + self::AIRE_COLUMNAS,
                    $yFila,
                    $anchoColumna
                );

                continue;
            }

            $colocar($fila['preguntas'][0], $fila['desde'] + 1, $margen, $yFila, $ancho);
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
     * Ajustes de una encuesta que nace como examen.
     *
     * Aqui esta el unico sitio donde se escribe esa decision, para que crear
     * desde cero y crear desde plantilla no puedan producir dos examenes
     * distintos. La nota de corte sale de QuizGrader: escribir 60 a mano seria
     * el tercer numero suelto que ya hubo una vez.
     *
     * showAnswers queda apagado porque quien entrega una vez se lleva la clave
     * y se la puede pasar al siguiente; mostrar la nota, en cambio, es lo que
     * casi siempre se quiere.
     */
    public static function ajustesDeExamen(): array
    {
        return array_merge(self::defaultSettings(), [
            'quiz' => [
                'enabled' => true,
                'passMark' => QuizGrader::APROBADO_POR_DEFECTO,
                'showScore' => true,
                'showAnswers' => false,
            ],
        ]);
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
        $props = [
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

        // Lo que califica solo viaja si la plantilla lo trae. Poner points en
        // cada bloque, aunque valiera cero, convertiria la palabra "examen" en
        // ruido dentro de las nueve plantillas que no lo son.
        foreach (['points', 'correct', 'feedback'] as $clave) {
            if (array_key_exists($clave, $question)) {
                $props[$clave] = $question[$clave];
            }
        }

        return $props;
    }

    /**
     * Vuelve calificable una pregunta del catalogo.
     *
     * El texto libre puede llevar puntos sin clave: lo corrige una persona, y
     * QuizGrader ya lo cuenta en el maximo para que calificar a mano no acabe
     * dando una nota mayor que el total.
     *
     * @param  string|array|null  $correct
     */
    private static function conClave(array $pregunta, int $points, $correct = null, ?string $feedback = null): array
    {
        $pregunta['points'] = $points;

        if ($correct !== null) {
            $pregunta['correct'] = $correct;
        }

        if ($feedback !== null) {
            $pregunta['feedback'] = $feedback;
        }

        return $pregunta;
    }

    /**
     * Alto estimado de cada tipo, para que los bloques no se encimen.
     * Enunciado (24) + aire (12) + control + separacion (30).
     */
    /**
     * Cuantas hojas hacen falta si no se pasa de $limite.
     *
     * @param  array<int, array{alto: int}>  $filas
     */
    private static function hojasNecesarias(array $filas, int $desdeY, int $limite): int
    {
        $pagina = 0;
        $y = $desdeY;

        foreach ($filas as $indice => $fila) {
            // El cierre va pegado a la ultima fila, en su misma hoja
            $alto = $fila['alto'] + ($indice === count($filas) - 1 ? self::ALTO_CIERRE : 0);

            if ($y + $alto > $limite) {
                $pagina++;
                $y = self::Y_INICIAL_SIGUIENTES;
            }

            $y += $alto;
        }

        return $pagina + 1;
    }

    /**
     * Altura por hoja que reparte el contenido parejo.
     *
     * Llenando de arriba abajo, la primera hoja acababa al 89% y la ultima al
     * 39%: se ve como si la encuesta se hubiera quedado a medias. Aqui se fija
     * cuantas hojas hacen falta como maximo y luego se busca, por biseccion,
     * la altura mas baja con la que todo sigue entrando en esas mismas hojas.
     * Bajar el techo sin poder anadir hojas obliga a que todas lleven una
     * cantidad parecida.
     *
     * @param  array<int, array{alto: int}>  $filas
     */
    private static function limiteEquilibrado(array $filas, int $desdeY): int
    {
        if ($filas === []) {
            return self::ALTO_UTIL;
        }

        $hojas = self::hojasNecesarias($filas, $desdeY, self::ALTO_UTIL);

        // Una sola hoja ya esta equilibrada por definicion
        if ($hojas === 1) {
            return self::ALTO_UTIL;
        }

        // El suelo: ninguna fila puede quedar partida
        $minimo = self::Y_INICIAL_SIGUIENTES + max(array_column($filas, 'alto')) + self::ALTO_CIERRE;

        $bajo = min($minimo, self::ALTO_UTIL);
        $alto = self::ALTO_UTIL;

        while ($bajo < $alto) {
            $medio = intdiv($bajo + $alto, 2);

            if (self::hojasNecesarias($filas, $desdeY, $medio) <= $hojas) {
                $alto = $medio;
            } else {
                $bajo = $medio + 1;
            }
        }

        return $alto;
    }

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
