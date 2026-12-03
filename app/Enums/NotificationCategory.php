<?php

namespace App\Enums;

enum NotificationCategory: string
{
    case BoardComments = 'board_comments';
    case TaskComments = 'task_comments';
    case Mentions = 'mentions';
    case Assignments = 'assignments';
    case Deadlines = 'deadlines';
    case Overdue = 'overdue';
    case StatusChanges = 'status_changes';

    public function label(): string
    {
        return match ($this) {
            self::BoardComments => __('Board comments'),
            self::TaskComments => __('Task comments'),
            self::Mentions => __('Mentions'),
            self::Assignments => __('Assignments'),
            self::Deadlines => __('Deadline reminders'),
            self::Overdue => __('Overdue alerts'),
            self::StatusChanges => __('Status changes'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::BoardComments => __('Someone comments on a board you follow.'),
            self::TaskComments => __('Someone comments on a task you are involved in.'),
            self::Mentions => __('Someone mentions you in a board or task comment.'),
            self::Assignments => __('You are added to a board, project or task.'),
            self::Deadlines => __('A board or task you follow is approaching its due date.'),
            self::Overdue => __('A board or task you follow becomes overdue.'),
            self::StatusChanges => __('A board or task you follow changes status.'),
        };
    }

    public function preferenceKey(): string
    {
        return 'email_'.$this->value;
    }

    public function defaultEnabled(): bool
    {
        return true;
    }

    /**
     * Get the notification data category used by the database notification.
     */
    public function icon(): string
    {
        return match ($this) {
            self::BoardComments, self::TaskComments => 'chat-bubble-left-ellipsis',
            self::Mentions => 'at-symbol',
            self::Assignments => 'user-plus',
            self::Deadlines => 'calendar-days',
            self::Overdue => 'exclamation-triangle',
            self::StatusChanges => 'arrow-path',
        };
    }
}
