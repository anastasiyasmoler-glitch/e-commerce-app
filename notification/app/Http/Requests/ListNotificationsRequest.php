<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\NotificationHistoryFilters;
use App\Models\NotificationLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $raw = $this->attributes->get('auth_user_roles');

        if (! is_string($raw) || trim($raw) === '') {
            return false;
        }

        $roles = array_values(array_filter(array_map('trim', explode(',', $raw))));

        return in_array('admin', $roles, true) || in_array('analyst', $roles, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'nullable', Rule::in([
                NotificationLog::STATUS_PENDING,
                NotificationLog::STATUS_SENT,
                NotificationLog::STATUS_FAILED,
            ])],
            'channel' => ['sometimes', 'nullable', 'string', 'max:64'],
            'recipient' => ['sometimes', 'nullable', 'string', 'max:255'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function filters(): NotificationHistoryFilters
    {
        $validated = $this->validated();

        return new NotificationHistoryFilters(
            status: isset($validated['status']) ? (string) $validated['status'] : null,
            channel: isset($validated['channel']) ? (string) $validated['channel'] : null,
            recipient: isset($validated['recipient']) ? trim((string) $validated['recipient']) : null,
            from: isset($validated['from']) ? (string) $validated['from'] : null,
            to: isset($validated['to']) ? (string) $validated['to'] : null,
            page: isset($validated['page']) ? (int) $validated['page'] : 1,
            perPage: isset($validated['per_page']) ? (int) $validated['per_page'] : 25,
        );
    }
}
