@extends('emails.layout')

@section('content')
    <h1 style="font-size: 1.25rem; margin: 0 0 0.75rem;">Payment could not be completed</h1>
    <p>
        We could not complete payment
        @if(! empty($payload['order_id']))
            for order <strong>#{{ $payload['order_id'] }}</strong>
        @endif
        .
    </p>
    @include('emails.partials.order-total')
    @if(! empty($payload['reason']))
        <p>{{ ucfirst(str_replace('_', ' ', (string) $payload['reason'])) }}</p>
    @endif
    <p>You can try again from your order details page.</p>
@endsection