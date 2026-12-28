@php($isSelf = isset($user) && $user->is(auth()->user()))

<form method="POST" action="{{ $action }}" class="flex max-w-xl flex-col gap-4">
    @csrf
    @isset($user)
        @method('PUT')
    @endisset

    <flux:input name="name" label="{{ __('Nama') }}" :value="old('name', $user->name ?? '')" required />
    <flux:input name="email" type="email" label="Email" :value="old('email', $user->email ?? '')" required />

    @if ($isSelf)
        {{-- Akun sendiri: role dan status dikunci --}}
        <input type="hidden" name="role" value="{{ $user->role }}">
        <input type="hidden" name="is_active" value="1">
        <flux:callout icon="information-circle" variant="secondary">
            <flux:callout.text>{{ __('Role dan status akun Anda sendiri tidak bisa diubah.') }}</flux:callout.text>
        </flux:callout>
    @else
        <flux:select name="role" label="{{ __('Role') }}">
            @foreach (['user' => 'User', 'petugas' => 'Petugas', 'admin' => 'Admin'] as $value => $label)
                <flux:select.option value="{{ $value }}" :selected="old('role', $user->role ?? 'user') === $value">
                    {{ $label }}
                </flux:select.option>
            @endforeach
        </flux:select>
    @endif

    <flux:input name="member_no" label="{{ __('NIS / NIP') }}" :value="old('member_no', $user->member_no ?? '')" />
    <flux:input name="class_name" label="{{ __('Kelas') }}" :value="old('class_name', $user->class_name ?? '')" />
    <flux:select name="member_type" label="{{ __('Jenis anggota') }}">
        @foreach (['siswa' => __('Siswa'), 'guru' => __('Guru')] as $value => $label)
            <flux:select.option value="{{ $value }}" :selected="old('member_type', $user->member_type ?? 'siswa') === $value">{{ $label }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:input name="phone" type="tel" label="{{ __('Telepon') }}" :value="old('phone', $user->phone ?? '')" required />
    <flux:textarea name="address" label="{{ __('Alamat') }}" rows="2" required>{{ old('address', $user->address ?? '') }}</flux:textarea>

    <flux:input name="password" type="password" label="{{ __('Password') }}"
                :description="isset($user) ? __('Kosongkan jika tidak ingin mengubah password.') : null"
                :required="! isset($user)" />
    <flux:input name="password_confirmation" type="password" label="{{ __('Konfirmasi password') }}" :required="! isset($user)" />

    @unless ($isSelf)
        <input type="hidden" name="is_active" value="0">
        <flux:checkbox name="is_active" value="1" label="{{ __('Akun aktif') }}"
                       :checked="(bool) old('is_active', isset($user) ? $user->is_active : true)" />
    @endunless

    <div class="flex gap-2">
        <flux:button type="submit" variant="primary">{{ __('Simpan') }}</flux:button>
        <flux:button :href="route('admin.users.index')">{{ __('Batal') }}</flux:button>
    </div>
</form>