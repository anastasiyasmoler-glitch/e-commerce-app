@if(isset($payload['total_cents'], $payload['currency']))
    @php
        $formatted = number_format(((int) $payload['total_cents']) / 100, 2);
        $currency = strtoupper((string) $payload['currency']);
    @endphp
    <p>Order total: <strong>{{ $formatted }} {{ $currency }}</strong></p>
@endif