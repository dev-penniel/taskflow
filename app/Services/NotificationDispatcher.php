<?php

namespace App\Services;

use App\Enums\NotificationCategory;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskFlowMailNotification;
use App\Notifications\TaskFlowNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class NotificationDispatcher
{
    /**
     * Send a database notification immediately and queue an email when allowed.
     *
     * @param  iterable<int, User>  $recipients
     * @param  array<string, mixed>  $payload
     */
    public function send(iterable $recipients, NotificationCategory $category, array $payload, ?User $actor = null, bool $sendEmail = true): int
    {
        $users = collect($recipients)
            ->filter(fn ($recipient) => $recipient instanceof User && $recipient->is_active)
            ->unique('id')
            ->reject(fn (User $recipient) => $actor !== null && $recipient->is($actor))
            ->values();

        if ($users->isEmpty()) {
            return 0;
        }

        $data = array_merge($payload, [
            'category' => $category->value,
            'icon' => $category->icon(),
            'actor_name' => $actor?->name,
            'sent_at' => now()->toIso8601String(),
        ]);

        try {
            Notification::sendNow($users, new TaskFlowNotification($data));
        } catch (\Throwable $exception) {
            Log::warning('TaskFlow database notification dispatch failed.', [
                'category' => $category->value,
                'recipient_ids' => $users->pluck('id')->all(),
                'error' => $exception->getMessage(),
            ]);

            report($exception);
        }

        $emailRecipients = $sendEmail
            ? $users->filter(fn (User $user) => $user->wantsEmailNotification($category))
            : collect();

        if ($emailRecipients->isNotEmpty()) {
            try {
                Notification::send($emailRecipients, new TaskFlowMailNotification($data));
            } catch (\Throwable $exception) {
                Log::warning('TaskFlow email notification dispatch failed.', [
                    'category' => $category->value,
                    'recipient_ids' => $emailRecipients->pluck('id')->all(),
                    'error' => $exception->getMessage(),
                ]);

                report($exception);
            }
        }

        return $users->count();
    }

    /**
     * Notify board members about a new board comment.
     *
     * @param  array<int, int>  $excludeUserIds
     */
    public function boardComment(Board $board, Comment $comment, User $actor, array $excludeUserIds = []): int
    {
        return $this->send(
            $board->notificationRecipients()
                ->reject(fn (User $user) => in_array($user->id, $excludeUserIds, true)),
            NotificationCategory::BoardComments,
            $this->boardPayload($board, [
                'title' => __('New comment on :board', ['board' => $board->name]),
                'body' => __(':actor commented on :board in :project.', [
                    'actor' => $actor->name,
                    'board' => $board->name,
                    'project' => $board->project->name,
                ]),
                'comment' => Str::limit($comment->body, 240),
            ]),
            $actor,
        );
    }

    /**
     * Notify task and board members about a new task comment.
     *
     * @param  array<int, int>  $excludeUserIds
     */
    public function taskComment(Task $task, Comment $comment, User $actor, array $excludeUserIds = []): int
    {
        return $this->send(
            $task->notificationRecipients()
                ->reject(fn (User $user) => in_array($user->id, $excludeUserIds, true)),
            NotificationCategory::TaskComments,
            $this->taskPayload($task, [
                'title' => __('New comment on :task', ['task' => $task->title]),
                'body' => __(':actor commented on :task in :project.', [
                    'actor' => $actor->name,
                    'task' => $task->title,
                    'project' => $task->project->name,
                ]),
                'comment' => Str::limit($comment->body, 240),
            ]),
            $actor,
        );
    }

    /**
     * Notify users who were mentioned in a board or task comment.
     *
     * @param  iterable<int, User>  $mentioned
     */
    public function mentioned(Board|Task $subject, Comment $comment, User $actor, iterable $mentioned): int
    {
        if ($subject instanceof Board) {
            return $this->send(
                $mentioned,
                NotificationCategory::Mentions,
                $this->boardPayload($subject, [
                    'title' => __(':actor mentioned you on :board', [
                        'actor' => $actor->name,
                        'board' => $subject->name,
                    ]),
                    'body' => __(':actor mentioned you in a comment on :board in :project.', [
                        'actor' => $actor->name,
                        'board' => $subject->name,
                        'project' => $subject->project->name,
                    ]),
                    'comment' => Str::limit($comment->body, 240),
                ]),
                $actor,
            );
        }

        return $this->send(
            $mentioned,
            NotificationCategory::Mentions,
            $this->taskPayload($subject, [
                'title' => __(':actor mentioned you on :task', [
                    'actor' => $actor->name,
                    'task' => $subject->title,
                ]),
                'body' => __(':actor mentioned you in a comment on :task in :project.', [
                    'actor' => $actor->name,
                    'task' => $subject->title,
                    'project' => $subject->project->name,
                ]),
                'comment' => Str::limit($comment->body, 240),
            ]),
            $actor,
        );
    }

    /**
     * Notify users that they were assigned to a task.
     *
     * @param  Collection<int, User>|array<int, User>  $assignees
     */
    public function taskAssigned(Task $task, User $actor, Collection|array $assignees): int
    {
        return $this->send(
            $assignees,
            NotificationCategory::Assignments,
            $this->taskPayload($task, [
                'title' => __('You were assigned :task', ['task' => $task->title]),
                'body' => __(':actor assigned you to :task in :project.', [
                    'actor' => $actor->name,
                    'task' => $task->title,
                    'project' => $task->project->name,
                ]),
            ]),
            $actor,
        );
    }

    /**
     * Notify a user that they were added to a board.
     */
    public function boardMemberAdded(Board $board, User $actor, User $member): int
    {
        return $this->send(
            [$member],
            NotificationCategory::Assignments,
            $this->boardPayload($board, [
                'title' => __('You were added to :board', ['board' => $board->name]),
                'body' => __(':actor added you to :board in :project.', [
                    'actor' => $actor->name,
                    'board' => $board->name,
                    'project' => $board->project->name,
                ]),
            ]),
            $actor,
        );
    }

    /**
     * Notify a user that they were added to a project.
     */
    public function projectMemberAdded(Project $project, User $actor, User $member): int
    {
        return $this->send(
            [$member],
            NotificationCategory::Assignments,
            [
                'title' => __('You were added to :project', ['project' => $project->name]),
                'body' => __(':actor added you to :project.', [
                    'actor' => $actor->name,
                    'project' => $project->name,
                ]),
                'url' => route('projects.show', $project),
                'business_name' => $project->business?->name,
                'project_name' => $project->name,
            ],
            $actor,
        );
    }

    /**
     * Notify members when a board or task status changes.
     */
    public function statusChanged(Board|Task $subject, User $actor, string $from, string $to): int
    {
        if ($subject instanceof Board) {
            return $this->send(
                $subject->notificationRecipients(),
                NotificationCategory::StatusChanges,
                $this->boardPayload($subject, [
                    'title' => __(':board status changed', ['board' => $subject->name]),
                    'body' => __(':actor moved :board from :from to :to.', [
                        'actor' => $actor->name,
                        'board' => $subject->name,
                        'from' => $from,
                        'to' => $to,
                    ]),
                ]),
                $actor,
            );
        }

        return $this->send(
            $subject->notificationRecipients(),
            NotificationCategory::StatusChanges,
            $this->taskPayload($subject, [
                'title' => __(':task status changed', ['task' => $subject->title]),
                'body' => __(':actor moved :task from :from to :to.', [
                    'actor' => $actor->name,
                    'task' => $subject->title,
                    'from' => $from,
                    'to' => $to,
                ]),
            ]),
            $actor,
        );
    }

    /**
     * Send a deadline reminder or overdue alert.
     */
    public function deadline(Board|Task $subject, string $kind): int
    {
        $category = $kind === 'overdue'
            ? NotificationCategory::Overdue
            : NotificationCategory::Deadlines;

        $sendEmail = (bool) config('taskflow.reminders.email_enabled', true);

        if ($subject instanceof Board) {
            $title = match ($kind) {
                'upcoming' => __('Board due soon: :board', ['board' => $subject->name]),
                'due' => __('Board due today: :board', ['board' => $subject->name]),
                default => __('Board overdue: :board', ['board' => $subject->name]),
            };

            return $this->send(
                $subject->notificationRecipients(),
                $category,
                $this->boardPayload($subject, [
                    'title' => $title,
                    'body' => __(':board in :project is due :date.', [
                        'board' => $subject->name,
                        'project' => $subject->project->name,
                        'date' => $subject->due_date?->format('M j, Y'),
                    ]),
                    'due_date' => $subject->due_date?->toDateString(),
                    'deadline_kind' => $kind,
                ]),
                sendEmail: $sendEmail,
            );
        }

        $title = match ($kind) {
            'upcoming' => __('Task due soon: :task', ['task' => $subject->title]),
            'due' => __('Task due today: :task', ['task' => $subject->title]),
            default => __('Task overdue: :task', ['task' => $subject->title]),
        };

        return $this->send(
            $subject->notificationRecipients(),
            $category,
            $this->taskPayload($subject, [
                'title' => $title,
                'body' => __(':task in :project is due :date.', [
                    'task' => $subject->title,
                    'project' => $subject->project->name,
                    'date' => $subject->due_date?->format('M j, Y'),
                ]),
                'due_date' => $subject->due_date?->toDateString(),
                'deadline_kind' => $kind,
            ]),
            sendEmail: $sendEmail,
        );
    }

    /**
     * Build the shared board notification payload.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function boardPayload(Board $board, array $extra): array
    {
        return array_merge([
            'url' => route('boards.show', $board),
            'business_name' => $board->business?->name,
            'project_name' => $board->project?->name,
            'board_name' => $board->name,
        ], $extra);
    }

    /**
     * Build the shared task notification payload.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function taskPayload(Task $task, array $extra): array
    {
        return array_merge([
            'url' => route('tasks.show', $task),
            'business_name' => $task->business?->name,
            'project_name' => $task->project?->name,
            'board_name' => $task->board?->name,
            'task_title' => $task->title,
        ], $extra);
    }
}
