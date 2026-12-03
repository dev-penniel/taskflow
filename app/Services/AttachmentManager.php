<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Board;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AttachmentManager
{
    public function __construct(protected ActivityLogger $activities) {}

    /**
     * Store uploaded files for a board or task and record their activity.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array<int, Attachment>
     */
    public function store(Board|Task $subject, array $files, User $user): array
    {
        $disk = (string) config('taskflow.attachments.disk', 'local');
        $type = $subject instanceof Board ? 'board' : 'task';
        $directory = 'attachments/'.$subject->business_id.'/'.$type.'-'.$subject->getKey();

        $attachments = [];

        foreach ($files as $file) {
            $path = $file->store($directory, $disk);

            $attachment = $subject->attachments()->create([
                'user_id' => $user->id,
                'disk' => $disk,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize(),
            ]);

            $this->activities->log(
                $subject,
                $user,
                'attachment_uploaded',
                __(':name uploaded :file.', [
                    'name' => $user->name,
                    'file' => $attachment->original_name,
                ]),
                ['attachment_id' => $attachment->id],
            );

            $attachments[] = $attachment;
        }

        return $attachments;
    }

    /**
     * Remove an attachment from storage and record the activity.
     */
    public function delete(Attachment $attachment, User $user): void
    {
        $subject = $attachment->attachable;
        $name = $attachment->original_name;

        Storage::disk($attachment->disk)->delete($attachment->path);

        $attachment->delete();

        if ($subject instanceof Board || $subject instanceof Task) {
            $this->activities->log(
                $subject,
                $user,
                'attachment_deleted',
                __(':name deleted :file.', [
                    'name' => $user->name,
                    'file' => $name,
                ]),
            );
        }
    }

    /**
     * Get the validation rules shared by attachment forms.
     *
     * @return array<string, array<int, string>>
     */
    public function validationRules(bool $required = false): array
    {
        $allowed = implode(',', config('taskflow.attachments.allowed_extensions'));

        return [
            'files' => [$required ? 'required' : 'nullable', 'array', 'max:'.config('taskflow.attachments.max_files')],
            'files.*' => [
                'file',
                'max:'.config('taskflow.attachments.max_size_kb'),
                'mimes:'.$allowed,
            ],
        ];
    }
}
