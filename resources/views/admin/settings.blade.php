<x-layouts::app :title="__('Pengaturan')">
    <div class="flex w-full max-w-xl flex-col gap-4">
        <flux:heading size="xl" level="1">{{ __('Pengaturan') }}</flux:heading>

        @include('partials.flash')

        @if ($errors->any())
            <flux:callout variant="danger">{{ $errors->first() }}</flux:callout>
        @endif

        <form method="POST" action="{{ route('admin.settings.update') }}" class="flex flex-col gap-4">
            @csrf
            @method('PUT')

            @foreach ([
                'fine.late_per_day' => __('Denda terlambat per hari (Rp)'),
                'fine.lost' => __('Denda buku hilang tanpa harga beli (Rp)'),
                'fine.damage.rusak_ringan' => __('Denda rusak ringan (Rp)'),
                'fine.damage.rusak_berat' => __('Denda rusak berat (Rp)'),
                'pickup_days' => __('Batas ambil buku (hari buka)'),
                'max_renewals' => __('Maksimal perpanjangan'),
                'max_loans.siswa' => __('Maksimal pinjaman siswa'),
                'max_loans.guru' => __('Maksimal pinjaman guru'),
            ] as $key => $label)
                @php($field = str_replace('.', '_', $key))
                <flux:input type="number" min="0" name="{{ $field }}" :label="$label" :value="old($field, config('library.'.$key))" required />
            @endforeach

            <flux:checkbox name="open_saturday" value="1" :label="__('Perpustakaan buka hari Sabtu')"
                :checked="(bool) config('library.open_saturday')" />

            <flux:textarea name="holidays" rows="6" :label="__('Hari libur (TTTT-BB-HH, satu per baris)')">{{ old('holidays', implode("\n", (array) config('library.holidays'))) }}</flux:textarea>

            <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
        </form>
    </div>
</x-layouts::app>
