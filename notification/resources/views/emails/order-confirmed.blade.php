@extends('emails.layout')

@section('content')
    <h1 style="font-size: 1.25rem; margin: 0 0 0.75rem;">Order confirmed</h1>
    <p>
        Your order
        @if(! empty($payload['order_id']))
            <strong>#{{ $payload['order_id'] }}</strong>
        @endif
        is confirmed.
    </p>
    @include('emails.partials.order-total')
    <p>We will email you when it ships.</p>
@endsection