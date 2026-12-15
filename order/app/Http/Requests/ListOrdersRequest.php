<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\OrderStatus;
use App\Http\Concerns\ResolvesGatewayUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListOrdersRequest extends FormRequest
{
    use ResolvesGatewayUser;

    public function authorize(): bool
    {
        return $this->gatewayIsCustomer($this)
            || $this->gatewayCanViewAllOrders($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'status' => ['sometimes', 'nullable', Rule::enum(OrderStatus::class)],
        ];
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }

    public function statusFilter(): ?string
    {
        if (! $this->gatewayCanViewAllOrders($this)) {
            return null;
        }

        $status = $this->validated('status');

        return is_string($status) && $status !== '' ? $status : null;
    }
}
