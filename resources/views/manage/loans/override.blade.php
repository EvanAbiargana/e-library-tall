<x-layouts::app :title="__('Override Peminjaman')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Override Peminjaman') }} #{{ $loan->id }}</flux:heading>

        @include('partials.flash')

        <flux:callout icon="exclamation-triangle" variant="warning">
            <flux:callout.text>
                {{ __('Khusus admin. Setiap override dicatat di Log Aktivitas beserta nilai sebelum, nilai sesudah, dan alasannya.') }}
            </flux:callout.text>
        </flux:callout>

        <flux:card class="max-w-xl">
            <dl class="grid grid-cols-[9rem_1fr] gap-y-2 text-sm">
                <dt class="text-zinc-500">{{ __('Peminjam') }}</dt>
                <dd>{{ $loan->user->name }} ({{ $loan->user->email }})</dd>

                <dt class="text-zinc-500">{{ __('Buku') }}</dt>
                <dd>{{ $loan->book->title }}</dd>

                <dt class="text-zinc-500">{{ __('Status saat ini') }}</dt>
                <dd>@include('manage.loans._status', ['status' => $loan->status])</dd>

                <dt class="text-zinc-500">{{ __('Durasi') }}</dt>
                <dd>{{ $loan->duration_days ? $loan->duration_days.' hari' : '—' }}</dd>

                <dt class="text-zinc-500">{{ __('Disetujui oleh') }}</dt>
                <dd>{{ $loan->approver?->name ?? '—' }}</dd>

                <dt class="text-zinc-500">{{ __('Diajukan') }}</dt>
                <dd>{{ $loan->requested_at?->translatedFormat('d M Y, H:i') ?? '—' }}</dd>

                <dt class="text-zinc-500">{{ __('Berakhir') }}</dt>
                <dd>{{ $loan->expires_at?->translatedFormat('d M Y, H:i') ?? '—' }}</dd>
            </dl>
        </flux:card>

        <form method="POST" action="{{ route('admin.loans.override', $loan) }}" class="flex max-w-xl flex-col gap-4">
            @csrf
            @method('PUT')

            <flux:select name="status" label="{{ __('Status baru') }}">
                @foreach (\App\Models\Loan::STATUSES as $status)
                    <flux:select.option value="{{ $status }}" :selected="old('status', $loan->status) === $status">
                        {{ ucfirst($status) }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:input name="duration_days" type="number" min="1" max="365" label="{{ __('Durasi (hari)') }}"
                        description="{{ __('Wajib untuk status Aktif. Diabaikan untuk status lain.') }}"
                        :value="old('duration_days', $loan->duration_days)" />

            <flux:input name="expires_at" type="datetime-local" label="{{ __('Berakhir pada (opsional)') }}"
                        description="{{ __('Kosongkan agar dihitung otomatis: tanggal disetujui + durasi.') }}"
                        :value="old('expires_at')" />

            <flux:textarea name="reason" label="{{ __('Alasan override') }}" rows="3" required
                           placeholder="{{ __('Contoh: Petugas salah memilih durasi, seharusnya 14 hari.') }}">{{ old('reason') }}</flux:textarea>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary">{{ __('Simpan override') }}</flux:button>
                <flux:button :href="route('manage.loans.index')">{{ __('Batal') }}</flux:button>
            </div>
        </form>
    </div>
</x-layouts::app>