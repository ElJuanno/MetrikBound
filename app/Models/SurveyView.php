<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Una apertura del enlace publico.
 *
 * La tabla existia desde la primera migracion y no la usaba nadie. Sin ella,
 * la pagina de resultados sabe cuanta gente respondio pero no cuanta abrio y
 * se fue, que es lo que distingue "nadie vio el enlace" de "el formulario
 * espanta".
 *
 * Se guarda el hash de la IP y no la IP, igual que en responses: alcanza para
 * no contar diez veces a la misma persona y no guarda de quien es.
 */
class SurveyView extends Model
{
    protected $table = 'survey_views';

    public $timestamps = false;

    protected $fillable = [
        'survey_id',
        'ip_hash',
        'viewed_at',
    ];

    protected $casts = [
        'viewed_at' => 'datetime',
    ];

    public function survey()
    {
        return $this->belongsTo(Survey::class, 'survey_id');
    }
}
