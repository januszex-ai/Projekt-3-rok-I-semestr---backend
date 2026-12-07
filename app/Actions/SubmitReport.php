<?php

namespace App\Actions;

use App\Enums\PhotoType;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Services\ImageProcessor;
use App\ValueObjects\Point;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Exceptions\DecoderException;
use RuntimeException;
use Throwable;

/**
 * Creates a report in `submitted` together with the first history row (old_status = null),
 * its photos and the author's follow. Creation is not a status transition, so it does not go through ChangeReportStatus (B027).
 */
class SubmitReport
{
    public function __construct(private readonly ImageProcessor $images) {}

    /**
     * @param  array<int, UploadedFile>  $photos  already validated (count, type, size)
     *
     * @throws ValidationException when a photo passes the MIME check but cannot be decoded
     */
    public function handle(User $author, int $categoryId, Point $location, string $description, array $photos = []): Report
    {
        // Decoding/re-encoding is slow and may reject a broken file, so it happens before the transaction.
        $jpegs = $this->reencode($photos);
        $reportId = null;

        try {
            return DB::transaction(function () use ($author, $categoryId, $location, $description, $jpegs, &$reportId): Report {
                $report = new Report([
                    'category_id' => $categoryId,
                    'location' => $location,
                    'description' => $description,
                ]);
                $report->author()->associate($author);
                $report->status = ReportStatus::Submitted;
                $report->save();
                $reportId = $report->id;

                $report->statusChanges()->create([
                    'old_status' => null,
                    'new_status' => ReportStatus::Submitted,
                    'actor_id' => $author->id,
                ]);

                // The author follows their own report, so they are notified about every status change.
                $report->followers()->attach($author->id);

                foreach ($jpegs as $jpeg) {
                    $path = "reports/{$report->id}/".Str::uuid().'.jpg';

                    if (! Storage::disk('public')->put($path, $jpeg)) {
                        throw new RuntimeException("Could not store report photo [{$path}].");
                    }

                    $report->photos()->create([
                        'path' => $path,
                        'type' => PhotoType::Report,
                        'uploaded_by' => $author->id,
                    ]);
                }

                return $report;
            });
        } catch (Throwable $e) {
            // The report was rolled back, so files already written for it would be orphans.
            if ($reportId !== null) {
                Storage::disk('public')->deleteDirectory("reports/{$reportId}");
            }

            throw $e;
        }
    }

    /**
     * @param  array<int, UploadedFile>  $photos
     * @return list<string> JPEG binaries without metadata
     */
    private function reencode(array $photos): array
    {
        $jpegs = [];

        foreach ($photos as $index => $photo) {
            try {
                $jpegs[] = $this->images->toJpeg($photo);
            } catch (DecoderException) {
                throw ValidationException::withMessages([
                    "photos.{$index}" => 'The photo could not be read. Upload a valid jpg, png or webp image.',
                ]);
            }
        }

        return $jpegs;
    }
}
