<x-layouts::app :title="__('Buku Tamu')">
    <div class="flex w-full flex-col gap-4">
        <flux:heading size="xl" level="1">{{ __('Buku Tamu') }}</flux:heading>

        @include('partials.flash')

        <form method="POST" action="{{ route('manage.visits.store') }}" class="flex max-w-xl flex-col gap-2">
            @csrf
            <flux:input name="member_code" id="member_code" :label="__('Pindai kartu anggota')" autocomplete="off" autofocus required icon="qr-code" />
            <x-scan-button field="member_code" data-scan-submit />
            <flux:button type="submit" variant="primary">{{ __('Catat kunjungan') }}</flux:button>
        </form>

        <flux:text>{{ __('Hari ini: :today kunjungan. Bulan ini: :month.', ['today' => $today->count(), 'month' => $monthCount]) }}</flux:text>

        <div class="overflow-x-auto">
            <table data-datatable class="w-full text-left text-sm">
                <thead>
                    <tr><th>{{ __('Jam') }}</th><th>{{ __('Nama') }}</th><th>{{ __('Kelas') }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($today as $visit)
                        <tr><td>{{ $visit->visited_at->format('H:i') }}</td><td>{{ $visit->user?->name }}</td><td>{{ $visit->user?->class_name }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-layouts::app>
