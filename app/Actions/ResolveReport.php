<?php

namespace App\Actions;

use App\Enums\PhotoType;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReportComment;
use App\Models\ReportPhoto;
use App\Models\User;
use App\Services\ImageProcessor;
use App\Services\ReportPhotoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Exceptions\DecoderException;
use Throwable;

/**
 * Resolves a report with proof of repair (B047, CLAUDE.md section 6): the only way to reach `resolved`.
 *
 * In one transaction: `in_progress` → `resolved` through ChangeReportStatus (sets `resolved_at`, history row,
 * audit entry, ReportStatusChanged after commit), the after-fix photo and the optional official comment.
 */
class ResolveReport
{
    public function __construct(
        private readonly ChangeReportStatus $changeStatus,
        private readonly ImageProcessor $images,
        private readonly ReportPhotoStorage $photos,
    ) {}

    /**
     * @param  UploadedFile  $photo  already validated (type, size)
     * @param  string|null  $comment  saved as a public official comment ("Urząd")
     *
     * @throws ValidationException 422 on `photo` when the image cannot be decoded, on `status` when the report is not `in_progress`
     */
    public function handle(Report $report, User $actor, UploadedFile $photo, ?string $comment = null): Report
    {
        // Decoding/re-encoding is slow and may reject a broken file, so it happens before the transaction.
        try {
            $jpeg = $this->images->toJpeg($photo);
        } catch (DecoderException) {
            throw ValidationException::withMessages([
                'photo' => 'The photo could not be read. Upload a valid jpg, png or webp image.',
            ]);
        }

        /** @var ReportPhoto|null $stored */
        $stored = null;

        try {
            return DB::transaction(function () use ($report, $actor, $jpeg, $comment, &$stored): Report {
                // Validates the transition under a row lock first, so no file is written for a report in another status.
                $resolved = $this->changeStatus->handle($report, ReportStatus::Resolved, $actor);

                $stored = $this->photos->store($resolved, $jpeg, PhotoType::AfterFix, $actor);

                if ($comment !== null) {
                    $official = new ReportComment(['body' => $comment]);
                    $official->report()->associate($resolved);
                    $official->author()->associate($actor);
                    $official->save();
                }

                return $resolved;
            });
        } catch (Throwable $e) {
            // The transaction was rolled back, so the stored file would be an orphan.
            if ($stored !== null) {
                Storage::disk('public')->delete($stored->path);
            }

            throw $e;
        }
    }
}
