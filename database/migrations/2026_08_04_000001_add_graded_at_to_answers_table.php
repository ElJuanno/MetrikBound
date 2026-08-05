<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuando una persona miro esta respuesta.
 *
 * Sin esta columna, "pendiente de corregir" y "corregida y vale 0" son la
 * misma fila: awarded_points = 0 en las dos. El dueno no tenia forma de saber
 * que le faltaba por mirar, y quien respondio veia un 4/10 que en realidad era
 * provisional.
 *
 * null significa que solo paso la correccion automatica. Se escribe al guardar
 * desde la pantalla de correccion, con el valor que sea: guardar un 0 tambien
 * es haberla mirado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->timestamp('graded_at')->nullable()->after('awarded_points');

            // La pantalla de correccion pregunta siempre por lo que falta:
            // "de esta encuesta, cuales siguen sin mirar".
            $table->index('graded_at', 'answers_graded_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->dropIndex('answers_graded_at_index');
            $table->dropColumn('graded_at');
        });
    }
};
