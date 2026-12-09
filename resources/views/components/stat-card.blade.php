@props(['label', 'value', 'href' => null])

<flux:card class="flex items-center gap-4">
    <div class="rounded-lg bg-zinc-100 p-3 dark:bg-zinc-700">
        {{ $slot }}
    </div>

    <div class="min-w-0 flex-1">
        <flux:text size="sm">{{ $label }}</flux:text>
        <div class="text-2xl font-semibold">{{ number_format($value) }}</div>
    </div>

    @if ($href)
        <flux:button size="xs" variant="ghost" icon="arrow-right" :href="$href" title="Lihat" />
    @endif
</flux:card>