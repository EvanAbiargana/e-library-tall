<x-layouts::app :title="__('Edit User')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <flux:heading size="xl" level="1">{{ __('Edit User') }}</flux:heading>

        @include('partials.flash')

        @include('admin.users._form', [
            'action' => route('admin.users.update', $user),
            'user' => $user,
        ])
    </div>
</x-layouts::app>