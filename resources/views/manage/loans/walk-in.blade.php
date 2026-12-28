<x-layouts::app :title="__('Peminjaman Langsung')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Peminjaman Langsung') }}</flux:heading>

        @include('partials.flash')

        <flux:callout icon="information-circle">
            <flux:callout.text>
                {{ __('Untuk anggota yang datang tanpa gadget. Peminjaman langsung aktif dan buku fisik dianggap diserahkan saat ini juga. Aturan yang sama berlaku: batas pinjaman sesuai jenis anggota dan tidak boleh ada denda belum lunas.') }}
            </flux:callout.text>
        </flux:callout>

        <form method="POST" action="{{ route('manage.walk-in.store') }}" class="flex max-w-xl flex-col gap-4">
            @csrf

            <div>
                <flux:input name="member_code" id="member_code" label="{{ __('Pindai kartu anggota') }}" :value="old('member_code')" autocomplete="off" icon="qr-code" />
                <x-scan-button field="member_code" class="mt-2" />
            </div>

            <flux:select name="user_id" id="user_id" label="{{ __('Atau pilih peminjam') }}">
                <flux:select.option value="">{{ __('Pilih peminjam') }}</flux:select.option>
                @foreach ($members as $member)
                    <flux:select.option value="{{ $member->id }}" :selected="(int) old('user_id') === $member->id">
                        {{ $member->name }} ({{ $member->email }})
                    </flux:select.option>
                @endforeach
            </flux:select>

            <div>
                <flux:input name="item_code" id="item_code" label="{{ __('Kode eksemplar') }}" placeholder="BK-00001-01"
                            :value="old('item_code')" autocomplete="off" required class="font-mono uppercase" icon="qr-code" />
                <x-scan-button field="item_code" class="mt-2" data-scan-submit />
                <flux:text class="mt-2">{{ __('Pindai barcode pada buku yang dibawa anggota, lalu tekan Enter. Kode ini yang dicatat sebagai eksemplar pinjaman, supaya cocok saat pengembalian.') }}</flux:text>
            </div>

            <flux:select name="duration_days" label="{{ __('Lama pinjam') }}" required>
                @foreach ([3, 7, 14] as $days)
                    <flux:select.option value="{{ $days }}" :selected="(int) old('duration_days', 7) === $days">
                        {{ __(':days hari', ['days' => $days]) }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            @if ($errors->any())
                <flux:callout variant="danger" icon="exclamation-triangle">
                    <flux:callout.text>{{ $errors->first() }}</flux:callout.text>
                </flux:callout>
            @endif

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary">{{ __('Simpan peminjaman') }}</flux:button>
                <flux:button :href="route('manage.loans.index')">{{ __('Batal') }}</flux:button>
            </div>
        </form>
    </div>

    <script>
        // Pemindai mengirim Enter di akhir kode. Kalau peminjam belum dipilih, pindah ke pilihan peminjam
        // dan jangan kirim form dulu.
        document.getElementById('item_code')?.addEventListener('keydown', (event) => {
            const member = document.getElementById('user_id');

            if (event.key === 'Enter' && member && ! member.value && ! document.getElementById('member_code').value) {
                event.preventDefault();
                member.focus();
            }
        });

        document.getElementById('member_code')?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                document.getElementById('item_code').focus();
            }
        });

        document.getElementById('member_code')?.focus();
    </script>
</x-layouts::app>
