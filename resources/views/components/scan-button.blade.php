@props(['field'])

<div {{ $attributes->only('class') }}>
    <flux:button type="button" icon="camera" data-scan="{{ $field }}" {{ $attributes->except('class') }}>
        {{ __('Scan kamera') }}
    </flux:button>
</div>
