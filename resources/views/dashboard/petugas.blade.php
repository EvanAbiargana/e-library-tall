<x-layouts::app :title="__('Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('Dashboard Petugas') }}</flux:heading>
                <flux:text>{{ __('Halo') }}, {{ auth()->user()->name }}. {{ __('Berikut pekerjaanmu hari ini.') }}</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:button variant="primary" icon="banknotes" :href="route('manage.loans.index')">{{ __('Peminjaman') }}</flux:button>
                <flux:button icon="document-chart-bar" :href="route('manage.reports.index')">{{ __('Laporan') }}</flux:button>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="{{ __('Menunggu diproses') }}" :value="$stats['pending']" :href="route('manage.loans.index')">
                <flux:icon.clock class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Sedang aktif') }}" :value="$stats['active']">
                <flux:icon.check-circle class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Berakhir ≤ 3 hari') }}" :value="$stats['ending_soon']">
                <flux:icon.exclamation-triangle class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Disetujui hari ini oleh Anda') }}" :value="$stats['approved_today']">
                <flux:icon.hand-thumb-up class="size-6" />
            </x-stat-card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <flux:card>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <flux:heading>{{ __('Antrean pengajuan') }}</flux:heading>
                    <flux:button size="xs" variant="ghost" :href="route('manage.loans.index')">{{ __('Proses') }}</flux:button>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table data-datatable class="w-full text-left text-sm">
                        <thead class="text-zinc-500">
                            <tr>
                                <th class="py-2 pe-3 font-medium">{{ __('Peminjam') }}</th>
                                <th class="py-2 pe-3 font-medium">{{ __('Buku') }}</th>
                                <th class="py-2 font-medium">{{ __('Diajukan') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse ($queue as $loan)
                                <tr>
                                    <td class="py-2 pe-3">{{ $loan->user->name }}</td>
                                    <td class="py-2 pe-3">{{ $loan->book->title }}</td>
                                    <td class="whitespace-nowrap py-2" data-order="{{ $loan->requested_at?->timestamp ?? 0 }}">{{ $loan->requested_at?->diffForHumans() ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="py-3 text-zinc-500">{{ __('Tidak ada pengajuan. Antrean kosong.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </flux:card>

            <flux:card>
                <flux:heading>{{ __('Segera berakhir (3 hari ke depan)') }}</flux:heading>

                <div class="mt-4 overflow-x-auto">
                    <table data-datatable class="w-full text-left text-sm">
                        <thead class="text-zinc-500">
                            <tr>
                                <th class="py-2 pe-3 font-medium">{{ __('Peminjam') }}</th>
                                <th class="py-2 pe-3 font-medium">{{ __('Buku') }}</th>
                                <th class="py-2 font-medium">{{ __('Berakhir') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse ($endingSoon as $loan)
                                <tr>
                                    <td class="py-2 pe-3">{{ $loan->user->name }}</td>
                                    <td class="py-2 pe-3">{{ $loan->book->title }}</td>
                                    <td class="whitespace-nowrap py-2" data-order="{{ $loan->expires_at?->timestamp ?? 0 }}">{{ $loan->expires_at->translatedFormat('d M, H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="py-3 text-zinc-500">{{ __('Tidak ada pinjaman yang segera berakhir.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </flux:card>
        </div>
    </div>
    @include('partials.datatables')
</x-layouts::app>