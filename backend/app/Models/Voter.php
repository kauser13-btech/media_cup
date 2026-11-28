<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Voter extends Model
{
    protected $fillable = ['phone', 'name', 'email', 'phone_verified_at', 'registration_ip'];

    protected function casts(): array
    {
        return ['phone_verified_at' => 'datetime'];
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function latestVote(): HasOne
    {
        return $this->hasOne(Vote::class)->latestOfMany('voted_at');
    }
}
