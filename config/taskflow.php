<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Deadline reminders
    |--------------------------------------------------------------------------
    |
    | These values control the shared deadline reminder schedule. They are
    | intentionally system-level settings so an organisation can enforce a
    | consistent notification policy for overdue work.
    |
    */

    'reminders' => [
        'upcoming_days' => (int) env('TASKFLOW_REMINDER_DAYS', 3),
        'overdue_repeat_days' => (int) env('TASKFLOW_OVERDUE_REPEAT_DAYS', 3),
        'email_enabled' => (bool) env('TASKFLOW_DEADLINE_EMAILS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachments
    |--------------------------------------------------------------------------
    */

    'attachments' => [
        'disk' => env('TASKFLOW_ATTACHMENT_DISK', 'local'),
        'max_size_kb' => (int) env('TASKFLOW_ATTACHMENT_MAX_KB', 10240),
        'max_files' => (int) env('TASKFLOW_ATTACHMENT_MAX_FILES', 5),
        'allowed_extensions' => [
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
            'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'csv',
        ],
    ],

];
