<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $roles = $this->attributes->get('auth_user_roles');

        if (! is_string($roles) || trim($roles) === '') {
            return false;
        }

        $roleList = array_values(array_filter(array_map('trim', explode(',', $roles))));

        return in_array('customer', $roleList, true);
    }

    protected function prepareForValidation(): void
    {
        $header = $this->header('Idempotency-Key');

        if (is_string($header)) {
            $this->merge(['idempotency_key' => trim($header)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxLines = max(1, (int) config('order.limits.max_line_items'));
        $maxQty = max(1, (int) config('order.limits.max_quantity_per_line'));

        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'currency' => ['prohibited'],
            'items' => ['required', 'array', 'min:1', "max:{$maxLines}"],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', "max:{$maxQty}"],
            'shipping_address' => ['sometimes', 'array', 'max:20'],
            'shipping_address.*' => ['string', 'max:255'],
        ];
    }

    public function idempotencyKey(): string
    {
        return (string) $this->validated('idempotency_key');
    }

    public function userId(): int
    {
        return (int) $this->attributes->get('auth_user_id');
    }

    public function userEmail(): string
    {
        return (string) $this->attributes->get('auth_user_email');
    }

    /**
     * @return list<array{product_id: int, quantity: int}>
     */
    public function lineItems(): array
    {
        $items = $this->validated('items');

        return array_values(array_map(
            fn (array $item): array => [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
            ],
            $items,
        ));
    }

    public function requestFingerprint(): string
    {
        $items = $this->lineItems();
        usort($items, fn (array $a, array $b): int => $a['product_id'] <=> $b['product_id']);

        $body = [
            'items' => $items,
            'shipping_address' => $this->validated('shipping_address') ?? null,
        ];

        return hash('sha256', json_encode($body, JSON_THROW_ON_ERROR));
    }
}
