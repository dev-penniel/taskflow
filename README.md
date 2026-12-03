# TaskFlow

TaskFlow is a multi-business project, board and task workspace built with Laravel, Livewire and Flux. Businesses contain projects, projects contain boards, and boards contain configurable workflow columns and task cards with priorities, deadlines, comments, attachments, activity timelines and notifications.

## Requirements

- PHP 8.4 and Composer
- Node.js and npm
- SQLite (default) or another Laravel-supported database

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run dev
```

The seeder creates demo users and a demo workspace. All demo accounts use the password `password`:

| Email | Role |
| --- | --- |
| `admin@taskflow.test` | Global administrator |
| `user@taskflow.test` | Business member |
| `priya@taskflow.test` | Business member |
| `sam@taskflow.test` | Business member |

## Deadline reminders

The `taskflow:send-deadline-reminders` command sends upcoming, due-today and overdue reminders for tasks and boards. It records each reminder so the same deadline is not sent twice, repeats overdue reminders only after the configured interval, and ignores completed work.

```bash
php artisan taskflow:send-deadline-reminders --dry-run
php artisan taskflow:send-deadline-reminders
```

The command is scheduled daily at 08:00 in `routes/console.php`. In production, run Laravel's scheduler every minute with cron:

```cron
* * * * * cd /path/to/taskflow && php artisan schedule:run >> /dev/null 2>&1
```

Deadline emails and other notification emails are queued, so a queue worker must also be running:

```bash
php artisan queue:work --tries=3
```

Use Supervisor, systemd or your hosting platform's worker process to keep the queue worker alive.

Reminder and attachment behaviour can be tuned with environment variables:

```dotenv
TASKFLOW_REMINDER_DAYS=3
TASKFLOW_OVERDUE_REPEAT_DAYS=3
TASKFLOW_DEADLINE_EMAILS=true
TASKFLOW_ATTACHMENT_DISK=local
TASKFLOW_ATTACHMENT_MAX_KB=10240
TASKFLOW_ATTACHMENT_MAX_FILES=5
```

## Tests

```bash
php artisan test --compact
```
