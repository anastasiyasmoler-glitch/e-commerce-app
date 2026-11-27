<p>We could not complete payment@if(! empty($payload['order_id'])) for order {{ $payload['order_id'] }}@endif.</p>
@if(! empty($payload['reason']))
<p>Reason: {{ $payload['reason'] }}</p>
@endif
<p>You can try again from your order details page.</p>