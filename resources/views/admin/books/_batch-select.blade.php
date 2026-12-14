<flux:select name="batch_id" label="{{ __('Batch pembelian') }}">
    <flux:select.option value="">{{ __('Tanpa batch') }}</flux:select.option>
    @foreach ($batches as $batch)
        <flux:select.option value="{{ $batch->id }}"
            :selected="(int) old('batch_id', $batches->first()?->id) === $batch->id">
            {{ $batch->code }} · {{ $batch->purchased_at->format('d/m/Y') }}
        </flux:select.option>
    @endforeach
</flux:select>
