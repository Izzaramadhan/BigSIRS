<?php

namespace App\Enums;

enum ActiveFlag: string
{
    case Active = '1';
    case Inactive = '0';

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
