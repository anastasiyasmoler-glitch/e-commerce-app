Order shipped

Your order
@if(! empty($payload['order_id']))
#{{ $payload['order_id'] }}
@endif
is on its way.

@include('emails.partials.order-total-plain')