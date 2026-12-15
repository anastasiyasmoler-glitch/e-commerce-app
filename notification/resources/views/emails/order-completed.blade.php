@extends('emails.layout')

@section('content')
    <h1 style="font-size: 1.25rem; margin: 0 0 0.75rem;">Order delivered</h1>
    <p>
        Your order
        @if(! empty($payload['order_id']))
            <strong>#{{ $payload['order_id'] }}</strong>
        @endif
        has been delivered.
    </p>
    @include('emails.partials.order-total')
    <p>Thank you for shopping with us.</p>
@endsection