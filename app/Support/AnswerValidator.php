<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Validacion de respuestas del lado del servidor.
 *
 * Hasta ahora 'required' era solo un atributo HTML y no se comprobaba nada
 * mas: se podia enviar un correo invalido, un numero fuera de la escala, una
 * opcion que no existe en la pregunta, o directamente nada teniendo tres
 * preguntas obligatorias. Todo eso quedaba guardado y despues ensuciaba los
 * conteos de resultados.
 *
 * Las reglas salen del propio builder_state, que es la fuente de verdad de la
 * encuesta: no hay un esquema paralelo que mantener.
 */
class AnswerValidator
{
    /** Limite de texto libre, para que un campo abierto no sea un vertedero. */
    private const MAX_TEXTO = 5000;

    /**
     * @param  array  $blocks  bloques de builder_state
     * @param  array  $answers  input crudo, indexado por posicion de bloque
     * @return array<string, string> clave de input => mensaje
     */
    public static function validate(array $blocks, array $answers, array $archivos = []): array
    {
        $errores = [];

        // Una pregunta escondida por una condicion no puede exigirse: si no,
        // su 'required' bloquearia el envio para siempre.
        $respuestasPorId = ConditionEvaluator::respuestasPorBlockId($blocks, $answers);

        foreach ($blocks as $index => $block) {
            $kind = $block['kind'] ?? '';

            if (! str_starts_with($kind, 'q_')) {
                continue;
            }

            if (! ConditionEvaluator::evaluate($block['props']['condition'] ?? null, $respuestasPorId)) {
                continue;
            }

            $props = $block['props'] ?? [];
            $valor = $answers[$index] ?? null;
            $clave = 'answers.'.$index;

            if ($kind === 'q_file') {
                if ($mensaje = self::validarArchivo($props, $archivos[$index] ?? null)) {
                    $errores[$clave] = $mensaje;
                }

                continue;
            }

            if (self::vacio($valor)) {
                if (! empty($props['required'])) {
                    $errores[$clave] = 'Esta pregunta es obligatoria.';
                }

                continue;
            }

            if ($mensaje = self::validarValor($kind, $props, $valor)) {
                $errores[$clave] = $mensaje;
            }
        }

        return $errores;
    }

    /**
     * Lista blanca de extensiones y tope de tamano. Enumerar lo prohibido
     * siempre deja algo afuera.
     */
    private static function validarArchivo(array $props, $archivo): ?string
    {
        if ($archivo === null) {
            return ! empty($props['required']) ? 'Adjuntá un archivo.' : null;
        }

        if (! $archivo->isValid()) {
            return 'No se pudo subir el archivo. Prueba de nuevo.';
        }

        $extension = strtolower($archivo->getClientOriginalExtension());

        if (! in_array($extension, AnswerFiles::extensions(), true)) {
            return 'Tipo de archivo no permitido.';
        }

        if ($archivo->getSize() > AnswerFiles::maxKb() * 1024) {
            return 'El archivo supera los '.round(AnswerFiles::maxKb() / 1024).' MB.';
        }

        return null;
    }

    private static function vacio($valor): bool
    {
        if (is_array($valor)) {
            return array_filter($valor, fn ($v) => $v !== null && $v !== '') === [];
        }

        return $valor === null || trim((string) $valor) === '';
    }

    private static function validarValor(string $kind, array $props, $valor): ?string
    {
        return match ($kind) {
            'q_email' => filter_var($valor, FILTER_VALIDATE_EMAIL)
                ? null
                : 'Escribe un correo electrónico válido.',

            'q_phone' => preg_match('/^[0-9+()\s.-]{6,25}$/', (string) $valor)
                ? null
                : 'Escribe un teléfono válido.',

            'q_date' => self::esFecha($valor) ? null : 'Escribe una fecha válida.',

            'q_text', 'q_textarea' => mb_strlen((string) $valor) <= self::MAX_TEXTO
                ? null
                : 'La respuesta es demasiado larga.',

            'q_numeric', 'q_scale', 'q_stars', 'q_nps' => self::validarEscala($kind, $props, $valor),

            'q_radio', 'q_select', 'q_yesno' => self::validarOpcion($kind, $props, $valor),

            'q_check' => self::validarMultiple($props, $valor),

            'q_matrix' => self::validarMatriz($props, $valor),

            'q_ranking' => self::validarRanking($props, $valor),

            default => null,
        };
    }

