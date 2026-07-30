<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Survey extends Model
{
    use HasFactory;

    protected $table = 'surveys';

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'status',
        'response_mode',
        'allow_multiple_responses',
        'is_public',
        'visibility',
        'share_token',
        'starts_at',
        'ends_at',
        'theme_json',
        'builder_state',
        'settings_json',
        'last_saved_at',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'allow_multiple_responses' => 'boolean',
        'theme_json' => 'array',
        'builder_state' => 'array',
        'settings_json' => 'array',
        'last_saved_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($survey) {
            if (empty($survey->share_token)) {
                $survey->share_token = Str::uuid()->toString();
            }
        });
    }

    public function regenerateShareToken()
    {
        $this->share_token = Str::uuid()->toString();
        $this->save();

        return $this->share_token;
    }

    public function getPublicUrl()
    {
        return route('surveys.public.show', $this->share_token);
    }

    public function blocks()
    {
        return $this->hasMany(SurveyBlock::class, 'survey_id')->orderBy('position');
    }

    public function questions()
    {
        return $this->hasMany(Question::class, 'survey_id')->orderBy('position');
    }

    public function sections()
    {
        return $this->hasMany(Section::class, 'survey_id')->orderBy('position');
    }

    public function responses()
    {
        return $this->hasMany(Response::class, 'survey_id');
    }

    /** Todavia no abrio la ventana de respuestas. */
    public function isScheduled(): bool
    {
        return $this->starts_at !== null && now()->lt($this->starts_at);
    }

    /** Ya paso la fecha de cierre. */
    public function hasClosed(): bool
    {
        return $this->ends_at !== null && now()->gt($this->ends_at);
    }

    /**
     * Acepta respuestas ahora mismo.
     *
     * El estado publicado no alcanza: una encuesta programada o vencida sigue
     * publicada pero no deberia recibir nada.
     */
    public function isAcceptingResponses(): bool
    {
        return $this->status === 'published' && ! $this->isScheduled() && ! $this->hasClosed();
    }

    /**
     * El mensaje que se muestra al entregar.
     *
     * Ya viene limpio de SurveyCierreController; aqui solo se elige entre lo
     * que escribio el autor y el texto por defecto.
     */
    public function mensajeGracias(): string
    {
        $texto = trim((string) ($this->settings_json['gracias'] ?? ''));

        return $texto !== '' ? $texto : \App\Http\Controllers\SurveyCierreController::POR_DEFECTO;
    }

    public function collaborators()
    {
        return $this->hasMany(SurveyCollaborator::class, 'survey_id');
    }

    /** Usuarios con acceso de lectura a los resultados. */
    public function viewers()
    {
        return $this->belongsToMany(User::class, 'survey_collaborators')
            ->withPivot('role');
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && (int) $this->user_id === (int) $user->id;
    }

    /**
     * Quien puede LEER los resultados: el dueno y sus colaboradores.
     * Editar sigue siendo solo del dueno.
     */
    public function isReadableBy(?User $user): bool
    {
        if ($this->isOwnedBy($user)) {
            return true;
        }

        return $user !== null && $this->collaborators()->where('user_id', $user->id)->exists();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
