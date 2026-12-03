<?php

namespace App\Support;

use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;

final class Audience
{
    /**
     * The audience groups supported by learning content.
     *
     * @var array<int, string>
     */
    public const TYPES = ['roles', 'business_roles', 'project_roles', 'permissions'];

    /**
     * Normalize an audience payload.
     *
     * @param  array<string, mixed>|null  $audiences
     * @return array<string, array<int, string>>
     */
    public static function normalize(?array $audiences): array
    {
        $normalized = [];

        foreach (self::TYPES as $type) {
            $values = $audiences[$type] ?? [];
            $values = is_array($values) ? $values : [$values];

            $normalized[$type] = array_values(array_unique(array_filter(
                array_map(fn ($value) => (string) $value, $values),
                fn (string $value) => $value !== '',
            )));
        }

        return $normalized;
    }

    /**
     * Determine whether a user matches an audience payload.
     *
     * @param  array<string, mixed>|null  $audiences
     */
    public static function matches(?array $audiences, User $user): bool
    {
        $audience = self::normalize($audiences);

        if (collect($audience)->flatten()->isEmpty()) {
            return true;
        }

        if (in_array($user->role->value, $audience['roles'], true)) {
            return true;
        }

        if (array_intersect(self::businessRoles($user), $audience['business_roles']) !== []) {
            return true;
        }

        if (array_intersect(self::projectRoles($user), $audience['project_roles']) !== []) {
            return true;
        }

        return array_intersect($user->effectivePermissions(), $audience['permissions']) !== [];
    }

    /**
     * Get the user's business roles, preferring the active business.
     *
     * @return array<int, string>
     */
    public static function businessRoles(User $user): array
    {
        $currentBusiness = app(BusinessContext::class)->current();

        if ($currentBusiness !== null) {
            $role = $currentBusiness->roleFor($user);

            return $role !== null ? [$role->value] : [];
        }

        return $user->businesses()
            ->wherePivot('is_active', true)
            ->pluck('business_user.role')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Get every project and board role the user holds.
     *
     * @return array<int, string>
     */
    public static function projectRoles(User $user): array
    {
        $roles = [];

        if ($user->ownedProjects()->exists()) {
            $roles[] = MemberRole::Manager->value;
        }

        if ($user->boards()->where('created_by', $user->id)->exists()) {
            $roles[] = MemberRole::Manager->value;
        }

        $roles = array_merge(
            $roles,
            $user->projects()->get()->pluck('pivot.role')->filter()->all(),
            $user->boards()->get()->pluck('pivot.role')->filter()->all(),
        );

        $businessRole = self::businessRoles($user)[0] ?? null;

        if ($businessRole !== null) {
            $roles[] = BusinessRole::tryFrom($businessRole)?->toMemberRole()->value;
        }

        return array_values(array_unique(array_filter($roles)));
    }

    /**
     * Build a short human-readable audience summary.
     *
     * @param  array<string, mixed>|null  $audiences
     */
    public static function summary(?array $audiences): string
    {
        $audience = self::normalize($audiences);
        $labels = [];

        foreach ($audience['roles'] as $value) {
            $labels[] = UserRole::tryFrom($value)?->label() ?? $value;
        }

        foreach ($audience['business_roles'] as $value) {
            $labels[] = BusinessRole::tryFrom($value)?->label() ?? $value;
        }

        foreach ($audience['project_roles'] as $value) {
            $labels[] = MemberRole::tryFrom($value)?->label() ?? $value;
        }

        foreach ($audience['permissions'] as $value) {
            $labels[] = Permission::tryFrom($value)?->label() ?? $value;
        }

        $labels = array_values(array_unique(array_filter($labels)));

        if ($labels === []) {
            return __('Everyone');
        }

        $visible = array_slice($labels, 0, 3);
        $remaining = count($labels) - count($visible);

        return implode(', ', $visible).($remaining > 0 ? ' +'.$remaining : '');
    }

    /**
     * Get the audience options used by the admin forms.
     *
     * @return array<int, array{key: string, label: string, options: array<int, array{value: string, label: string}>}>
     */
    public static function optionGroups(): array
    {
        return [
            [
                'key' => 'roles',
                'label' => __('Global roles'),
                'options' => collect(UserRole::cases())
                    ->map(fn (UserRole $role) => ['value' => $role->value, 'label' => $role->label()])
                    ->all(),
            ],
            [
                'key' => 'business_roles',
                'label' => __('Business roles'),
                'options' => collect(BusinessRole::cases())
                    ->map(fn (BusinessRole $role) => ['value' => $role->value, 'label' => $role->label()])
                    ->all(),
            ],
            [
                'key' => 'project_roles',
                'label' => __('Project and board roles'),
                'options' => collect(MemberRole::cases())
                    ->map(fn (MemberRole $role) => ['value' => $role->value, 'label' => $role->label()])
                    ->all(),
            ],
            [
                'key' => 'permissions',
                'label' => __('Permissions'),
                'options' => collect(Permission::cases())
                    ->map(fn (Permission $permission) => ['value' => $permission->value, 'label' => $permission->label()])
                    ->all(),
            ],
        ];
    }
}
