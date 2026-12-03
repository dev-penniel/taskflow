<?php

namespace App\Models;

use App\Concerns\HasTeams;
use App\Enums\BusinessRole;
use App\Enums\MemberRole;
use App\Enums\NotificationCategory;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Support\Audience;
use App\Support\BusinessContext;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserRole $role
 * @property bool $is_active
 * @property array<int, string>|null $permissions
 * @property array<string, bool>|null $notification_preferences
 * @property array<string, bool>|null $tutorial_preferences
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $current_team_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $currentTeam
 * @property-read Collection<int, Team> $ownedTeams
 * @property-read Collection<int, Membership> $teamMemberships
 * @property-read Collection<int, Team> $teams
 * @property-read Collection<int, Business> $businesses
 * @property-read Collection<int, Project> $ownedProjects
 * @property-read Collection<int, Task> $assignedTasks
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'permissions', 'notification_preferences', 'tutorial_preferences', 'current_team_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasTeams, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'permissions' => 'array',
            'notification_preferences' => 'array',
            'tutorial_preferences' => 'array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * Determine if the user is an administrator.
     */
    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * Get the permissions explicitly granted to the user.
     *
     * @return array<int, string>
     */
    public function grantedPermissions(): array
    {
        return array_values(array_intersect(
            array_map('strval', $this->permissions ?? []),
            Permission::values(),
        ));
    }

    /**
     * Determine whether the user has been explicitly granted a permission.
     */
    public function hasPermission(Permission|string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $value = $permission instanceof Permission ? $permission->value : $permission;

        return in_array($value, $this->grantedPermissions(), true);
    }

    /**
     * Resolve every permission the user effectively holds in the current context.
     *
     * @return array<int, string>
     */
    public function effectivePermissions(): array
    {
        if ($this->isAdmin()) {
            return Permission::values();
        }

        $permissions = $this->grantedPermissions();
        $businessRole = app(BusinessContext::class)->current()?->roleFor($this);

        $permissions = array_merge($permissions, match ($businessRole) {
            BusinessRole::BusinessAdmin => [
                Permission::ManageBusinesses->value,
                Permission::ViewReports->value,
                Permission::CreateProjects->value,
                Permission::CreateBoards->value,
                Permission::CreateTasks->value,
                Permission::ManageProjects->value,
                Permission::ManageBoards->value,
                Permission::ManageTasks->value,
                Permission::Comment->value,
                Permission::UploadAttachments->value,
            ],
            BusinessRole::ProjectManager => [
                Permission::CreateProjects->value,
                Permission::CreateBoards->value,
                Permission::CreateTasks->value,
                Permission::ManageProjects->value,
                Permission::ManageBoards->value,
                Permission::ManageTasks->value,
                Permission::Comment->value,
                Permission::UploadAttachments->value,
            ],
            BusinessRole::Member => [
                Permission::CreateTasks->value,
                Permission::Comment->value,
                Permission::UploadAttachments->value,
            ],
            BusinessRole::Viewer, null => [],
        });

        $projectRoles = Audience::projectRoles($this);

        $permissions = array_merge($permissions, match (true) {
            in_array(MemberRole::Manager->value, $projectRoles, true) => [
                Permission::ManageProjects->value,
                Permission::ManageBoards->value,
                Permission::ManageTasks->value,
                Permission::CreateTasks->value,
                Permission::Comment->value,
                Permission::UploadAttachments->value,
            ],
            in_array(MemberRole::Member->value, $projectRoles, true) => [
                Permission::CreateTasks->value,
                Permission::Comment->value,
                Permission::UploadAttachments->value,
            ],
            default => [],
        });

        return array_values(array_unique($permissions));
    }

    /**
     * Get the projects the user is a member of.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Get the boards the user is a member of.
     *
     * @return BelongsToMany<Board, $this>
     */
    public function boards(): BelongsToMany
    {
        return $this->belongsToMany(Board::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Get the user's tutorial progress records.
     *
     * @return HasMany<TutorialProgress, $this>
     */
    public function tutorialProgress(): HasMany
    {
        return $this->hasMany(TutorialProgress::class);
    }

    /**
     * Get the user's tutorial preferences with defaults applied.
     *
     * @return array<string, bool>
     */
    public function tutorialPreferences(): array
    {
        return array_merge([
            'enabled' => true,
            'auto_intro' => true,
            'onboarding_prompt_dismissed' => false,
        ], $this->tutorial_preferences ?? []);
    }

    /**
     * Determine whether the user wants guided tutorials.
     */
    public function wantsTutorials(): bool
    {
        return (bool) $this->tutorialPreferences()['enabled'];
    }

    /**
     * Determine whether the user wants first-time tutorials to open automatically.
     */
    public function wantsTutorialAutoIntro(): bool
    {
        return $this->wantsTutorials() && (bool) $this->tutorialPreferences()['auto_intro'];
    }

    /**
     * Determine whether the user has dismissed the onboarding prompt.
     */
    public function hasDismissedOnboardingPrompt(): bool
    {
        return (bool) $this->tutorialPreferences()['onboarding_prompt_dismissed'];
    }

    /**
     * Dismiss the onboarding prompt for the user.
     */
    public function dismissOnboardingPrompt(): void
    {
        $this->update([
            'tutorial_preferences' => [
                ...$this->tutorialPreferences(),
                'onboarding_prompt_dismissed' => true,
            ],
        ]);
    }

    /**
     * Get the businesses the user belongs to.
     *
     * @return BelongsToMany<Business, $this>
     */
    public function businesses(): BelongsToMany
    {
        return $this->belongsToMany(Business::class)
            ->withPivot(['role', 'is_active'])
            ->withTimestamps();
    }

    /**
     * Query the businesses the user may access.
     *
     * @return Builder<Business>
     */
    public function accessibleBusinesses(): Builder
    {
        return Business::query()->accessibleBy($this);
    }

    /**
     * Determine whether the user belongs to the business.
     */
    public function belongsToBusiness(Business $business): bool
    {
        return $business->isAccessibleBy($this);
    }

    /**
     * Get the user's role in the business.
     */
    public function businessRole(Business $business): ?BusinessRole
    {
        return $business->roleFor($this);
    }

    /**
     * Get the user's notification preferences with defaults applied.
     *
     * @return array<string, bool>
     */
    public function notificationPreferences(): array
    {
        $defaults = collect(NotificationCategory::cases())
            ->mapWithKeys(fn (NotificationCategory $category) => [$category->preferenceKey() => $category->defaultEnabled()])
            ->all();

        return array_merge($defaults, $this->notification_preferences ?? []);
    }

    /**
     * Determine whether the user wants email notifications for a category.
     */
    public function wantsEmailNotification(NotificationCategory $category): bool
    {
        return (bool) ($this->notificationPreferences()[$category->preferenceKey()] ?? $category->defaultEnabled());
    }

    /**
     * Get the projects owned by the user.
     *
     * @return HasMany<Project, $this>
     */
    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_id');
    }

    /**
     * Get the tasks assigned to the user.
     *
     * @return HasMany<Task, $this>
     */
    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assigned_user_id');
    }

    /**
     * Get every task assigned to the user through either assignment mechanism.
     *
     * @return Builder<Task>
     */
    public function allAssignedTasks(): Builder
    {
        return Task::query()->assignedTo($this);
    }
}
