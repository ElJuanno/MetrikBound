<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Puntaje de un envio cuando la encuesta es un examen.
     *
     * Se guarda el resultado y no solo las respuestas: la clave de correccion
     * vive en builder_state y puede cambiar despues, y entonces recalcular
     * daria una nota distinta a la que vio la persona al entregar.
     */
    public function up(): void
    {
        Schema::table('responses', function (Blueprint $table) {
            $table->decimal('score', 8, 2)->nullable()->after('completed_at');
            $table->decimal('max_score', 8, 2)->nullable()->after('score');
        });
    }

    public function down(): void
    {
        Schema::table('responses', function (Blueprint $table) {
            $table->dropColumn(['score', 'max_score']);
        });
    }
};
