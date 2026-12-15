<?php

namespace App\Http\Requests;

use App\ValueObjects\Point;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'lat' => ['required', 'numeric', "between:{$bbox['min_lat']},{$bbox['max_lat']}"],
            'lng' => ['required', 'numeric', "between:{$bbox['min_lng']},{$bbox['max_lng']}"],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            /**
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
