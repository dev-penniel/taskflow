<?php

namespace App\Enums;

enum Permission: string
{
    case ManageUsers = 'manage-users';
    case ManageBusinesses = 'manage-businesses';
    case ManageLearning = 'manage-learning';
    case ViewReports = 'view-reports';
    case CreateProjects = 'create-projects';
    case CreateBoards = 'create-boards';
    case CreateTasks = 'create-tasks';
    case ManageProjects = 'manage-projects';
    case ManageBoards = 'manage-boards';
    case ManageTasks = 'manage-tasks';
    case Comment = 'comment';
    case UploadAttachments = 'upload-attachments';

    public function label(): string
    {
        return match ($this) {
            self::ManageUsers => __('Manage users'),
            self::ManageBusinesses => __('Manage businesses'),
            self::ManageLearning => __('Manage learning content'),
            self::ViewReports => __('View reports'),
            self::CreateProjects => __('Create projects'),
            self::CreateBoards => __('Create boards'),
            self::CreateTasks => __('Create tasks'),
            self::ManageProjects => __('Manage projects'),
            self::ManageBoards => __('Manage boards'),
            self::ManageTasks => __('Manage tasks'),
            self::Comment => __('Comment and mention'),
            self::UploadAttachments => __('Upload attachments'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ManageUsers => __('Create, edit, deactivate and delete user accounts.'),
            self::ManageBusinesses => __('Create and administer business workspaces.'),
            self::ManageLearning => __('Create and publish help articles, categories and tutorials.'),
            self::ViewReports => __('Open workspace reports and completion statistics.'),
            self::CreateProjects => __('Create new projects in an accessible business.'),
            self::CreateBoards => __('Create workflow boards inside accessible projects.'),
            self::CreateTasks => __('Create tasks and assign work to teammates.'),
            self::ManageProjects => __('Edit, archive and delete projects the user can already see.'),
            self::ManageBoards => __('Edit, complete and archive boards the user can already see.'),
            self::ManageTasks => __('Edit, reassign and delete tasks the user can already see.'),
            self::Comment => __('Add comments and mentions on visible work.'),
            self::UploadAttachments => __('Add and remove attachments on visible work.'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::ManageUsers => 'users',
            self::ManageBusinesses => 'building-office-2',
            self::ManageLearning => 'academic-cap',
            self::ViewReports => 'chart-bar',
            self::CreateProjects => 'folder-plus',
            self::CreateBoards => 'view-columns',
            self::CreateTasks => 'clipboard-document-list',
            self::ManageProjects => 'folder',
            self::ManageBoards => 'rectangle-group',
            self::ManageTasks => 'clipboard-document-check',
            self::Comment => 'chat-bubble-left-right',
            self::UploadAttachments => 'paper-clip',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::ManageUsers, self::ManageBusinesses, self::ManageLearning, self::ViewReports => __('Administration'),
            self::CreateProjects, self::CreateBoards, self::CreateTasks => __('Create'),
            self::ManageProjects, self::ManageBoards, self::ManageTasks => __('Manage'),
            self::Comment, self::UploadAttachments => __('Collaboration'),
        };
    }

    /**
     * Get every permission value.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (Permission $permission) => $permission->value, self::cases());
    }
}
