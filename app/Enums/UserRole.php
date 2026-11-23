<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Administrator'),
            self::User => __('User'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Admin => 'purple',
            self::User => 'zinc',
        };
    }
}
