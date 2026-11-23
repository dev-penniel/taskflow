@props([
    'title',
    'description',
])

<div class="flex w-full flex-col text-start">
    <span class="tf-eyebrow">{{ __('TaskFlow account') }}</span>

    <flux:heading size="xl" level="1" class="mt-2 text-2xl font-semibold tracking-tight sm:text-[1.7rem]">{{ $title }}</flux:heading>

    <flux:subheading class="mt-1.5 text-sm">{{ $description }}</flux:subheading>
</div>
