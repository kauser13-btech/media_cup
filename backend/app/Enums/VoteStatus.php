<?php

namespace App\Enums;

enum VoteStatus: string
{
    case Valid = 'valid';
    case Invalidated = 'invalidated';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
