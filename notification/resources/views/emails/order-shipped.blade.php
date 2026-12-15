@extends('emails.layout')

@section('content')
    <h1 style="font-size: 1.25rem; margin: 0 0 0.75rem;">Order shipped</h1>
    <p>
        Your order
        @if(! empty($payload['order_id']))
            <strong>#{{ $payload['order_id'] }}</strong>
        @endif
        is on its way.
    </p>
    @include('emails.partials.order-total')
@endsection