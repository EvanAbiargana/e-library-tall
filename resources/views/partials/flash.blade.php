@if (session('success'))
    <flux:callout variant="success" icon="check-circle" heading="{{ session('success') }}" />
@endif
@if (session('error'))
    <flux:callout variant="danger" icon="exclamation-triangle" heading="{{ session('error') }}" />
@endif