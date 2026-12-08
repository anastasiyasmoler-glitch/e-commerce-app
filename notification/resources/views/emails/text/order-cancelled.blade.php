Order cancelled

Your order
@if(! empty($payload['order_id']))
 #{{ $payload['order_id'] }}
@endif
 was cancelled.

@include('emails.partials.cancellation-reason-plain')

@include('emails.partials.order-total-plain')