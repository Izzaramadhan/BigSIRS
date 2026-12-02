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

    public static function fromBool(bool $active): self
    {
        return $active ? self::Active : self::Inactive;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
