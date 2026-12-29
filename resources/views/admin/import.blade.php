<x-layouts::app :title="__('Impor Data')">
    <div class="flex w-full max-w-xl flex-col gap-4">
        <flux:heading size="xl" level="1">{{ __('Impor Data') }}</flux:heading>

        @include('partials.flash')

        @if ($errors->any())
            <flux:callout variant="danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </flux:callout>
        @endif

        <form method="POST" action="{{ route('admin.import.store') }}" enctype="multipart/form-data" class="flex flex-col gap-4">
            @csrf
            <flux:select name="type" :label="__('Jenis data')">
                <flux:select.option value="buku">{{ __('Buku fisik') }}</flux:select.option>
                <flux:select.option value="siswa">{{ __('Siswa') }}</flux:select.option>
            </flux:select>
            <flux:input type="file" name="file" accept=".xlsx,.csv" :label="__('Berkas Excel atau CSV (maksimal 500 baris)')" required />
            <flux:button type="submit" variant="primary">{{ __('Impor') }}</flux:button>
        </form>

        <div class="flex gap-2">
            <flux:button size="sm" :href="route('admin.import.template', 'buku')">{{ __('Unduh template buku') }}</flux:button>
            <flux:button size="sm" :href="route('admin.import.template', 'siswa')">{{ __('Unduh template siswa') }}</flux:button>
        </div>
    </div>
</x-layouts::app>
