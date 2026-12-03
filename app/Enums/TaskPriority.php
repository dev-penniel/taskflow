<?php

namespace App\Enums;

enum TaskPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Low => __('Low'),
            self::Medium => __('Medium'),
            self::High => __('High'),
            self::Critical => __('Critical'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Low => 'green',
            self::Medium => 'blue',
            self::High => 'orange',
            self::Critical => 'red',
        };
    }

    public function level(): int
    {
        return match ($this) {
            self::Low => 1,
            self::Medium => 2,
            self::High => 3,
            self::Critical => 4,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Low => 'arrow-down',
            self::Medium => 'minus',
            self::High => 'arrow-up',
            self::Critical => 'fire',
        };
    }

    /**
     * Get the Tailwind classes for a priority-coloured task card.
     */
    public function cardClasses(): string
    {
        return match ($this) {
            self::Low => 'border-zinc-200/80 bg-emerald-50/40 hover:border-emerald-200 dark:border-white/10 dark:bg-emerald-500/[0.04] dark:hover:border-emerald-500/30',
            self::Medium => 'border-zinc-200/80 bg-blue-50/40 hover:border-blue-200 dark:border-white/10 dark:bg-blue-500/[0.04] dark:hover:border-blue-500/30',
            self::High => 'border-zinc-200/80 bg-orange-50/40 hover:border-orange-200 dark:border-white/10 dark:bg-orange-500/[0.04] dark:hover:border-orange-500/30',
            self::Critical => 'border-zinc-200/80 bg-red-50/40 hover:border-red-200 dark:border-white/10 dark:bg-red-500/[0.04] dark:hover:border-red-500/30',
        };
    }

    /**
     * Get the accent bar class for a priority-coloured task card.
     */
    public function accentClass(): string
    {
        return match ($this) {
            self::Low => 'bg-emerald-400',
            self::Medium => 'bg-blue-400',
            self::High => 'bg-orange-400',
            self::Critical => 'bg-red-400',
        };
    }
}
