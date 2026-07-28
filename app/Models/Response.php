<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Response extends Model
{
    use HasFactory;

    protected $table = 'responses';

    protected $fillable = [
        'survey_id',
        'user_id',
        'anonymous_token',
        'ip_hash',
        'user_agent',
        'completed_at',
        'meta_json',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
        'meta_json' => 'array',
    ];

    public function survey()
    {
        return $this->belongsTo(Survey::class, 'survey_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function answers()
    {
        return $this->hasMany(Answer::class, 'response_id');
    }
}
