<x-layouts::app :title="__('Log Aktivitas')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Log Aktivitas') }}</flux:heading>

        <div class="flex flex-wrap items-center gap-2">
            <label for="activity-filter" class="text-sm">{{ __('Aktivitas') }}:</label>
            <select id="activity-filter"
                    class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    onchange="window.LaravelDataTables['activity-logs-table'].ajax.reload()">
                <option value="">{{ __('Semua') }}</option>
                @foreach ($activities as $activity)
                    <option value="{{ $activity }}">{{ $activity }}</option>
                @endforeach
            </select>
        </div>

        <flux:card>
            {{ $dataTable->table() }}
        </flux:card>
    </div>

    @include('partials.datatables')

    @push('scripts')
        {{ $dataTable->scripts() }}
    @endpush
</x-layouts::app>