Order delivered

Your order@if(! empty($payload['order_id'])) #{{ $payload['order_id'] }}@endif has been delivered.

@include('emails.partials.order-total-plain')

Thank you for shopping with us.