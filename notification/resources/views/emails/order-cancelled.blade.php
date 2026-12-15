@extends('emails.layout')

@section('content')
    <h1 style="font-size: 1.25rem; margin: 0 0 0.75rem;">Order cancelled</h1>
    <p>
        Your order
        @if(! empty($payload['order_id']))
            <strong>#{{ $payload['order_id'] }}</strong>
        @endif
        was cancelled.
    </p>
    @include('emails.partials.cancellation-reason')
    @include('emails.partials.order-total')
@endsection