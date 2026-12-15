<?php

namespace App\Services;

use App\Enums\PhotoType;
use App\Models\Report;
use App\Models\ReportPhoto;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ReportPhotoStorage
{
    /**
     * @throws RuntimeException when the file cannot be written
     */
    public function store(Report $report, string $jpeg, PhotoType $type, User $uploader): ReportPhoto
    {
        $path = "reports/{$report->getKey()}/".Str::uuid().'.jpg';

        if (! Storage::disk('public')->put($path, $jpeg)) {
            throw new RuntimeException("Could not store report photo [{$path}].");
        }

        try {
            return $report->photos()->create([
                'path' => $path,
                'type' => $type,
                'uploaded_by' => $uploader->getKey(),
            ]);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);

            throw $e;
        }
    }
}
