<x-layouts::app :title="__('Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div>
            <flux:heading size="xl" level="1">{{ __('Dashboard Admin') }}</flux:heading>
            <flux:text>{{ __('Ringkasan per') }} {{ now()->format('d M Y, H:i') }}</flux:text>
        </div>

        @if ($stats['pending'] > 0)
            <flux:callout icon="clock" variant="warning" heading="{{ $stats['pending'] }} pengajuan menunggu diproses">
                <flux:callout.text>
                    {{ __('Belum diproses petugas.') }} <a href="{{ route('manage.loans.index') }}" class="underline">{{ __('Lihat antrean') }}</a>
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="{{ __('Buku') }}" :value="$stats['books']" :href="route('admin.books.index')">
                <flux:icon.book-open class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Kategori') }}" :value="$stats['categories']" :href="route('admin.categories.index')">
                <flux:icon.tag class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Anggota') }}" :value="$stats['members']" :href="route('admin.users.index')">
                <flux:icon.users class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Staf (admin + petugas)') }}" :value="$stats['staff']" :href="route('admin.users.index')">
                <flux:icon.user-group class="size-6" />
            </x-stat-card>

            <x-stat-card label="{{ __('Total peminjaman') }}" :value="$stats['loans']" :href="route('manage.loans.index')">
                <flux:icon.banknotes class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Menunggu diproses') }}" :value="$stats['pending']" :href="route('manage.loans.index')">
                <flux:icon.clock class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Sedang aktif') }}" :value="$stats['active']">
                <flux:icon.check-circle class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Kadaluarsa') }}" :value="$stats['expired']">
                <flux:icon.archive-box class="size-6" />
            </x-stat-card>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            @php($max = max(1, $chart->max('total')))
            <flux:card class="lg:col-span-2">
                <flux:heading>{{ __('Pengajuan 6 bulan terakhir') }}</flux:heading>
                <div class="mt-4 flex h-56 items-stretch gap-3">
                    @foreach ($chart as $bar)
                        <div class="flex flex-1 flex-col items-center gap-1">
                            <span class="text-xs">{{ $bar['total'] }}</span>
                            <div class="flex min-h-0 w-full flex-1 items-end">
                                <div class="w-full rounded-t bg-blue-500"
                                     style="height: {{ max(2, round($bar['total'] / $max * 100)) }}%"></div>
                            </div>
                            <span class="text-xs text-zinc-500">{{ $bar['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </flux:card>

            <flux:card>
                <flux:heading>{{ __('Peminjaman per status') }}</flux:heading>
                <ul class="mt-4 flex flex-col gap-3">
                    @foreach (\App\Models\Loan::STATUSES as $status)
                        <li class="flex items-center justify-between">
                            @include('manage.loans._status', ['status' => $status])
                            <span class="font-medium">{{ $statusCounts[$status] ?? 0 }}</span>
                        </li>
                    @endforeach
                </ul>
            </flux:card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <flux:card>
                <flux:heading>{{ __('Buku terpopuler') }}</flux:heading>
                <ul class="mt-4 flex flex-col divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($popularBooks as $book)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <div class="truncate font-medium">{{ $book->title }}</div>
                                <flux:text size="sm" class="truncate">{{ $book->author }}</flux:text>
                            </div>
                            <flux:badge size="sm">{{ $book->loans_count }}x {{ __('dipinjam') }}</flux:badge>
                        </li>
                    @empty
                        <li class="py-2"><flux:text>{{ __('Belum ada buku.') }}</flux:text></li>
                    @endforelse
                </ul>
            </flux:card>

            <flux:card>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <flux:heading>{{ __('Aktivitas terbaru') }}</flux:heading>
                    <flux:button size="xs" variant="ghost" :href="route('admin.activity-logs.index')">{{ __('Lihat semua') }}</flux:button>
                </div>
                <ul class="mt-4 flex flex-col divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($activities as $log)
                        <li class="py-2">
                            <div class="text-sm">{{ $log->description ?? $log->activity }}</div>
                            <flux:text size="sm">
                                {{ $log->user?->name ?? '—' }} · {{ $log->created_at->diffForHumans() }}
                            </flux:text>
                        </li>
                    @empty
                        <li class="py-2"><flux:text>{{ __('Belum ada aktivitas.') }}</flux:text></li>
                    @endforelse
                </ul>
            </flux:card>
        </div>
    </div>
</x-layouts::app>