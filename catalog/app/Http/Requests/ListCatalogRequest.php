<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCatalogRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('include_descendants')) {
            return;
        }

        $value = $this->input('include_descendants');

        if (is_bool($value)) {
            return;
        }

        if (in_array($value, [0, 1, '0', '1'], true)) {
            $this->merge(['include_descendants' => (bool) (int) $value]);

            return;
        }

        if (is_string($value)) {
            $normalized = strtolower($value);
            if ($normalized === 'true') {
                $this->merge(['include_descendants' => true]);

                return;
            }
            if ($normalized === 'false') {
                $this->merge(['include_descendants' => false]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $storeId = $this->input('store_id');

        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where(
                    fn ($query) => $query->where('store_id', $storeId),
                ),
            ],
            'slug' => ['nullable', 'string', 'max:255'],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where(
                    fn ($query) => $query->where('store_id', $storeId),
                ),
            ],
            'include_descendants' => ['sometimes', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
