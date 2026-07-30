<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Puntos concedidos a cada respuesta.
 *
 * Al enviar se guardan los que dio la correccion automatica, y corregir a
 * mano no es mas que editar ese numero. Asi la nota de la persona es siempre
 * la suma de esta columna: no hay que volver a comparar contra una clave que
 * pudo cambiar despues, que es el mismo motivo por el que la nota se guarda
 * en responses en vez de recalcularse.
 *
 * null significa que la pregunta no puntua.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->decimal('awarded_points', 8, 2)->nullable()->after('value');
        });
    }

    public function down(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->dropColumn('awarded_points');
        });
    }
};
