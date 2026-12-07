<?php

namespace App\Http\Requests;

use App\Models\Report;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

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
        /** @var array{max_per_report: int, max_size_kb: int, allowed_extensions: list<string>} $photos */
        $photos = config('menel.photos');

        return [
            /** ID of an active category (`GET /categories`). */
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            /** Latitude (WGS 84) inside the Legnica area. */
            'lat' => ['required', 'numeric', "between:{$bbox['min_lat']},{$bbox['max_lat']}"],
            /** Longitude (WGS 84) inside the Legnica area. */
            'lng' => ['required', 'numeric', "between:{$bbox['min_lng']},{$bbox['max_lng']}"],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            /** Optional photos (send as multipart/form-data `photos[]`): up to 3, re-encoded to JPEG without EXIF/GPS. */
            'photos' => ['sometimes', 'array', "max:{$photos['max_per_report']}"],
            /** A jpg, png or webp image (type checked by content, not by name), max 5 MB. */
            'photos.*' => ['required', File::types($photos['allowed_extensions'])->max($photos['max_size_kb'])],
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
            'photos.max' => 'You can attach at most :max photos.',
        ];
    }

    /**
     * Validated photo uploads, keyed like the request (`photos.0`, `photos.1`, ...).
     *
     * @return array<int, UploadedFile>
     */
    public function photos(): array
    {
        /** @var array<int, UploadedFile> $photos */
        $photos = $this->file('photos', []);

        return $photos;
    }
}
