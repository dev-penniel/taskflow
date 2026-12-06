<?php

use App\Models\Attachment;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Task;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AttachmentManager;
use App\Services\NotificationDispatcher;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public string $subjectType = '';

    public int $subjectId = 0;

    public string $body = '';

    /** @var array<int, int|string> */
    public array $mention_ids = [];

    public ?int $editingCommentId = null;

    public string $editingBody = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $files = [];

    public function mount(string $subjectType, int $subjectId): void
    {
        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;

        Gate::authorize('view', $this->subject());
    }

    /**
     * Resolve the board or task the feed belongs to.
     */
    #[Computed]
    public function subject(): Board|Task
    {
        return match ($this->subjectType) {
            'board' => Board::query()
                ->with(['business', 'project', 'members'])
                ->findOrFail($this->subjectId),
            'task' => Task::query()
                ->with(['business', 'project', 'board', 'assignees'])
                ->findOrFail($this->subjectId),
            default => abort(404),
        };
    }

    /**
     * Get the discussion thread.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Comment>
     */
    #[Computed]
    public function comments()
    {
        return $this->subject()->comments()->with('user')->oldest()->get();
    }

    /**
     * Get the active teammates who can be mentioned on the subject.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    #[Computed]
    public function participants()
    {
        return $this->subject()
            ->notificationRecipients()
            ->reject(fn (User $user) => $user->id === auth()->id())
            ->sortBy('name')
            ->values();
    }

    /**
     * Get the files shared on the subject.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Attachment>
     */
    #[Computed]
    public function attachments()
    {
        return $this->subject()->attachments()->with('user')->latest()->get();
    }

    /**
     * Get the recent activity timeline.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\Activity>
     */
    #[Computed]
    public function activities()
    {
        return $this->subject()->activities()->with('user')->latest()->limit(30)->get();
    }

    #[Computed]
    public function canComment(): bool
    {
        return Gate::allows('comment', $this->subject());
    }

    #[Computed]
    public function canUpload(): bool
    {
        return Gate::allows('upload', $this->subject());
    }

    /**
     * Add a comment and notify the relevant members.
     */
    public function addComment(): void
    {
        $subject = $this->subject();

        Gate::authorize('comment', $subject);

        $validated = $this->validate([
            'body' => ['required', 'string', 'max:5000'],
            'mention_ids' => ['array', function (string $attribute, mixed $value, \Closure $fail): void {
                $allowed = $this->participants->pluck('id')->all();

                foreach ((array) $value as $id) {
                    if (! is_numeric($id) || ! in_array((int) $id, $allowed, true)) {
                        $fail(__('You can only mention teammates who have access to this :subject.', [
                            'subject' => $this->subjectType,
                        ]));

                        return;
                    }
                }
            }],
        ]);

        $mentionedIds = $this->resolveMentions($validated['body'], $validated['mention_ids'] ?? []);

        $comment = $subject->comments()->create([
            'user_id' => auth()->id(),
            'body' => $validated['body'],
            'mentioned_user_ids' => $mentionedIds === [] ? null : $mentionedIds,
        ]);

        app(ActivityLogger::class)->log(
            $subject,
            auth()->user(),
            'commented',
            __(':name commented.', ['name' => auth()->user()->name]),
        );

        $dispatcher = app(NotificationDispatcher::class);

        if ($mentionedIds !== []) {
            $dispatcher->mentioned(
                $subject,
                $comment,
                auth()->user(),
                $this->participants->whereIn('id', $mentionedIds),
            );
        }

        if ($subject instanceof Board) {
            $dispatcher->boardComment($subject, $comment, auth()->user(), $mentionedIds);
        } else {
            $dispatcher->taskComment($subject, $comment, auth()->user(), $mentionedIds);
        }

        $this->reset('body', 'mention_ids');

        Flux::toast(variant: 'success', text: __('Comment posted.'));
    }

    /**
     * Resolve the teammates selected by the author or typed as @mentions.
     *
     * @param  array<int, int|string>  $selectedIds
     * @return array<int, int>
     */
    protected function resolveMentions(string $body, array $selectedIds): array
    {
        $selectedIds = array_map('intval', $selectedIds);
        $lowerBody = Str::lower($body);

        return $this->participants
            ->filter(fn (User $user) => in_array($user->id, $selectedIds, true)
                || Str::contains($lowerBody, Str::lower('@'.$user->name)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Start editing a comment.
     */
    public function startEditing(int $commentId): void
    {
        $comment = $this->subject()->comments()->findOrFail($commentId);

        Gate::authorize('update', $comment);

        $this->editingCommentId = $comment->id;
        $this->editingBody = $comment->body;
    }

    /**
     * Save an edited comment.
     */
    public function updateComment(): void
    {
        if ($this->editingCommentId === null) {
            return;
        }

        $comment = $this->subject()->comments()->findOrFail($this->editingCommentId);

        Gate::authorize('update', $comment);

        $validated = $this->validate([
            'editingBody' => ['required', 'string', 'max:5000'],
        ]);

        $comment->update([
            'body' => $validated['editingBody'],
            'edited_at' => now(),
        ]);

        $this->reset('editingCommentId', 'editingBody');

        Flux::toast(variant: 'success', text: __('Comment updated.'));
    }

    /**
     * Stop editing without saving.
     */
    public function cancelEditing(): void
    {
        $this->reset('editingCommentId', 'editingBody');
    }

    /**
     * Prefill the composer to reply to a comment.
     */
    public function replyToComment(int $commentId): void
    {
        $comment = $this->subject()->comments()->with('user')->findOrFail($commentId);

        Gate::authorize('view', $comment);

        $prefix = '@'.$comment->user->name.' ';
        $this->body = str_starts_with($this->body, $prefix) ? $this->body : $prefix;
        $this->editingCommentId = null;
        $this->editingBody = '';

        $this->dispatch('focus-comment-composer');
    }

    /**
     * Delete a comment.
     */
    public function deleteComment(int $commentId): void
    {
        $comment = $this->subject()->comments()->findOrFail($commentId);

        Gate::authorize('delete', $comment);

        $comment->delete();

        Flux::toast(variant: 'success', text: __('Comment deleted.'));
    }

    /**
     * Upload one or more files to the subject.
     */
    public function uploadAttachments(): void
    {
        $subject = $this->subject();

        Gate::authorize('upload', $subject);

        $manager = app(AttachmentManager::class);

        $this->validate($manager->validationRules(required: true));

        $manager->store($subject, $this->files, auth()->user());

        $this->reset('files');

        Flux::toast(variant: 'success', text: __('Files uploaded.'));
    }

    /**
     * Delete an attachment from storage and the database.
     */
    public function deleteAttachment(int $attachmentId): void
    {
        $attachment = $this->subject()->attachments()->findOrFail($attachmentId);

        Gate::authorize('delete', $attachment);

        app(AttachmentManager::class)->delete($attachment, auth()->user());

        Flux::toast(variant: 'success', text: __('Attachment deleted.'));
    }
}; ?>

<div class="space-y-6">
    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-brand size-9">
                    <flux:icon name="chat-bubble-left-ellipsis" variant="micro" class="size-4.5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Discussion') }}</flux:heading>
                    <flux:text class="text-sm">{{ trans_choice(':count comment|:count comments', $this->comments->count()) }}</flux:text>
                </div>
            </div>
        </div>

        <div class="tf-panel-body space-y-5">
            @if ($this->canComment)
                <form wire:submit="addComment" class="space-y-3">
                    <flux:textarea
                        wire:model="body"
                        :label="__('Add a comment')"
                        rows="3"
                        :placeholder="__('Share an update, ask a question or tag the team...')"
                        x-on:focus-comment-composer.window="$el.focus()"
                    />

                    @error('body')
                        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror

                    @if ($this->participants->isNotEmpty())
                        <div>
                            <p class="tf-label mb-2">{{ __('Mention teammates') }}</p>

                            <div class="flex flex-wrap gap-2">
                                @foreach ($this->participants as $participant)
                                    <label wire:key="mention-{{ $participant->id }}" class="cursor-pointer">
                                        <input
                                            type="checkbox"
                                            wire:model="mention_ids"
                                            value="{{ $participant->id }}"
                                            class="peer sr-only"
                                        />

                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 bg-white px-3 py-1 text-xs font-medium text-zinc-600 transition hover:border-brand-300 peer-checked:border-brand-400 peer-checked:bg-brand-50 peer-checked:text-brand-700 dark:border-white/10 dark:bg-white/5 dark:text-zinc-300 dark:peer-checked:border-brand-500/40 dark:peer-checked:bg-brand-500/10 dark:peer-checked:text-brand-200">
                                            <flux:avatar :initials="$participant->initials()" size="xs" />
                                            {{ $participant->name }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <p class="mt-1 text-xs text-zinc-400 dark:text-zinc-500">
                                {{ __('Selected teammates get a direct notification. You can also type @name in your comment.') }}
                            </p>

                            @error('mention_ids')
                                <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div class="flex justify-end">
                        <flux:button type="submit" variant="primary" size="sm" icon="paper-airplane" wire:loading.attr="disabled">
                            {{ __('Post comment') }}
                        </flux:button>
                    </div>
                </form>
            @else
                <flux:text>{{ __('You have read-only access to this discussion.') }}</flux:text>
            @endif

            @if ($this->comments->isEmpty())
                <x-empty-state
                    icon="chat-bubble-left-ellipsis"
                    :heading="__('No comments yet')"
                    :description="__('Start the conversation with a clear update.')"
                />
            @else
                <ul role="list" class="space-y-4">
                    @foreach ($this->comments as $comment)
                        <li wire:key="comment-{{ $comment->id }}" class="rounded-2xl border border-zinc-100 bg-zinc-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03]">
                            <div class="flex items-start gap-3">
                                <flux:avatar :initials="$comment->user->initials()" size="sm" class="shrink-0" />

                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $comment->user->name }}</span>
                                        <span class="text-xs text-zinc-400 dark:text-zinc-500">{{ $comment->created_at->diffForHumans() }}</span>
                                        @if ($comment->isEdited())
                                            <span class="text-[10px] font-medium text-zinc-400 uppercase dark:text-zinc-500">{{ __('Edited') }}</span>
                                        @endif
                                    </div>

                                    @if ($editingCommentId === $comment->id)
                                        <form wire:submit="updateComment" class="mt-3 space-y-2">
                                            <flux:textarea wire:model="editingBody" rows="3" />
                                            @error('editingBody')
                                                <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                                            @enderror
                                            <div class="flex justify-end gap-2">
                                                <flux:button type="button" variant="ghost" size="sm" wire:click="cancelEditing">{{ __('Cancel') }}</flux:button>
                                                <flux:button type="submit" variant="primary" size="sm">{{ __('Save') }}</flux:button>
                                            </div>
                                        </form>
                                    @else
                                        <p class="mt-2 whitespace-pre-line text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ $comment->body }}</p>

                                        @php($mentionedNames = $this->participants->whereIn('id', $comment->mentioned_user_ids ?? [])->pluck('name'))

                                        @if ($mentionedNames->isNotEmpty())
                                            <p class="mt-1 text-xs font-medium text-brand-600 dark:text-brand-300">
                                                {{ __('Mentioned :names', ['names' => $mentionedNames->map(fn ($name) => '@'.$name)->join(', ')]) }}
                                            </p>
                                        @endif

                                        <div class="mt-2 flex items-center gap-1">
                                            @if ($this->canComment && $comment->user_id !== auth()->id())
                                                <flux:button variant="ghost" size="xs" icon="arrow-uturn-left" wire:click="replyToComment({{ $comment->id }})">
                                                    {{ __('Reply') }}
                                                </flux:button>
                                            @endif

                                            @can('update', $comment)
                                                <flux:button variant="ghost" size="xs" icon="pencil" wire:click="startEditing({{ $comment->id }})">
                                                    {{ __('Edit') }}
                                                </flux:button>
                                            @endcan

                                            @can('delete', $comment)
                                                <flux:button
                                                    variant="ghost"
                                                    size="xs"
                                                    icon="trash"
                                                    class="text-red-600! dark:text-red-400!"
                                                    wire:click="deleteComment({{ $comment->id }})"
                                                    wire:confirm="{{ __('Delete this comment?') }}"
                                                >
                                                    {{ __('Delete') }}
                                                </flux:button>
                                            @endcan
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile-mint size-9">
                    <flux:icon name="paper-clip" variant="micro" class="size-4.5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Attachments') }}</flux:heading>
                    <flux:text class="text-sm">{{ trans_choice(':count file|:count files', $this->attachments->count()) }}</flux:text>
                </div>
            </div>
        </div>

        <div class="tf-panel-body space-y-5">
            @if ($this->canUpload)
                <form wire:submit="uploadAttachments" class="space-y-3 rounded-2xl border border-dashed border-brand-200 bg-brand-50/40 p-4 dark:border-brand-500/20 dark:bg-brand-500/5">
                    <div>
                        <p class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ __('Share documents or images') }}</p>
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('PDF, Office documents and images up to :size MB. Up to :count files at once.', [
                                'size' => (int) round(config('taskflow.attachments.max_size_kb') / 1024),
                                'count' => config('taskflow.attachments.max_files'),
                            ]) }}
                        </p>
                    </div>

                    <input
                        type="file"
                        wire:model="files"
                        multiple
                        class="block w-full cursor-pointer rounded-xl border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-700 dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-300 dark:file:bg-brand-500/10 dark:file:text-brand-300"
                    />

                    @error('files')
                        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror

                    @error('files.*')
                        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror

                    <div class="flex justify-end">
                        <flux:button type="submit" variant="primary" size="sm" icon="arrow-up-tray" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="files">{{ __('Upload files') }}</span>
                            <span wire:loading wire:target="files">{{ __('Uploading...') }}</span>
                        </flux:button>
                    </div>
                </form>
            @endif

            @if ($this->attachments->isEmpty())
                <x-empty-state
                    icon="paper-clip"
                    :heading="__('No attachments yet')"
                    :description="__('Upload briefs, designs or documents to keep everything together.')"
                />
            @else
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($this->attachments as $attachment)
                        <article wire:key="attachment-{{ $attachment->id }}" class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white dark:border-white/10 dark:bg-zinc-900">
                            @if ($attachment->isImage())
                                <a href="{{ $attachment->previewUrl() }}" target="_blank" rel="noopener" class="block aspect-[16/9] overflow-hidden bg-zinc-100 dark:bg-white/5">
                                    <img src="{{ $attachment->previewUrl() }}" alt="{{ $attachment->original_name }}" class="size-full object-cover transition duration-300 hover:scale-[1.02]" loading="lazy">
                                </a>
                            @else
                                <div class="flex aspect-[16/9] items-center justify-center bg-gradient-to-br from-brand-50 to-mint-50 dark:from-brand-500/10 dark:to-mint-500/5">
                                    <span class="rounded-xl bg-white px-3 py-2 text-xs font-bold tracking-wide text-brand-700 shadow-xs dark:bg-white/10 dark:text-brand-200">
                                        {{ $attachment->extension() }}
                                    </span>
                                </div>
                            @endif

                            <div class="space-y-2 p-4">
                                <p class="truncate text-sm font-semibold text-zinc-900 dark:text-white" title="{{ $attachment->original_name }}">
                                    {{ $attachment->original_name }}
                                </p>

                                <p class="text-xs text-zinc-400 dark:text-zinc-500">
                                    {{ $attachment->humanSize() }} &middot; {{ $attachment->user->name }} &middot; {{ $attachment->created_at->format('M j, Y') }}
                                </p>

                                <div class="flex items-center justify-between gap-2 pt-1">
                                    <flux:button :href="$attachment->downloadUrl()" variant="ghost" size="xs" icon="arrow-down-tray">
                                        {{ __('Download') }}
                                    </flux:button>

                                    @if (auth()->user()->can('delete', $attachment))
                                        <flux:button
                                            variant="ghost"
                                            size="xs"
                                            icon="trash"
                                            class="text-red-600! dark:text-red-400!"
                                            wire:click="deleteAttachment({{ $attachment->id }})"
                                            wire:confirm="{{ __('Delete this attachment?') }}"
                                        >
                                            {{ __('Delete') }}
                                        </flux:button>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="tf-panel">
        <div class="tf-panel-header">
            <div class="flex items-center gap-3">
                <span class="tf-icon-tile size-9">
                    <flux:icon name="clock" variant="micro" class="size-4.5" />
                </span>
                <div>
                    <flux:heading size="sm" level="2">{{ __('Activity') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('The latest changes and updates.') }}</flux:text>
                </div>
            </div>
        </div>

        <div class="tf-panel-body">
            @if ($this->activities->isEmpty())
                <x-empty-state
                    icon="clock"
                    :heading="__('No activity yet')"
                    :description="__('Updates will appear here as the work moves forward.')"
                />
            @else
                <ol class="relative space-y-4 border-s border-zinc-200 ps-5 dark:border-white/10">
                    @foreach ($this->activities as $activity)
                        <li wire:key="activity-{{ $activity->id }}" class="relative">
                            <span class="absolute -start-[1.85rem] flex size-7 items-center justify-center rounded-full bg-white text-zinc-500 ring-1 ring-zinc-200 dark:bg-zinc-900 dark:text-zinc-400 dark:ring-white/10">
                                <flux:icon :name="$activity->icon()" variant="micro" class="size-3.5" />
                            </span>

                            <p class="text-sm leading-6 text-zinc-600 dark:text-zinc-300">
                                {{ $activity->description }}
                            </p>

                            <p class="mt-0.5 text-xs text-zinc-400 dark:text-zinc-500">
                                {{ $activity->user?->name ?? __('System') }} &middot; {{ $activity->created_at->diffForHumans() }}
                            </p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </section>
</div>
