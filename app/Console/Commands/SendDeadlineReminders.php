<?php

namespace App\Console\Commands;

use App\Enums\BoardStatus;
use App\Enums\TaskStatus;
use App\Models\Board;
use App\Models\DeadlineReminder;
use App\Models\Task;
use App\Services\NotificationDispatcher;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendDeadlineReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'taskflow:send-deadline-reminders {--dry-run : Report what would be sent without sending notifications}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send upcoming, due-today and overdue reminders for tasks and boards';

    /**
     * Execute the console command.
     */
    public function handle(NotificationDispatcher $dispatcher): int
    {
        $upcomingDays = max(0, (int) config('taskflow.reminders.upcoming_days', 3));
        $repeatDays = max(1, (int) config('taskflow.reminders.overdue_repeat_days', 3));
        $dryRun = (bool) $this->option('dry-run');

        $counts = [
            DeadlineReminder::KIND_UPCOMING => 0,
            DeadlineReminder::KIND_DUE => 0,
            DeadlineReminder::KIND_OVERDUE => 0,
            'skipped' => 0,
        ];

        $tasks = Task::query()
            ->with(['project', 'board', 'assignees'])
            ->whereNotNull('due_date')
            ->where('status', '!=', TaskStatus::Completed->value)
            ->get();

        $boards = Board::query()
            ->with(['project'])
            ->whereNotNull('due_date')
            ->whereNotIn('status', [BoardStatus::Completed->value, BoardStatus::Archived->value])
            ->get();

        foreach ($tasks as $task) {
            $this->processSubject($task, $dispatcher, $upcomingDays, $repeatDays, $dryRun, $counts);
        }

        foreach ($boards as $board) {
            $this->processSubject($board, $dispatcher, $upcomingDays, $repeatDays, $dryRun, $counts);
        }

        $this->table(
            ['Reminder', 'Count'],
            [
                ['Upcoming', $counts[DeadlineReminder::KIND_UPCOMING]],
                ['Due today', $counts[DeadlineReminder::KIND_DUE]],
                ['Overdue', $counts[DeadlineReminder::KIND_OVERDUE]],
                ['Skipped (already sent)', $counts['skipped']],
            ],
        );

        return self::SUCCESS;
    }

    /**
     * Evaluate and dispatch a reminder for a task or board.
     *
     * @param  array<string, int>  $counts
     */
    protected function processSubject(
        Task|Board $subject,
        NotificationDispatcher $dispatcher,
        int $upcomingDays,
        int $repeatDays,
        bool $dryRun,
        array &$counts,
    ): void {
        $dueDate = $subject->due_date;

        if ($dueDate === null) {
            return;
        }

        $kind = $this->kindFor($dueDate, $upcomingDays);

        if ($kind === null) {
            return;
        }

        $reminder = DeadlineReminder::query()
            ->where('remindable_type', $subject->getMorphClass())
            ->where('remindable_id', $subject->getKey())
            ->where('kind', $kind)
            ->whereDate('due_date', $dueDate->toDateString())
            ->first();

        if ($reminder !== null && ! $this->shouldRepeat($reminder, $kind, $repeatDays)) {
            $counts['skipped']++;

            return;
        }

        if ($dryRun) {
            $counts[$kind]++;

            return;
        }

        $dispatcher->deadline($subject, $kind);

        DB::transaction(function () use ($subject, $kind, $dueDate): void {
            $reminder = DeadlineReminder::query()
                ->where('remindable_type', $subject->getMorphClass())
                ->where('remindable_id', $subject->getKey())
                ->where('kind', $kind)
                ->whereDate('due_date', $dueDate->toDateString())
                ->lockForUpdate()
                ->first();

            if ($reminder !== null) {
                $reminder->update(['sent_at' => now()]);

                return;
            }

            DeadlineReminder::query()->create([
                'remindable_type' => $subject->getMorphClass(),
                'remindable_id' => $subject->getKey(),
                'kind' => $kind,
                'due_date' => $dueDate->toDateString(),
                'sent_at' => now(),
            ]);
        });

        $counts[$kind]++;
    }

    /**
     * Determine which reminder kind applies to the due date.
     */
    protected function kindFor(CarbonInterface $dueDate, int $upcomingDays): ?string
    {
        $today = today();

        if ($dueDate->isSameDay($today)) {
            return DeadlineReminder::KIND_DUE;
        }

        if ($dueDate->lt($today)) {
            return DeadlineReminder::KIND_OVERDUE;
        }

        if ($dueDate->lte($today->addDays($upcomingDays))) {
            return DeadlineReminder::KIND_UPCOMING;
        }

        return null;
    }

    /**
     * Determine whether an existing reminder may be sent again.
     */
    protected function shouldRepeat(DeadlineReminder $reminder, string $kind, int $repeatDays): bool
    {
        if ($kind !== DeadlineReminder::KIND_OVERDUE) {
            return false;
        }

        return $reminder->sent_at === null
            || $reminder->sent_at->lte(now()->subDays($repeatDays));
    }
}
