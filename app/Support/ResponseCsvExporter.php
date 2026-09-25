<?php

namespace App\Support;

use App\Models\Response;
use App\Models\Survey;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exporta las respuestas de una encuesta a CSV.
 *
 * Se transmite por streaming y se recorre por lotes: una exportacion no puede
 * ser la operacion que tumbe el proceso, que es justo lo que pasaba antes en
 * la pantalla de resultados.
 *
 * Las preguntas de matriz y de ranking se abren en una columna por fila u
 * opcion en vez de volcar un JSON: en una planilla, una celda con
 * {"0":"Bueno"} no sirve para nada.
 */
class ResponseCsvExporter
{
    private const LOTE = 500;

    /**
     * El filtro es el mismo objeto que usa la pantalla de resultados. Si el CSV
     * no lo aplicara, quien filtra "marzo" y pulsa "Descargar CSV filtrado" se
     * llevaria todas las filas — el boton prometeria una cosa y el archivo
     * diria otra, que es justo el desacuerdo entre superficies que el filtro
     * unico existe para evitar.
     */
    public static function stream(Survey $survey, ?FiltroRespuestas $filtro = null): StreamedResponse
    {
        $blocks = self::blocks($survey);
        $columnas = self::columnas($blocks);

        // En un examen las notas tienen que salir del producto: sin estas
        // columnas, pasar las calificaciones a una planilla obligaba a
        // copiarlas a mano de la pantalla de resultados.
        $esExamen = QuizGrader::corrige($survey->settings_json, $blocks);
        $ajustes = $survey->settings_json;

        $nombre = self::nombreArchivo($survey);

        return response()->streamDownload(function () use ($survey, $columnas, $esExamen, $ajustes, $filtro) {
            $salida = fopen('php://output', 'w');

            // BOM: sin esto Excel abre los acentos como mojibake
            fwrite($salida, "\xEF\xBB\xBF");

            fputcsv($salida, array_merge(
                ['Respuesta', 'Fecha', 'Nombre', 'Correo'],
                $esExamen ? ['Nota', 'Máximo', '%', 'Aprobado'] : [],
                array_column($columnas, 'titulo')
            ), ';');

            $consulta = Response::where('responses.survey_id', $survey->id);

            if ($filtro) {
                $filtro->aplicar($consulta);
                $filtro->aplicarCorte($consulta, $ajustes);
            }

            $consulta->select('responses.*')
                ->with('user')
                ->orderBy('id')
                ->chunkById(self::LOTE, function ($respuestas) use ($salida, $columnas, $esExamen, $ajustes) {
                    $valores = self::valoresPorRespuesta($respuestas->pluck('id')->all());

                    foreach ($respuestas as $respuesta) {
                        $fila = [
                            $respuesta->id,
                            $respuesta->completed_at?->format('Y-m-d H:i') ?? '',
                            $respuesta->user?->name ?? ($respuesta->meta_json['user_name'] ?? ''),
                            $respuesta->user?->email ?? ($respuesta->meta_json['user_email'] ?? ''),
                        ];

                        if ($esExamen) {
                            $fila = array_merge($fila, self::nota($respuesta, $ajustes));
                        }

                        $deEsta = $valores[$respuesta->id] ?? [];

                        foreach ($columnas as $columna) {
                            $fila[] = ($columna['valor'])($deEsta[$columna['block_id']] ?? null);
                        }

                        fputcsv($salida, $fila, ';');
                    }
                });

            fclose($salida);
        }, $nombre, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private static function blocks(Survey $survey): array
    {
        $state = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        return $state['blocks'] ?? [];
    }

    /**
     * Una columna por pregunta, salvo matriz y ranking que se abren.
     *
     * @return array<int, array{titulo: string, block_id: string, valor: callable}>
     */
    private static function columnas(array $blocks): array
    {
        $columnas = [];

        // Las plantillas ponen el enunciado en el encabezado numerado y dejan
        // la pregunta sin texto propio, asi que se recuerda el ultimo para
        // poder titular la columna. Sin esto, el CSV de cualquier encuesta
        // hecha con plantilla salia con seis columnas llamadas "Pregunta" y no
        // habia forma de saber cual era cual — el archivo se abre en una hoja
        // de calculo justo para leer las columnas.
        $ultimoEncabezado = '';

        foreach ($blocks as $index => $block) {
            $kind = $block['kind'] ?? '';

            if ($kind === 'number_heading') {
                $ultimoEncabezado = trim(strip_tags((string) ($block['props']['html'] ?? '')));
            }

            if (! str_starts_with($kind, 'q_')) {
                continue;
            }

            $props = $block['props'] ?? [];
            $blockId = $block['id'] ?? ('idx_'.$index);

            // Cadena vacia cuenta como "sin texto": "??" solo atrapa null y las
            // plantillas mandan '' a proposito.
            $etiqueta = trim(strip_tags((string) ($props['html'] ?? $props['label'] ?? '')));

            if ($etiqueta === '') {
                $etiqueta = $ultimoEncabezado;
            }

            $etiqueta = $etiqueta !== '' ? $etiqueta : 'Pregunta '.($index + 1);

            if ($kind === 'q_matrix') {
                foreach (($props['rows'] ?? []) as $i => $fila) {
                    $columnas[] = [
                        'titulo' => $etiqueta.' — '.$fila,
                        'block_id' => $blockId,
                        'valor' => fn ($v) => self::deLista($v, $i),
                    ];
                }

                continue;
            }

            if ($kind === 'q_ranking') {
                foreach (($props['options'] ?? []) as $i => $opcion) {
                    $columnas[] = [
                        'titulo' => $etiqueta.' — '.$opcion,
                        'block_id' => $blockId,
                        'valor' => fn ($v) => self::deLista($v, $i),
                    ];
                }

                continue;
            }

            $columnas[] = [
                'titulo' => $etiqueta,
                'block_id' => $blockId,
                'valor' => fn ($v) => self::plano($v),
            ];
        }

        return $columnas;
    }

    /**
     * Nota, maximo, porcentaje y si aprobo.
     *
     * Quien aprueba lo decide QuizGrader::aprueba() y nadie mas: si el CSV
     * comparase contra su propio numero, la planilla diria una cosa y la
     * pantalla otra sobre la misma entrega.
     *
     * @return array<int, string|int>
     */
    private static function nota(Response $respuesta, ?array $ajustes): array
    {
        // Entrega anterior a que la encuesta puntuara: no tiene nota, y un 0
        // diria que esa persona fallo todo.
        if ($respuesta->score === null || $respuesta->max_score === null) {
            return ['', '', '', ''];
        }

        $nota = (float) $respuesta->score;
        $maximo = (float) $respuesta->max_score;
        $porcentaje = QuizGrader::percentage($nota, $maximo);

        return [
            self::numero($nota),
            self::numero($maximo),
            $porcentaje,
            QuizGrader::aprueba($porcentaje, $ajustes) ? 'Sí' : 'No',
        ];
    }

    /** Coma decimal: el separador de columnas ya es ';', como en la region. */
    private static function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, ',', ''), '0'), ',');
    }

    private static function deLista(?string $valor, int $i): string
    {
        if ($valor === null) {
            return '';
        }

        $decodificado = json_decode($valor, true);

        return is_array($decodificado) ? (string) ($decodificado[$i] ?? '') : '';
    }

    private static function plano(?string $valor): string
    {
        if ($valor === null) {
            return '';
        }

        $decodificado = json_decode($valor, true);

        if (! is_array($decodificado)) {
            return $valor;
        }

        // Adjunto: en una planilla interesa el nombre, no la ruta interna
        if (isset($decodificado['name'], $decodificado['path'])) {
            return $decodificado['name'];
        }

        // Casillas: legible en una celda, no como JSON
        return implode(' | ', $decodificado);
    }

    /**
     * @param  array<int, int>  $responseIds
     * @return array<int, array<string, string>> respuesta => (block_id => valor)
     */
    private static function valoresPorRespuesta(array $responseIds): array
    {
        if ($responseIds === []) {
            return [];
        }

        $filas = DB::table('answers')
            ->whereIn('response_id', $responseIds)
            ->whereNotNull('block_id')
            ->select('response_id', 'block_id', 'value')
            ->get();

        $mapa = [];

        foreach ($filas as $fila) {
            $mapa[$fila->response_id][$fila->block_id] = $fila->value;
        }

        return $mapa;
    }

    private static function nombreArchivo(Survey $survey): string
    {
        $base = preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $survey->title) ?: 'encuesta');

        return trim(strtolower($base), '-').'-respuestas-'.now()->format('Y-m-d').'.csv';
    }
}
