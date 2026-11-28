<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['competition_id', 'type', 'severity', 'phone', 'ip_address', 'context'];

    protected function casts(): array
    {
        return ['context' => 'json', 'created_at' => 'datetime'];
    }
}
