<x-layouts::app :title="__('Notifikasi')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 rounded-xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">{{ __('Notifikasi') }}</flux:heading>
            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <flux:button type="submit" icon="check">{{ __('Tandai semua dibaca') }}</flux:button>
                </form>
            @endif
        </div>

        @include('partials.flash')

        <div class="flex max-w-3xl flex-col gap-3">
            @forelse ($notifications as $notification)
                @php($data = $notification->data)
                <flux:card class="{{ $notification->read_at ? '' : 'border-amber-400 dark:border-amber-500' }}">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <flux:heading>{{ \App\Notifications\LoanReminder::subject($data) }}</flux:heading>
                                @unless ($notification->read_at)
                                    <flux:badge size="sm" color="amber">{{ __('Baru') }}</flux:badge>
                                @endunless
                            </div>
                            <flux:text class="mt-1">{{ \App\Notifications\LoanReminder::message($data) }}</flux:text>
                            <flux:text class="mt-1 text-xs">{{ $notification->created_at?->diffForHumans() }}</flux:text>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <flux:button size="xs" :href="route('my-loans.index')">{{ __('Lihat pinjaman') }}</flux:button>
                            @unless ($notification->read_at)
                                <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                    @csrf
                                    <flux:button type="submit" size="xs" icon="check">{{ __('Tandai dibaca') }}</flux:button>
                                </form>
                            @endunless
                        </div>
                    </div>
                </flux:card>
            @empty
                <flux:card><flux:text>{{ __('Belum ada notifikasi.') }}</flux:text></flux:card>
            @endforelse
        </div>

        <div>{{ $notifications->links() }}</div>
    </div>
</x-layouts::app>
