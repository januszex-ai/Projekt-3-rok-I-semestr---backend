<?php

namespace App\Http\Requests;

use App\ValueObjects\Point;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query parameters of the duplicate check (GET /api/v1/reports/nearby).
 */
class NearbyReportsRequest extends FormRequest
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
        /** @var array{min_lat: float, max_lat: float, min_lng: float, max_lng: float} $bbox */
        $bbox = config('menel.bbox');
        $maxRadius = (int) config('menel.nearby.max_radius_m');

        return [
            /** Latitude (WGS 84) of the new report, inside the Legnica area. */
            'lat' => ['required', 'numeric', "between:{$bbox['min_lat']},{$bbox['max_lat']}"],
            /** Longitude (WGS 84) of the new report, inside the Legnica area. */
            'lng' => ['required', 'numeric', "between:{$bbox['min_lng']},{$bbox['max_lng']}"],
            /** Category of the new report; only reports in this category are returned. */
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            /**
             * Search radius in metres.
             *
             * @default 100
             */
            'radius' => ['sometimes', 'integer', 'min:1', "max:{$maxRadius}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lat.between' => 'The location must be inside Legnica.',
            'lng.between' => 'The location must be inside Legnica.',
        ];
    }

    public function point(): Point
    {
        return new Point($this->float('lat'), $this->float('lng'));
    }

    public function radius(): int
    {
        return $this->integer('radius', (int) config('menel.nearby.default_radius_m'));
    }
}
