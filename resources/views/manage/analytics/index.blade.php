<x-layouts::app :title="__('Analitik')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('Analitik Peminjaman') }}</flux:heading>
                <flux:text>
                    {{ $analytics->from->translatedFormat('d M Y') }} – {{ $analytics->to->translatedFormat('d M Y') }}
                    ({{ $analytics->days() }} {{ __('hari') }}, {{ __('berdasarkan tanggal pengajuan') }})
                </flux:text>
            </div>

            <div class="flex gap-2">
                <flux:button icon="table-cells" :href="route('manage.analytics.excel', request()->query())">Excel</flux:button>
                <flux:button icon="document-arrow-down" :href="route('manage.analytics.pdf', request()->query())">PDF</flux:button>
            </div>
        </div>

        <form method="GET" action="{{ route('manage.analytics.index') }}" class="flex flex-wrap items-end gap-2">
            <div class="w-full sm:w-48">
                <flux:select name="period" label="{{ __('Periode') }}">
                    @foreach (['7' => __('7 hari terakhir'), '30' => __('30 hari terakhir'), '90' => __('90 hari terakhir'), 'custom' => __('Kustom')] as $value => $label)
                        <flux:select.option value="{{ $value }}" :selected="$period === (string) $value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="w-full sm:w-44">
                <flux:input type="date" name="from" label="{{ __('Dari (kustom)') }}" :value="request('from')" />
            </div>
            <div class="w-full sm:w-44">
                <flux:input type="date" name="to" label="{{ __('Sampai (kustom)') }}" :value="request('to')" />
            </div>
            <flux:button type="submit" variant="primary">{{ __('Terapkan') }}</flux:button>
        </form>

        @if ($errors->any())
            <flux:callout variant="danger" icon="exclamation-triangle">
                <flux:callout.text>{{ $errors->first() }}</flux:callout.text>
            </flux:callout>
        @endif

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card label="{{ __('Total pengajuan') }}" :value="$summary['total']">
                <flux:icon.banknotes class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Anggota yang mengajukan') }}" :value="$summary['borrowers']">
                <flux:icon.users class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Disetujui') }}" :value="$summary['approved']">
                <flux:icon.check-circle class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Peminjaman terlaksana') }}" :value="$summary['borrowed']">
                <flux:icon.book-open class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Ditolak') }}" :value="$summary['rejected']">
                <flux:icon.x-circle class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Dibatalkan anggota') }}" :value="$summary['cancelled']">
                <flux:icon.archive-box class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Masih menunggu') }}" :value="$summary['pending']">
                <flux:icon.clock class="size-6" />
            </x-stat-card>

            <x-stat-text label="{{ __('Tingkat persetujuan') }}"
                         :value="$summary['approval_rate'] === null ? '—' : $summary['approval_rate'].'%'">
                <flux:icon.chart-bar class="size-6" />
            </x-stat-text>

            <x-stat-text label="{{ __('Dibanding periode sebelumnya') }}"
                         :value="$change === null ? '—' : ($change > 0 ? '+' : '').$change.'%'"
                         :hint="$previous.' '.__('pengajuan')">
                <flux:icon.arrow-trending-up class="size-6" />
            </x-stat-text>
        </div>

        <flux:card>
            <flux:heading>{{ __('Pengajuan per hari') }}</flux:heading>
            <div class="mt-4 flex h-48 items-end gap-px">
                @foreach ($trend as $day)
                    <div class="flex h-full min-w-0 flex-1 items-end" title="{{ $day['label'] }}: {{ $day['total'] }}">
                        <div class="w-full rounded-t bg-blue-500"
                             style="height: {{ $day['total'] === 0 ? 1 : max(4, round($day['total'] / $trendMax * 100)) }}%"></div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex justify-between text-xs text-zinc-500">
                <span>{{ $trend->first()['label'] }}</span>
                <span>{{ __('Terbanyak dalam sehari') }}: {{ $trendMax }}</span>
                <span>{{ $trend->last()['label'] }}</span>
            </div>
        </flux:card>

        <div class="grid gap-4 lg:grid-cols-3">
            <flux:card>
                <flux:heading>{{ __('Pengajuan per status') }}</flux:heading>
                <ul class="mt-4 flex flex-col gap-3">
                    @foreach (\App\Models\Loan::STATUSES as $status)
                        <li class="flex items-center justify-between">
                            @include('manage.loans._status', ['status' => $status])
                            <span class="font-medium">{{ $summary['by_status'][$status] }}</span>
                        </li>
                    @endforeach
                </ul>
            </flux:card>

            <flux:card class="lg:col-span-2">
                <flux:heading>{{ __('Buku paling banyak diajukan') }}</flux:heading>
                <div class="mt-4 overflow-x-auto">
                    <table data-datatable class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                                <th class="py-2 pr-3 font-medium">#</th>
                                <th class="py-2 pr-3 font-medium">{{ __('Buku') }}</th>
                                <th class="py-2 pr-3 font-medium">{{ __('Kategori') }}</th>
                                <th class="py-2 pr-3 text-right font-medium">{{ __('Diajukan') }}</th>
                                <th class="py-2 text-right font-medium">{{ __('Disetujui') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($popularBooks as $book)
                                <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                    <td class="py-2 pr-3">{{ $loop->iteration }}</td>
                                    <td class="py-2 pr-3">
                                        <div class="font-medium">{{ $book->title }}</div>
                                        <flux:text size="sm">{{ $book->author }}</flux:text>
                                    </td>
                                    <td class="py-2 pr-3">{{ $book->category->name }}</td>
                                    <td class="py-2 pr-3 text-right">{{ $book->requests_count }}</td>
                                    <td class="py-2 text-right">{{ $book->approved_count }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-4 text-zinc-500">{{ __('Belum ada peminjaman pada periode ini.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </flux:card>
        </div>
        {{-- Pola peminjaman --}}
        <div>
            <flux:heading size="lg" level="2">{{ __('Pola peminjaman') }}</flux:heading>
            @php($peakDay = max($patterns['weekdays']) > 0 ? array_search(max($patterns['weekdays']), $patterns['weekdays']) : null)
            @php($peakHour = max($patterns['hours']) > 0 ? array_search(max($patterns['hours']), $patterns['hours']) : null)
            <flux:text>
                {{ __('Hari tersibuk') }}: {{ $peakDay ? $weekdayNames[$peakDay] : '—' }} ·
                {{ __('Jam tersibuk') }}: {{ $peakHour !== null ? sprintf('%02d:00', $peakHour) : '—' }}
            </flux:text>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <flux:card>
                <flux:heading>{{ __('Per kategori') }}</flux:heading>
                @php($categoryMax = max(1, (int) $categories->max('requests_count')))
                <ul class="mt-4 flex flex-col gap-3">
                    @forelse ($categories as $category)
                        <li>
                            <div class="flex items-center justify-between text-sm">
                                <span class="truncate">{{ $category->name }}</span>
                                <span class="font-medium">{{ $category->requests_count }}
                                    <span class="text-zinc-500">({{ $category->approved_count }} {{ __('disetujui') }})</span>
                                </span>
                            </div>
                            <div class="mt-1 h-2 w-full rounded bg-zinc-100 dark:bg-zinc-700">
                                <div class="h-2 rounded bg-blue-500" style="width: {{ round($category->requests_count / $categoryMax * 100) }}%"></div>
                            </div>
                        </li>
                    @empty
                        <li><flux:text>{{ __('Belum ada pengajuan pada periode ini.') }}</flux:text></li>
                    @endforelse
                </ul>
            </flux:card>

            <flux:card>
                <flux:heading>{{ __('Per hari dalam seminggu') }}</flux:heading>
                @php($weekdayMax = max(1, max($patterns['weekdays'])))
                <ul class="mt-4 flex flex-col gap-3">
                    @foreach ($patterns['weekdays'] as $day => $total)
                        <li>
                            <div class="flex items-center justify-between text-sm">
                                <span>{{ $weekdayNames[$day] }}</span>
                                <span class="font-medium">{{ $total }}</span>
                            </div>
                            <div class="mt-1 h-2 w-full rounded bg-zinc-100 dark:bg-zinc-700">
                                <div class="h-2 rounded bg-blue-500" style="width: {{ round($total / $weekdayMax * 100) }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </flux:card>

            <flux:card>
                <flux:heading>{{ __('Per jam') }}</flux:heading>
                @php($hourMax = max(1, max($patterns['hours'])))
                <div class="mt-4 flex h-40 items-end gap-px">
                    @foreach ($patterns['hours'] as $hour => $total)
                        <div class="flex h-full min-w-0 flex-1 items-end" title="{{ sprintf('%02d:00', $hour) }}: {{ $total }}">
                            <div class="w-full rounded-t bg-blue-500"
                                 style="height: {{ $total === 0 ? 1 : max(4, round($total / $hourMax * 100)) }}%"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex justify-between text-xs text-zinc-500">
                    <span>00</span><span>06</span><span>12</span><span>18</span><span>23</span>
                </div>
            </flux:card>
        </div>

        {{-- Kualitas layanan --}}
        <div>
            <flux:heading size="lg" level="2">{{ __('Kualitas layanan') }}</flux:heading>
            <flux:text>{{ __('Seberapa cepat pengajuan diproses dan berapa banyak yang sudah berakhir.') }}</flux:text>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-text label="{{ __('Waktu persetujuan (median)') }}"
                         :value="\App\Support\LoanAnalytics::formatMinutes($service['approval_median_minutes'])">
                <flux:icon.clock class="size-6" />
            </x-stat-text>
            <x-stat-text label="{{ __('Waktu persetujuan (rata-rata)') }}"
                         :value="\App\Support\LoanAnalytics::formatMinutes($service['approval_average_minutes'])">
                <flux:icon.clock class="size-6" />
            </x-stat-text>
            <x-stat-text label="{{ __('Antrean tertua saat ini') }}"
                         :value="$service['oldest_pending'] ? $service['oldest_pending']->diffForHumans() : '—'"
                         :hint="__('Pengajuan menunggu yang paling lama')">
                <flux:icon.queue-list class="size-6" />
            </x-stat-text>
            <x-stat-text label="{{ __('Peminjaman yang sudah berakhir') }}"
                         :value="$service['finished_rate'] === null ? '—' : $service['finished_rate'].'%'"
                         :hint="__('Dari yang disetujui pada periode ini')">
                <flux:icon.archive-box class="size-6" />
            </x-stat-text>
        </div>

        <flux:card>
            <flux:heading>{{ __('Durasi pinjam yang dipilih petugas') }}</flux:heading>
            <ul class="mt-4 flex flex-wrap gap-3">
                @forelse ($service['durations'] as $days => $total)
                    <li><flux:badge>{{ $days }} {{ __('hari') }}: {{ $total }}</flux:badge></li>
                @empty
                    <li><flux:text>{{ __('Belum ada peminjaman yang disetujui pada periode ini.') }}</flux:text></li>
                @endforelse
            </ul>
        </flux:card>

        {{-- Pemakaian eksemplar --}}
        <div>
            <flux:heading size="lg" level="2">{{ __('Pemakaian eksemplar') }}</flux:heading>
            <flux:text>{{ __('Jumlah eksemplar dihitung saat ini; pemakaian periode memakai jumlah itu sebagai kapasitas.') }}</flux:text>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <x-stat-card label="{{ __('Eksemplar layak pinjam') }}" :value="$stock['usable']">
                <flux:icon.book-open class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Sedang dipinjam') }}" :value="$stock['on_loan']">
                <flux:icon.bookmark class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Masih bebas') }}" :value="$stock['free']">
                <flux:icon.check-circle class="size-6" />
            </x-stat-card>
            <x-stat-text label="{{ __('Terpakai saat ini') }}"
                         :value="$stock['in_use_rate'] === null ? '—' : $stock['in_use_rate'].'%'">
                <flux:icon.chart-bar class="size-6" />
            </x-stat-text>
            <x-stat-text label="{{ __('Pemakaian selama periode') }}"
                         :value="$stock['period_utilization'] === null ? '—' : $stock['period_utilization'].'%'">
                <flux:icon.chart-bar class="size-6" />
            </x-stat-text>
        </div>

        {{-- Kondisi eksemplar --}}
        <flux:card>
            <flux:heading>{{ __('Kondisi eksemplar') }}</flux:heading>
            <flux:text>
                {{ __('Kondisi semua eksemplar saat ini.') }}
                @if ($itemConditions['attention'] > 0)
                    {{ $itemConditions['attention'] }} {{ __('eksemplar rusak ringan atau berat perlu diperiksa.') }}
                @endif
            </flux:text>

            <div class="mt-4 grid gap-6 lg:grid-cols-2">
                @foreach ([
                    __('Kondisi') => ['rows' => $itemConditions['conditions'], 'label' => fn (string $key) => \App\Models\BookItem::conditionLabel($key)],
                    __('Status') => ['rows' => $itemConditions['statuses'], 'label' => fn (string $key) => ucfirst($key)],
                ] as $heading => $group)
                    <table data-datatable class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                                <th class="py-2 pr-3 font-medium">{{ $heading }}</th>
                                <th class="py-2 pr-3 text-right font-medium">{{ __('Jumlah') }}</th>
                                <th class="w-40 py-2 font-medium">{{ __('Persentase') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['rows'] as $key => $row)
                                <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                    <td class="py-2 pr-3">{{ $group['label']($key) }}</td>
                                    <td class="py-2 pr-3 text-right">{{ $row['count'] }}</td>
                                    <td class="py-2" data-order="{{ $row['percent'] ?? -1 }}">
                                        <div class="flex items-center gap-2">
                                            <div class="h-2 flex-1 rounded bg-zinc-100 dark:bg-zinc-700">
                                                <div class="h-2 rounded bg-zinc-500" style="width: {{ $row['percent'] ?? 0 }}%"></div>
                                            </div>
                                            <span class="w-12 text-right text-xs">{{ $row['percent'] === null ? '—' : $row['percent'].'%' }}</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endforeach
            </div>
        </flux:card>

        <flux:card>
            <flux:heading>{{ __('Buku dengan antrean tetapi stok habis') }}</flux:heading>
            <flux:text>{{ __('Pertimbangkan menambah eksemplar untuk buku-buku ini.') }}</flux:text>
            <div class="mt-4 overflow-x-auto">
                <table data-datatable class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Buku') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Eksemplar layak pinjam') }}</th>
                            <th class="py-2 text-right font-medium">{{ __('Menunggu') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($waiting as $book)
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                <td class="py-2 pr-3">
                                    <div class="font-medium">{{ $book->title }}</div>
                                    <flux:text size="sm">{{ $book->author }}</flux:text>
                                </td>
                                <td class="py-2 pr-3 text-right">{{ $book->usable_items_count }}</td>
                                <td class="py-2 text-right">{{ $book->pending_count }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="py-4 text-zinc-500">{{ __('Tidak ada. Semua pengajuan menunggu masih punya eksemplar bebas.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </flux:card>
        {{-- Aktivitas anggota --}}
        <div>
            <flux:heading size="lg" level="2">{{ __('Aktivitas anggota') }}</flux:heading>
            <flux:text>{{ __('Anggota aktif dengan peran anggota. Peminjaman dihitung pada periode yang dipilih, berdasarkan tanggal buku diserahkan.') }}</flux:text>
            <flux:text>{{ __('Meminjam = buku fisik sudah diserahkan atau buku digital sudah disetujui. Pengajuan yang ditolak, dibatalkan, atau tidak diambil tidak dihitung.') }}</flux:text>
            <flux:text>{{ __('Anggota aktif = akun yang belum dinonaktifkan. Aktif pada periode = meminjam atau login pada periode yang dipilih.') }}</flux:text>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <x-stat-card label="{{ __('Anggota aktif') }}" :value="$membership['total']">
                <flux:icon.users class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Anggota baru') }}" :value="$membership['new']">
                <flux:icon.user-plus class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Meminjam pada periode') }}" :value="$membership['borrowers']">
                <flux:icon.book-open class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Tidak meminjam') }}" :value="$membership['not_borrowing']">
                <flux:icon.user-minus class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Belum pernah meminjam') }}" :value="$membership['never_borrowed']">
                <flux:icon.user class="size-6" />
            </x-stat-card>
        </div>

        <div class="grid gap-4 sm:grid-cols-3 xl:grid-cols-6">
            <x-stat-card label="{{ __('Total pengguna') }}" :value="$membership['all_users']">
                <flux:icon.users class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Aktif pada periode') }}" :value="$membership['engaged']">
                <flux:icon.bolt class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Akun dinonaktifkan') }}" :value="$membership['deactivated']">
                <flux:icon.no-symbol class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Rutin meminjam') }}" :value="$frequency['regular']">
                <flux:icon.arrow-path class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Jarang meminjam') }}" :value="$frequency['occasional']">
                <flux:icon.clock class="size-6" />
            </x-stat-card>
            <x-stat-card label="{{ __('Tidak aktif pada periode') }}" :value="$frequency['idle']">
                <flux:icon.user-minus class="size-6" />
            </x-stat-card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <flux:card>
                <flux:heading>{{ __('Peminjam teratas') }}</flux:heading>
                <div class="mt-4 overflow-x-auto">
                    <table data-datatable class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                                <th class="py-2 pr-3 font-medium">#</th>
                                <th class="py-2 pr-3 font-medium">{{ __('Anggota') }}</th>
                                <th class="py-2 pr-3 text-right font-medium">{{ __('Dipinjam') }}</th>
                                <th class="py-2 text-right font-medium">{{ __('Diajukan') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($topBorrowers as $member)
                                <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                    <td class="py-2 pr-3">{{ $loop->iteration }}</td>
                                    <td class="py-2 pr-3">
                                        <a class="font-medium underline" href="{{ route('manage.analytics.members.show', ['member' => $member->id] + request()->only(['period', 'from', 'to'])) }}">{{ $member->name }}</a>
                                        <flux:text size="sm">{{ $member->email }}</flux:text>
                                    </td>
                                    <td class="py-2 pr-3 text-right">{{ $member->borrowed_count }}</td>
                                    <td class="py-2 text-right">{{ $member->requests_count }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-4 text-zinc-500">{{ __('Belum ada pengajuan pada periode ini.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </flux:card>

            <flux:card>
                <flux:heading>{{ __('Anggota yang belum pernah meminjam') }}</flux:heading>
                <flux:text>{{ __('Terbaru mendaftar lebih dulu, cocok untuk diajak mulai meminjam.') }}</flux:text>
                <ul class="mt-4 flex flex-col gap-3">
                    @forelse ($neverBorrowed as $member)
                        <li class="flex items-center justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                <a class="truncate font-medium underline" href="{{ route('manage.analytics.members.show', ['member' => $member->id] + request()->only(['period', 'from', 'to'])) }}">{{ $member->name }}</a>
                                <flux:text size="sm">{{ $member->email }}</flux:text>
                            </div>
                            <span class="shrink-0 text-zinc-500">{{ $member->created_at?->diffForHumans() }}</span>
                        </li>
                    @empty
                        <li><flux:text>{{ __('Semua anggota aktif pernah meminjam.') }}</flux:text></li>
                    @endforelse
                </ul>
            </flux:card>
        </div>

        @php($frequencyColors = ['regular' => 'green', 'occasional' => 'blue', 'idle' => 'amber', 'never' => 'zinc'])

        <flux:card>
            <flux:heading>{{ __('Riwayat peminjaman anggota') }}</flux:heading>
            <flux:text>{{ __('Yang paling lama tidak meminjam tampil lebih dulu. Rutin = minimal :n peminjaman pada periode.', ['n' => \App\Support\MemberActivity::REGULAR_MIN_BORROWS]) }}</flux:text>
            <div class="mt-4 overflow-x-auto">
                <table data-datatable class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                            <th class="py-2 pr-3 font-medium">{{ __('Anggota') }}</th>
                            <th class="py-2 pr-3 font-medium">{{ __('Terakhir meminjam') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Pada periode') }}</th>
                            <th class="py-2 pr-3 text-right font-medium">{{ __('Total') }}</th>
                            <th class="py-2 font-medium">{{ __('Frekuensi') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($memberHistory->take(20) as $row)
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                <td class="py-2 pr-3">
                                    <a class="font-medium underline" href="{{ route('manage.analytics.members.show', ['member' => $row['user']->id] + request()->only(['period', 'from', 'to'])) }}">{{ $row['user']->name }}</a>
                                    <flux:text size="sm">{{ $row['user']->email }}</flux:text>
                                </td>
                                <td class="py-2 pr-3" data-order="{{ $row['last_borrowed_at']?->timestamp ?? 0 }}">
                                    @if ($row['last_borrowed_at'])
                                        <div>{{ $row['last_borrowed_at']->translatedFormat('d M Y') }}</div>
                                        <flux:text size="sm">{{ $row['last_borrowed_at']->diffForHumans() }}</flux:text>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="py-2 pr-3 text-right">{{ $row['borrowed'] }}</td>
                                <td class="py-2 pr-3 text-right">{{ $row['total'] }}</td>
                                <td class="py-2">
                                    <flux:badge :color="$frequencyColors[$row['frequency']]">
                                        {{ \App\Support\MemberActivity::frequencyLabel($row['frequency']) }}
                                    </flux:badge>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-zinc-500">{{ __('Belum ada anggota aktif.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($memberHistory->count() > 20)
                <flux:text size="sm" class="mt-3">
                    {{ __('Menampilkan 20 dari :total anggota. Daftar lengkap ada di file Excel dan PDF.', ['total' => $memberHistory->count()]) }}
                </flux:text>
            @endif
        </flux:card>

        @if ($isAdmin)
            <div>
                <flux:heading size="lg" level="2">{{ __('Login dan membaca') }}</flux:heading>
                <flux:text>{{ __('Hanya terlihat oleh admin.') }}</flux:text>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <x-stat-card label="{{ __('Total login') }}" :value="$logins['total']">
                    <flux:icon.arrow-right-end-on-rectangle class="size-6" />
                </x-stat-card>
                <x-stat-card label="{{ __('Pengguna yang login') }}" :value="$logins['users']">
                    <flux:icon.users class="size-6" />
                </x-stat-card>
                <x-stat-card label="{{ __('Anggota aktif tanpa login') }}" :value="$logins['inactive_members']">
                    <flux:icon.user-minus class="size-6" />
                </x-stat-card>
                <x-stat-card label="{{ __('Sesi membaca') }}" :value="$reading['sessions']">
                    <flux:icon.book-open class="size-6" />
                </x-stat-card>
                <x-stat-card label="{{ __('Pembaca unik') }}" :value="$reading['readers']">
                    <flux:icon.eye class="size-6" />
                </x-stat-card>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <flux:card>
                    <flux:heading>{{ __('Buku paling banyak dibaca') }}</flux:heading>
                    <div class="mt-4 overflow-x-auto">
                        <table data-datatable class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                                    <th class="py-2 pr-3 font-medium">{{ __('Buku') }}</th>
                                    <th class="py-2 pr-3 text-right font-medium">{{ __('Dibuka') }}</th>
                                    <th class="py-2 text-right font-medium">{{ __('Pembaca') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($topBooksRead as $row)
                                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                        <td class="py-2 pr-3">
                                            <div class="font-medium">{{ $row['book']->title }}</div>
                                            <flux:text size="sm">{{ $row['book']->author }}</flux:text>
                                        </td>
                                        <td class="py-2 pr-3 text-right">{{ $row['reads'] }}</td>
                                        <td class="py-2 text-right">{{ $row['readers'] }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="py-4 text-zinc-500">{{ __('Belum ada yang membaca pada periode ini.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </flux:card>

                <flux:card>
                    <flux:heading>{{ __('Pembaca teratas') }}</flux:heading>
                    <div class="mt-4 overflow-x-auto">
                        <table data-datatable class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-zinc-200 text-zinc-500 dark:border-zinc-700">
                                    <th class="py-2 pr-3 font-medium">{{ __('Anggota') }}</th>
                                    <th class="py-2 pr-3 text-right font-medium">{{ __('Sesi') }}</th>
                                    <th class="py-2 text-right font-medium">{{ __('Buku berbeda') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($topReaders as $row)
                                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                        <td class="py-2 pr-3">
                                            <a class="font-medium underline" href="{{ route('manage.analytics.members.show', ['member' => $row['user']->id] + request()->only(['period', 'from', 'to'])) }}">{{ $row['user']->name }}</a>
                                            <flux:text size="sm">{{ $row['user']->email }}</flux:text>
                                        </td>
                                        <td class="py-2 pr-3 text-right">{{ $row['reads'] }}</td>
                                        <td class="py-2 text-right">{{ $row['books'] }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="py-4 text-zinc-500">{{ __('Belum ada yang membaca pada periode ini.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </flux:card>
            </div>
        @endif
    </div>
    @include('partials.datatables')
</x-layouts::app>
