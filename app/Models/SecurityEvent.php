<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['created_at' => 'datetime'];

    /** Backward-compatible alias used by existing admin views/exports. */
    public function getEventAttribute($value)
    {
        return $value ?? $this->event_type;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
