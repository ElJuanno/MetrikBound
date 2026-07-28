<?php

namespace App\Http\Controllers;

use App\Models\Response;
use App\Models\Survey;

class DashboardController extends Controller
{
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

        $responsesCount = Response::whereIn(
            'survey_id',
            Survey::where('user_id', $userId)->select('id')
        )->count();

        $recentSurveys = Survey::withCount('responses')
            ->where('user_id', $userId)
            ->latest()
            ->take(5)
            ->get();

        return view('dashboard', compact(
            'surveysCount',
            'publishedCount',
            'draftCount',
            'responsesCount',
            'recentSurveys'
        ));
    }
}
