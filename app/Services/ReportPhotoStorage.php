<?php

namespace App\Services;

use App\Enums\PhotoType;
use App\Models\Report;
use App\Models\ReportPhoto;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores an already re-encoded JPEG (ImageProcessor::toJpeg) on the `public` disk under
 * reports/{report_id}/{uuid}.jpg and adds its `report_photos` row. Used by SubmitReport and ResolveReport.
 */
class ReportPhotoStorage
{
    /**
     * Call inside the caller's DB transaction. If the row cannot be written the file is removed here;
     * if the caller's transaction rolls back later, the caller removes `$photo->path`.
     *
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
