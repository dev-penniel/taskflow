<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Planning = 'planning';
    case Active = 'active';
    case Completed = 'completed';
    case OnHold = 'on_hold';

    public function label(): string
    {
        return match ($this) {
            self::Planning => __('Planning'),
            self::Active => __('Active'),
            self::Completed => __('Completed'),
            self::OnHold => __('On Hold'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Planning => 'zinc',
            self::Active => 'blue',
            self::Completed => 'green',
            self::OnHold => 'amber',
        };
    }

    public function isCompleted(): bool
    {
        return $this === self::Completed;
    }
}
