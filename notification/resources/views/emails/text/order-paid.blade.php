Payment received

We received your payment
@if(! empty($payload['order_id']))
for order #{{ $payload['order_id'] }}
@endif
.

@include('emails.partials.order-total-plain')