<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Acceso de solo lectura a los resultados de una encuesta.
 *
 * El rol 'editor' existe en el enum de la tabla pero NO se usa: hoy un
 * colaborador solo puede ver respuestas. Nada en el codigo concede edicion,
 * y el default de la columna es 'viewer' para que un descuido no la conceda.
 */
class SurveyCollaborator extends Model
{
    public $timestamps = false;

    protected $table = 'survey_collaborators';

    protected $fillable = ['survey_id', 'user_id', 'role', 'created_at'];

    public function survey()
    {
        return $this->belongsTo(Survey::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
