<?php

namespace App\Http\Requests;

use App\Enums\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Query parameters of the public map list (GET /api/v1/reports).
 */
class ListReportsRequest extends FormRequest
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
            /**
             * Visible map area as `minLng,minLat,maxLng,maxLat` (WGS 84, Leaflet/GeoJSON order).
             *
             * @example 16.05,51.15,16.28,51.26
             */
            'bbox' => ['required', 'string'],
            /** Only reports in these categories (category IDs). */
            'category' => ['sometimes', 'array'],
            'category.*' => ['integer', 'distinct', Rule::exists('categories', 'id')],
            /**
             * Only these statuses. Default: all public statuses except `resolved`.
             * `rejected` reports are never public.
             */
            'status' => ['sometimes', 'array'],
            'status.*' => ['string', 'distinct', Rule::in(self::publicStatusValues())],
            /** Reports created on or after this day (`Y-m-d`, UTC). */
            'from' => ['sometimes', 'date_format:Y-m-d'],
            /** Reports created on or before this day (`Y-m-d`, UTC, inclusive). */
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * Validate the bbox structure, ranges and ordering.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('bbox') || ! is_string($this->input('bbox'))) {
                    return;
                }

                if ($this->parseBbox() === null) {
                    $validator->errors()->add(
                        'bbox',
                        'The bbox must be "minLng,minLat,maxLng,maxLat" with longitudes in [-180, 180], latitudes in [-90, 90] and min < max.',
                    );
                }
            },
        ];
    }

    /**
     * @return array{min_lat: float, min_lng: float, max_lat: float, max_lng: float}
     */
    public function bbox(): array
    {
        /** @var array{min_lat: float, min_lng: float, max_lat: float, max_lng: float} */
        return $this->parseBbox();
    }

    /**
     * @return list<ReportStatus>
     */
    public function statuses(): array
    {
        $requested = $this->validated('status');

        if ($requested === null) {
            $default = [];
            foreach (ReportStatus::cases() as $status) {
                if (! in_array($status, [ReportStatus::Rejected, ReportStatus::Resolved], true)) {
                    $default[] = $status;
                }
            }

            return $default;
        }

        return array_map(fn (string $value): ReportStatus => ReportStatus::from($value), $requested);
    }

    /**
     * @return list<int>
     */
    public function categoryIds(): array
    {
        return array_map('intval', $this->validated('category', []));
    }

    public function fromDate(): ?Carbon
    {
        $from = $this->validated('from');

        return $from === null ? null : Carbon::createFromFormat('Y-m-d', $from, 'UTC')->startOfDay();
    }

    public function toDate(): ?Carbon
    {
        $to = $this->validated('to');

        return $to === null ? null : Carbon::createFromFormat('Y-m-d', $to, 'UTC')->endOfDay();
    }

    /**
     * Statuses that may be requested publicly (everything except `rejected`).
     *
     * @return list<string>
     */
    public static function publicStatusValues(): array
    {
        $values = [];
        foreach (ReportStatus::cases() as $status) {
            if ($status !== ReportStatus::Rejected) {
                $values[] = $status->value;
            }
        }

        return $values;
    }

    /**
     * @return array{min_lat: float, min_lng: float, max_lat: float, max_lng: float}|null
     */
    private function parseBbox(): ?array
    {
        $parts = explode(',', (string) $this->input('bbox'));

        if (count($parts) !== 4) {
            return null;
        }

        foreach ($parts as $part) {
            if (! is_numeric(trim($part))) {
                return null;
            }
        }

        [$minLng, $minLat, $maxLng, $maxLat] = array_map(fn (string $part): float => (float) trim($part), $parts);

        $valid = $minLng >= -180 && $maxLng <= 180 && $minLat >= -90 && $maxLat <= 90
            && $minLng < $maxLng && $minLat < $maxLat;

        return $valid ? ['min_lat' => $minLat, 'min_lng' => $minLng, 'max_lat' => $maxLat, 'max_lng' => $maxLng] : null;
    }
}
