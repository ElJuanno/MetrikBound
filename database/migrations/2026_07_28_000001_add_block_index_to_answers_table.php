<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Las respuestas se guardan contra bloques de builder_state, no contra
     * questions.id (question_id siempre es null). Hasta ahora la relacion
     * respuesta -> pregunta se deducia por posicion ordinal, lo que se
     * desalinea cuando el encuestado omite una pregunta opcional.
     * Guardamos el indice del bloque para que la relacion sea explicita.
     */
    public function up(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->unsignedInteger('block_index')->nullable()->after('question_id');
            $table->index(['response_id', 'block_index'], 'idx_answers_response_block');
        });
    }

    public function down(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->dropIndex('idx_answers_response_block');
            $table->dropColumn('block_index');
        });
    }
};
