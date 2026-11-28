<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsDeliveryLog extends Model
{
    protected $fillable = [
        'verification_id', 'phone', 'provider', 'purpose', 'status',
        'provider_message_id', 'error_message', 'attempts', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
