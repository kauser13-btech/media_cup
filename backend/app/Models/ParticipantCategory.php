<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParticipantCategory extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'display_order'];

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class, 'category_id');
    }
}
