<p>Your order@if(! empty($payload['order_id'])) {{ $payload['order_id'] }}@endif was cancelled.</p>
@if(in_array($payload['reason'] ?? '', ['out_of_stock', 'insufficient_stock'], true))
    <p>The item is out of stock.</p>
@elseif(! empty($payload['reason']))
    <p>{{ $payload['reason'] }}</p>
@endif
