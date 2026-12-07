<?php

namespace App\Models;

use Database\Factories\ReportCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Official staff comment on a report. `body` is plain text, never HTML.
 * `report_id` and `author_id` are set through the relations, not mass assignment.
 */
#[Fillable(['body'])]
class ReportComment extends Model
{
    /** @use HasFactory<ReportCommentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Report, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /**
     * Staff member who wrote the comment (internal; the public API shows "Urząd").
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
