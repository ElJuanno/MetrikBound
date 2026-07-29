<?php

namespace App\Http\Controllers;

use App\Models\Response;
use App\Models\Survey;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    /** Dias que abarca la miniatura de tendencia. */
    private const DIAS_SERIE = 14;

    public function index()
    {
        $userId = auth()->id();

        // Una sola pasada en lugar de tres COUNT independientes
        $counts = Survey::where('user_id', $userId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published")
            ->selectRaw("SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft")
            ->first();

        $surveysCount = (int) ($counts->total ?? 0);
        $publishedCount = (int) ($counts->published ?? 0);
        $draftCount = (int) ($counts->draft ?? 0);

        $misEncuestas = Survey::where('user_id', $userId)->select('id');

        $responsesCount = Response::whereIn('survey_id', $misEncuestas)->count();

        $recentSurveys = Survey::withCount('responses')
            ->where('user_id', $userId)
            ->latest()
            ->take(5)
            ->get();

        $serie = $this->respuestasPorDia($userId);

        return view('dashboard', compact(
            'surveysCount',
            'publishedCount',
            'draftCount',
            'responsesCount',
            'recentSurveys',
            'serie'
        ) + [
            'variacion' => $this->variacionSemanal($serie),
        ]);
    }

    /**
     * Respuestas por dia de las ultimas dos semanas, sin huecos.
     *
     * Agrupar en SQL devuelve solo los dias con respuestas; la serie necesita
     * los ceros o la tendencia miente.
     *
     * @return array<int, int>
     */
    private function respuestasPorDia(int $userId): array
    {
        $desde = Carbon::today()->subDays(self::DIAS_SERIE - 1);

        $porFecha = Response::whereIn('survey_id', Survey::where('user_id', $userId)->select('id'))
            ->where('completed_at', '>=', $desde)
            ->selectRaw('DATE(completed_at) as dia, COUNT(*) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $serie = [];

        for ($i = 0; $i < self::DIAS_SERIE; $i++) {
            $fecha = $desde->copy()->addDays($i)->toDateString();
            $serie[] = (int) ($porFecha[$fecha] ?? 0);
        }

        return $serie;
    }

    /**
     * Cambio porcentual de la ultima semana contra la anterior.
     *
     * Devuelve null cuando la semana previa fue cero: un salto de 0 a 3 no es
     * "+300%", es simplemente que antes no habia nada con que comparar.
     */
    private function variacionSemanal(array $serie): ?int
    {
        $previa = array_sum(array_slice($serie, 0, 7));
        $actual = array_sum(array_slice($serie, 7));

        if ($previa === 0) {
            return null;
        }

        return (int) round((($actual - $previa) / $previa) * 100);
    }
}
