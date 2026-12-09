<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query parameters of the signed-in user's own report list (GET /api/v1/me/reports).
 * Authentication and the active-account check are done by route middleware.
 */
class ListMyReportsRequest extends FormRequest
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
            /** Page number (15 reports per page). */
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
