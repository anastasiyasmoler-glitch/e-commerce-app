@php
    $reason = (string) ($payload['reason'] ?? '');
    $humanReason = match ($reason) {
        'insufficient_stock', 'out_of_stock' => 'The item is no longer available.',
        'stock_reservation_failed' => 'We could not reserve the items in stock.',
        'customer_cancelled' => 'You requested this cancellation.',
        'staff_cancelled' => 'Our team cancelled this order.',
        'saga_timeout' => 'The order expired before payment was completed.',
        default => $reason !== '' ? ucfirst(str_replace('_', ' ', $reason)) : null,
    };
@endphp
@if($humanReason !== null)
    <p>{{ $humanReason }}</p>
@endif