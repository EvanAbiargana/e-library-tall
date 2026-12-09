<form method="POST" action="{{ $action }}" class="flex max-w-md flex-col gap-4">
    @csrf
    @isset($category) @method('PUT') @endisset
    <flux:input name="name" label="{{ __('Nama kategori') }}" :value="old('name', $category->name ?? '')" required />
    @error('name') <flux:text class="text-red-500">{{ $message }}</flux:text> @enderror
    <div class="flex gap-2">
        <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
        <flux:button :href="route('admin.categories.index')">{{ __('Batal') }}</flux:button>
    </div>
</form>