<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query parameters of GET /api/v1/me/notifications.
 * Authentication and the active-account check are done by route middleware.
 */
class ListNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Page number (15 notifications per page). */
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
