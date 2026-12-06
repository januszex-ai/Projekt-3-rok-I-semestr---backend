<?php

namespace App\Http\Requests;

use App\Models\Report;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreReportRequest extends FormRequest
{
    /**
     * Any active signed-in user (ReportPolicy::create); runs before validation.
     */
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('create', Report::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var array{min_lat: float, max_lat: float, min_lng: float, max_lng: float} $bbox */
        $bbox = config('menel.bbox');

        return [
            /** ID of an active category (`GET /categories`). */
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            /** Latitude (WGS 84) inside the Legnica area. */
            'lat' => ['required', 'numeric', "between:{$bbox['min_lat']},{$bbox['max_lat']}"],
            /** Longitude (WGS 84) inside the Legnica area. */
            'lng' => ['required', 'numeric', "between:{$bbox['min_lng']},{$bbox['max_lng']}"],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.exists' => 'The selected category does not exist or is not active.',
            'lat.between' => 'The location must be inside Legnica.',
            'lng.between' => 'The location must be inside Legnica.',
        ];
    }
}
