<x-layouts::app :title="__('Stock opname')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Stock opname') }}</flux:heading>

        @include('partials.flash')

        @if ($running)
            <flux:callout icon="clipboard-document-check" variant="warning" class="max-w-xl">
                <flux:callout.heading>{{ $running->title }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('Sedang berjalan sejak :date.', ['date' => $running->started_at->translatedFormat('d M Y, H:i')]) }}
                </flux:callout.text>
                <x-slot name="actions">
                    <flux:button size="sm" variant="primary" :href="route('manage.opname.show', $running)">{{ __('Lanjutkan') }}</flux:button>
                </x-slot>
            </flux:callout>
        @else
            <flux:card class="max-w-xl">
                <flux:heading>{{ __('Mulai stock opname') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Sistem mencatat semua eksemplar yang seharusnya ada, lalu Anda memindai barcode eksemplar yang ditemukan di rak.') }}</flux:text>
                <form method="POST" action="{{ route('manage.opname.store') }}" class="mt-4 flex flex-col gap-3">
                    @csrf
                    <flux:input name="title" label="{{ __('Judul (opsional)') }}" :value="old('title')" autocomplete="off" />
                    <flux:select name="location" label="{{ __('Cakupan lokasi') }}">
                        <flux:select.option value="">{{ __('Semua lokasi') }}</flux:select.option>
                        @foreach ($locations as $location)
                            <flux:select.option value="{{ $location }}" :selected="old('location') === $location">{{ $location }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:textarea name="notes" label="{{ __('Catatan (opsional)') }}" rows="2">{{ old('notes') }}</flux:textarea>
                    <div>
                        <flux:button type="submit" variant="primary" icon="play">{{ __('Mulai') }}</flux:button>
                    </div>
                </form>
            </flux:card>
        @endif

        <flux:card>
            <flux:heading>{{ __('Riwayat stock opname') }}</flux:heading>
            <div class="mt-3 overflow-x-auto">
                <table data-datatable data-paging="true" data-page-length="10" data-searching="true" class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Judul') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Cakupan') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Dimulai') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Oleh') }}</th>
                            <th class="py-2 font-medium">{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($opnames as $opname)
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                <td class="py-2 pr-3"><a class="font-medium underline" href="{{ route('manage.opname.show', $opname) }}">{{ $opname->title }}</a></td>
                                <td class="py-2 pr-3">{{ $opname->location ?? __('Semua lokasi') }}</td>
                                <td class="whitespace-nowrap py-2 pr-3" data-order="{{ $opname->started_at?->timestamp ?? 0 }}">{{ $opname->started_at->translatedFormat('d M Y, H:i') }}</td>
                                <td class="py-2 pr-3">{{ $opname->starter?->name ?? '—' }}</td>
                                <td class="py-2">
                                    <flux:badge size="sm" :color="$opname->isRunning() ? 'amber' : 'green'">
                                        {{ $opname->isRunning() ? __('Berjalan') : __('Selesai') }}
                                    </flux:badge>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-zinc-500">{{ __('Belum ada stock opname.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
    </div>
    @include('partials.datatables')
</x-layouts::app>
