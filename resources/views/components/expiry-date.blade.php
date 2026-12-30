@props(['batch'])
@if ($batch->expiry_date)
    <span class="whitespace-nowrap">{{ $batch->expiry_date->format('d M Y') }}</span>
    @if ($warning = $batch->expiryWarning())
        <p @class(['text-xs font-medium whitespace-nowrap', 'text-danger' => $batch->isPastExpiry(), 'text-warning' => ! $batch->isPastExpiry()])>{{ $warning }}</p>
    @endif
@else
    –
@endif
