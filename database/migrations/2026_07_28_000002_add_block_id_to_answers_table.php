<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * block_index arreglo el desalineo por preguntas salteadas, pero sigue
     * siendo posicional: mover o borrar una pregunta en una encuesta ya
     * respondida re-apunta el historico.
     *
     * Los bloques de builder_state ya traen un id estable, generado una vez y
     * persistido. Guardandolo, la relacion respuesta -> pregunta deja de
     * depender del orden.
     */
    public function up(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->string('block_id', 64)->nullable()->after('question_id');
            $table->index(['response_id', 'block_id'], 'idx_answers_response_block_id');
        });
    }

    public function down(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->dropIndex('idx_answers_response_block_id');
            $table->dropColumn('block_id');
        });
    }
};
