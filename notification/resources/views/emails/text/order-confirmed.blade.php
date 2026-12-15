Order confirmed

Your order
@if(! empty($payload['order_id']))
#{{ $payload['order_id'] }}
@endif
is confirmed.

@include('emails.partials.order-total-plain')

We will email you when it ships.