@props(['label', 'value', 'hint' => null])

<flux:card class="flex items-center gap-4">
    <div class="rounded-lg bg-zinc-100 p-3 dark:bg-zinc-700">
        {{ $slot }}
    </div>

    <div class="min-w-0 flex-1">
        <flux:text size="sm">{{ $label }}</flux:text>
        <div class="text-2xl font-semibold">{{ $value }}</div>
        @if ($hint)
            <flux:text size="sm">{{ $hint }}</flux:text>
        @endif
    </div>
</flux:card>
