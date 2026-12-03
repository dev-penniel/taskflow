<?php

namespace App\Enums;

enum BusinessRole: string
{
    case BusinessAdmin = 'business_admin';
    case ProjectManager = 'project_manager';
    case Member = 'member';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::BusinessAdmin => __('Business Administrator'),
            self::ProjectManager => __('Project Manager'),
            self::Member => __('Member'),
            self::Viewer => __('Viewer'),
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::BusinessAdmin => __('Admin'),
            self::ProjectManager => __('Manager'),
            self::Member => __('Member'),
            self::Viewer => __('Viewer'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::BusinessAdmin => 'purple',
            self::ProjectManager => 'blue',
            self::Member => 'green',
            self::Viewer => 'zinc',
        };
    }

    /**
     * The role's authority level. Higher values grant more access.
     */
    public function level(): int
    {
        return match ($this) {
            self::Viewer => 1,
            self::Member => 2,
            self::ProjectManager => 3,
            self::BusinessAdmin => 4,
        };
    }

    public function canManageBusiness(): bool
    {
        return $this === self::BusinessAdmin;
    }

    public function canCreateProjects(): bool
    {
        return $this->level() >= self::ProjectManager->level();
    }

    public function canContribute(): bool
    {
        return $this->level() >= self::Member->level();
    }

    /**
     * Map the business role to its project/board equivalent.
     */
    public function toMemberRole(): MemberRole
    {
        return match ($this) {
            self::BusinessAdmin, self::ProjectManager => MemberRole::Manager,
            self::Member => MemberRole::Member,
            self::Viewer => MemberRole::Viewer,
        };
    }
}
