<?php

namespace App\Http\Controllers;

use App\Models\Response;
use App\Models\Survey;
use App\Support\ActividadEncuestas;

class DashboardController extends Controller
{
    /**
     * Dias de la grafica del panel.
     *
     * Eran catorce en un sparkline sin ejes ni numeros: con una encuesta que
     * recibe un par de respuestas por semana, dos semanas son casi todo
     * ceros y la linea no decia nada. Treinta dias caben en la misma
     * tarjeta y se comparan contra los treinta anteriores.
     */
    public const DIAS = 30;

    /** Filas de "actividad por encuesta". Mas que eso ya es el listado. */
    public const RECIENTES = 6;

    public function index()
    {
        $base = Survey::where('user_id', auth()->id());

        $conteos = ActividadEncuestas::conteosPorEstado($base);

        // Sesenta dias de una vez: los treinta que se dibujan y los treinta
        // anteriores, que solo sirven para la comparacion.
        $sesenta = ActividadEncuestas::seriePorDia($base, self::DIAS * 2);
        $serie = array_slice($sesenta, self::DIAS);
        $periodo = array_sum(array_column($serie, 'total'));
        $previo = array_sum(array_column(array_slice($sesenta, 0, self::DIAS), 'total'));

        return view('dashboard', [
            'conteos' => $conteos,
            'surveysCount' => $conteos['todas'],
            'responsesCount' => Response::whereIn('survey_id', (clone $base)->select('id'))->count(),
            'serie' => $serie,
            'periodo' => $periodo,
            'variacion' => self::variacion($periodo, $previo),
            'aperturas' => ActividadEncuestas::aperturasEn($base, self::DIAS),
            'recientes' => ActividadEncuestas::recientes($base, self::RECIENTES),
            'dias' => self::DIAS,
        ]);
    }

    /**
     * Cambio porcentual del periodo contra el anterior.
     *
     * Devuelve null cuando el anterior fue cero: un salto de 0 a 3 no es
     * "+300%", es simplemente que antes no habia nada con que comparar.
     */
    public static function variacion(int $actual, int $previo): ?int
    {
        if ($previo === 0) {
            return null;
        }

        return (int) round((($actual - $previo) / $previo) * 100);
    }
}
