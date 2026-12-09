<flux:dropdown position="bottom" align="end">
    <flux:button size="sm" variant="ghost" icon="language" icon-trailing="chevron-down">
        {{ strtoupper(app()->getLocale()) }}
    </flux:button>

    <flux:menu>
        @foreach (config('app.available_locales') as $code => $label)
            <flux:menu.item :href="route('locale.switch', $code)" :icon="app()->getLocale() === $code ? 'check' : null">
                {{ $label }}
            </flux:menu.item>
        @endforeach
    </flux:menu>
</flux:dropdown>