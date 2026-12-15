@extends('emails.layout')

@section('content')
    <h1 style="font-size: 1.25rem; margin: 0 0 0.75rem;">Payment received</h1>
    <p>
        We received your payment
        @if(! empty($payload['order_id']))
            for order <strong>#{{ $payload['order_id'] }}</strong>
        @endif
        .
    </p>
    @include('emails.partials.order-total')
@endsection