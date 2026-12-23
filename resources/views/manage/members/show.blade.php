@php($frequencyColors = ['regular' => 'green', 'occasional' => 'blue', 'idle' => 'amber', 'never' => 'zinc'])
@php($max = max(1, collect($monthly)->max('count')))
<x-layouts::app :title="$member->name">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div>
            <flux:button size="sm" :href="route('manage.analytics.index', $query)">{{ __('Kembali ke analitik') }}</flux:button>
        </div>

        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <flux:heading size="xl" level="1">{{ $member->name }}</flux:heading>
                <flux:text>
                    {{ $member->email }}@if ($member->phone) · {{ $member->phone }}@endif
                    · {{ __('Bergabung :date', ['date' => $member->created_at->translatedFormat('d M Y')]) }}
                </flux:text>
            </div>
            <div class="flex gap-2">
                @if ($member->trashed())
                    <flux:badge color="red">{{ __('Dihapus') }}</flux:badge>
                @elseif (! $member->is_active)
                    <flux:badge color="amber">{{ __('Nonaktif') }}</flux:badge>
                @else
                    <flux:badge color="green">{{ __('Aktif') }}</flux:badge>
                @endif
                <flux:badge :color="$frequencyColors[$borrowing['frequency']]">
                    {{ \App\Support\MemberActivity::frequencyLabel($borrowing['frequency']) }}
                </flux:badge>
            </div>
        </div>

        <flux:text>
            {{ __('Periode: :from sampai :to', ['from' => $analytics->from->translatedFormat('d M Y'), 'to' => $analytics->to->translatedFormat('d M Y')]) }}
        </flux:text>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <flux:card>
                <flux:text>{{ __('Peminjaman pada periode') }}</flux:text>
                <flux:heading size="xl">{{ $borrowing['in_period'] }}</flux:heading>
            </flux:card>
            <flux:card>
                <flux:text>{{ __('Total peminjaman') }}</flux:text>
                <flux:heading size="xl">{{ $borrowing['total'] }}</flux:heading>
                <flux:text size="sm">{{ __(':count pengajuan', ['count' => $borrowing['requests']]) }}</flux:text>
            </flux:card>
            <flux:card>
                <flux:text>{{ __('Terakhir meminjam') }}</flux:text>
                @if ($borrowing['last_borrowed_at'])
                    <flux:heading size="xl">{{ $borrowing['last_borrowed_at']->translatedFormat('d M Y') }}</flux:heading>
                    <flux:text size="sm">{{ $borrowing['last_borrowed_at']->diffForHumans() }}</flux:text>
                @else
                    <flux:heading size="xl">—</flux:heading>
                    <flux:text size="sm">{{ __('Belum pernah meminjam') }}</flux:text>
                @endif
            </flux:card>
            <flux:card>
                <flux:text>{{ __('Denda belum lunas') }}</flux:text>
                <flux:heading size="xl" class="{{ $fines['unpaid'] > 0 ? 'text-red-600 dark:text-red-400' : '' }}">
                    {{ \App\Models\BookBatch::formatRupiah($fines['unpaid']) }}
                </flux:heading>
                <flux:text size="sm">{{ __('Sudah dibayar: :amount', ['amount' => \App\Models\BookBatch::formatRupiah($fines['paid'])]) }}</flux:text>
            </flux:card>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <flux:card>
                <flux:heading>{{ __('Peminjaman per bulan') }}</flux:heading>
                <flux:text size="sm">{{ __('12 bulan terakhir, tidak terpengaruh rentang periode.') }}</flux:text>
                <div class="mt-3 flex flex-col gap-1">
                    @foreach ($monthly as $month)
                        <div class="flex items-center gap-2 text-sm">
                            <div class="w-20 shrink-0 text-zinc-500">{{ $month['label'] }}</div>
                            <div class="h-4 flex-1 rounded bg-zinc-100 dark:bg-zinc-800">
                                <div class="h-4 rounded bg-blue-500" style="width: {{ $month['count'] / $max * 100 }}%"></div>
                            </div>
                            <div class="w-6 text-right">{{ $month['count'] }}</div>
                        </div>
                    @endforeach
                </div>
            </flux:card>

            <div class="flex flex-col gap-6">
                <flux:card>
                    <flux:heading>{{ __('Aktivitas') }}</flux:heading>
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                        <dt class="text-zinc-500">{{ __('Login pada periode') }}</dt>
                        <dd>{{ $activity['logins'] }}</dd>
                        <dt class="text-zinc-500">{{ __('Login terakhir') }}</dt>
                        <dd>{{ $activity['last_login_at']?->translatedFormat('d M Y, H:i') ?? '—' }}</dd>
                        <dt class="text-zinc-500">{{ __('Membaca pada periode') }}</dt>
                        <dd>{{ $activity['reads'] }}</dd>
                        <dt class="text-zinc-500">{{ __('Terakhir membaca') }}</dt>
                        <dd>{{ $activity['last_read_at']?->translatedFormat('d M Y, H:i') ?? '—' }}</dd>
                        <dt class="text-zinc-500">{{ __('Pertama kali meminjam') }}</dt>
                        <dd>{{ $borrowing['first_borrowed_at']?->translatedFormat('d M Y') ?? '—' }}</dd>
                    </dl>
                </flux:card>

                <flux:card>
                    <flux:heading>{{ __('Kategori favorit') }}</flux:heading>
                    <ul class="mt-3 flex flex-col gap-1 text-sm">
                        @forelse ($categories as $category)
                            <li class="flex justify-between"><span>{{ $category['name'] }}</span><span class="text-zinc-500">{{ $category['total'] }}</span></li>
                        @empty
                            <li class="text-zinc-500">{{ __('Belum ada peminjaman.') }}</li>
                        @endforelse
                    </ul>
                </flux:card>
            </div>
        </div>

        <flux:card>
            <flux:heading>{{ __('Riwayat peminjaman') }}</flux:heading>
            <div class="mt-3 overflow-x-auto">
                <table data-datatable data-paging="true" data-page-length="15" data-searching="true" class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Buku') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Diajukan') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Status') }}</th>
                            <th class="py-2 font-medium">{{ __('Denda') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($loans as $loan)
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                <td class="py-2 pr-3">
                                    {{ $loan->book->title }}
                                    @if ($loan->bookItem)
                                        <br><span class="font-mono text-zinc-500">{{ $loan->bookItem->code }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap py-2 pr-3" data-order="{{ $loan->requested_at?->timestamp ?? 0 }}">{{ $loan->requested_at?->translatedFormat('d M Y, H:i') ?? '—' }}</td>
                                <td class="py-2 pr-3">
                                    {{ ucfirst($loan->status) }}
                                    @include('manage.loans._stage', ['loan' => $loan])
                                </td>
                                <td class="py-2" data-order="{{ $loan->totalFine() }}">@include('user.loans.fine', ['loan' => $loan])</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-zinc-500">{{ __('Anggota ini belum pernah mengajukan peminjaman.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
    </div>
    @include('partials.datatables')
</x-layouts::app>