    private static function esFecha($valor): bool
    {
        try {
            Carbon::parse((string) $valor);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{0: int, 1: int} */
    private static function rango(string $kind, array $props): array
    {
        return match ($kind) {
            'q_nps' => [0, 10],
            'q_stars' => [1, (int) ($props['stars'] ?? 5)],
            'q_numeric' => [(int) ($props['min'] ?? 1), (int) ($props['max'] ?? 10)],
            default => [(int) ($props['min'] ?? 1), (int) ($props['max'] ?? 5)],
        };
    }

    private static function validarEscala(string $kind, array $props, $valor): ?string
    {
        if (! is_numeric($valor) || (string) (int) $valor !== trim((string) $valor)) {
            return 'Elige un valor de la escala.';
        }

        [$min, $max] = self::rango($kind, $props);
        $n = (int) $valor;

        return ($n >= $min && $n <= $max) ? null : "Elige un valor entre {$min} y {$max}.";
    }

    /** @return array<int, string> */
    private static function opciones(string $kind, array $props): array
    {
        if ($kind === 'q_yesno') {
            return ['Sí', 'No'];
        }

        return array_values(array_filter(
            array_map(fn ($o) => is_string($o) ? $o : null, $props['options'] ?? [])
        ));
    }

    private static function validarOpcion(string $kind, array $props, $valor): ?string
    {
        if (is_array($valor)) {
            return 'Elige una sola opción.';
        }

        $opciones = self::opciones($kind, $props);

        // Sin opciones declaradas no hay contra que comparar
        if ($opciones === []) {
            return null;
        }

        return in_array((string) $valor, $opciones, true)
            ? null
            : 'Elige una de las opciones disponibles.';
    }

    private static function validarMultiple(array $props, $valor): ?string
    {
        $valores = is_array($valor) ? $valor : [$valor];
        $opciones = self::opciones('q_check', $props);

        if ($opciones === []) {
            return null;
        }

        foreach ($valores as $v) {
            if (! in_array((string) $v, $opciones, true)) {
                return 'Elige solo entre las opciones disponibles.';
            }
        }

        return null;
    }

    private static function validarMatriz(array $props, $valor): ?string
    {
        if (! is_array($valor)) {
            return 'Responde cada fila de la matriz.';
        }

        $columnas = self::opciones('q_matrix', $props);
        $filas = count($props['rows'] ?? []);

        foreach ($valor as $indiceFila => $columna) {
            if (! is_numeric($indiceFila) || (int) $indiceFila < 0 || (int) $indiceFila >= max($filas, 1)) {
                return 'Respuesta de matriz inválida.';
            }

            if ($columnas !== [] && ! in_array((string) $columna, $columnas, true)) {
                return 'Elige solo entre las opciones disponibles.';
            }
        }

        return null;
    }

    private static function validarRanking(array $props, $valor): ?string
    {
        if (! is_array($valor)) {
            return 'Ordena las opciones.';
        }

        $total = count($props['options'] ?? []);

        if ($total === 0) {
            return null;
        }

        if (count($valor) !== $total) {
            return 'Ordena todas las opciones.';
        }

        $posiciones = array_map('intval', array_values($valor));
        sort($posiciones);

        // Tiene que ser exactamente 1..n, sin repetir ni saltear
        return $posiciones === range(1, $total)
            ? null
            : 'Cada opción debe tener una posición distinta.';
    }
}
