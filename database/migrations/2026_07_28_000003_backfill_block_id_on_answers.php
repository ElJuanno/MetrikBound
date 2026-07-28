<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Rellena answers.block_id a partir de block_index.
     *
     * Sin esto, las respuestas anteriores a la columna quedan atadas a la
     * posicion para siempre: la primera vez que alguien reordene una pregunta,
     * su historico se re-apunta. El indice todavia es de fiar AHORA, asi que
     * este es el momento de convertirlo en id estable.
     *
     * Solo toca filas con block_index y sin block_id; es idempotente.
     */
    public function up(): void
    {
        $rellenadas = 0;
        $sinBloque = 0;

        DB::table('surveys')
            ->select('id', 'builder_state')
            ->whereNotNull('builder_state')
            ->orderBy('id')
            ->chunk(100, function ($surveys) use (&$rellenadas, &$sinBloque) {
                foreach ($surveys as $survey) {
                    $state = json_decode($survey->builder_state ?? '{}', true);
                    $blocks = $state['blocks'] ?? [];

                    if ($blocks === []) {
                        continue;
                    }

                    // indice -> id, solo para bloques que tengan id
                    $idPorIndice = [];
                    foreach ($blocks as $i => $block) {
                        if (! empty($block['id'])) {
                            $idPorIndice[$i] = $block['id'];
                        }
                    }

                    if ($idPorIndice === []) {
                        continue;
                    }

                    $responseIds = DB::table('responses')
                        ->where('survey_id', $survey->id)
                        ->pluck('id');

                    if ($responseIds->isEmpty()) {
                        continue;
                    }

                    foreach ($idPorIndice as $indice => $blockId) {
                        $rellenadas += DB::table('answers')
                            ->whereIn('response_id', $responseIds)
                            ->where('block_index', $indice)
                            ->whereNull('block_id')
                            ->update(['block_id' => $blockId]);
                    }

                    $sinBloque += DB::table('answers')
                        ->whereIn('response_id', $responseIds)
                        ->whereNull('block_id')
                        ->count();
                }
            });

        // Las que quedan sin block_id son de antes de block_index: no hay
        // forma fiable de recuperarlas, siguen con el respaldo ordinal.
        echo "  block_id rellenado en {$rellenadas} respuestas ({$sinBloque} sin indice, quedan con respaldo ordinal)\n";
    }

    public function down(): void
    {
        // No se revierte: no se puede distinguir lo rellenado de lo original.
    }
};
