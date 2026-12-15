Payment could not be completed

We could not complete payment
@if(! empty($payload['order_id']))
for order #{{ $payload['order_id'] }}
@endif
.

@include('emails.partials.order-total-plain')
@if(! empty($payload['reason']))
{{ ucfirst(str_replace('_', ' ', (string) $payload['reason'])) }}
@endif

You can try again from your order details page.