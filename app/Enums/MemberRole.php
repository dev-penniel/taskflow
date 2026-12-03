<?php

namespace App\Enums;

enum MemberRole: string
{
    case Manager = 'manager';
    case Member = 'member';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Manager => __('Manager'),
            self::Member => __('Member'),
            self::Viewer => __('Viewer'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Manager => 'blue',
            self::Member => 'green',
            self::Viewer => 'zinc',
        };
    }

    public function level(): int
    {
        return match ($this) {
            self::Viewer => 1,
            self::Member => 2,
            self::Manager => 3,
        };
    }

    public function canManage(): bool
    {
        return $this === self::Manager;
    }

    public function canContribute(): bool
    {
        return $this->level() >= self::Member->level();
    }
}
