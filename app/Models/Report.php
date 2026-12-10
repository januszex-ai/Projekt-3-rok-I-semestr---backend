<?php

namespace App\Models;

use App\Casts\PointCast;
use App\Enums\ReportStatus;
use App\ValueObjects\Point;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Status, assignee, rejection reason and resolved_at are intentionally not fillable:
 * they change only through domain actions (ChangeReportStatus).
 *
 * @property Point $location
 * @property ReportStatus $status
 * @property Carbon|null $resolved_at
 * @property string|null $rejection_reason
 * @property-read float $lat
 * @property-read float $lng
 * @property-read float|null $distance_m only with the withDistanceFrom() scope
 * @property-read int|null $upvotes_count with loadUpvoteState() or withCount('upvoters as upvotes_count')
 * @property-read bool|null $has_upvoted with loadUpvoteState()
 * @property-read bool|null $is_following with loadFollowState()
 */
#[Fillable(['category_id', 'description', 'location'])]
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    /** Earth radius used by MySQL's ST_Distance_Sphere (default), in metres. */
    private const EARTH_RADIUS_M = 6370986;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'submitted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location' => PointCast::class,
            'status' => ReportStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * Status history, oldest first (id breaks ties within the same second).
     *
     * @return HasMany<ReportStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(ReportStatusChange::class)->oldest()->orderBy('id');
    }

    /**
     * Photos in upload order (report photos and, after B047, after-fix photos).
     *
     * @return HasMany<ReportPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ReportPhoto::class)->orderBy('id');
    }

    /**
     * Official staff comments, oldest first.
     *
     * @return HasMany<ReportComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ReportComment::class)->oldest()->orderBy('id');
    }

    /**
     * Users who upvoted the report ("this affects me too"); at most one row per user.
     *
     * @return BelongsToMany<User, $this>
     */
    public function upvoters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'report_upvotes');
    }

    /**
     * Loads `upvotes_count` and `has_upvoted` (whether $viewer upvoted; always false for guests).
     */
    public function loadUpvoteState(?User $viewer): static
    {
        $this->loadCount('upvoters as upvotes_count');

        if ($viewer === null) {
            $this->setAttribute('has_upvoted', false);

            return $this;
        }

        return $this->loadExists(['upvoters as has_upvoted' => fn (Builder $query) => $query->whereKey($viewer->id)]);
    }

    /**
     * Users who follow the report (status-change notifications); the author follows automatically.
     *
     * @return BelongsToMany<User, $this>
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'report_followers');
    }

    /**
     * Loads `is_following` (whether $viewer follows the report; always false for guests).
     */
    public function loadFollowState(?User $viewer): static
    {
        if ($viewer === null) {
            $this->setAttribute('is_following', false);

            return $this;
        }

        return $this->loadExists(['followers as is_following' => fn (Builder $query) => $query->whereKey($viewer->id)]);
    }

    /**
     * @return Attribute<float, never>
     */
    protected function lat(): Attribute
    {
        return Attribute::get(fn (): float => $this->location->lat);
    }

    /**
     * @return Attribute<float, never>
     */
    protected function lng(): Attribute
    {
        return Attribute::get(fn (): float => $this->location->lng);
    }

    /**
     * Reports inside a lat/lng bounding box (uses the SPATIAL INDEX).
     *
     * @param  Builder<Report>  $query
     */
    public function scopeWithinBbox(Builder $query, float $minLat, float $minLng, float $maxLat, float $maxLng): void
    {
        $polygon = sprintf(
            'POLYGON((%2$.7F %1$.7F, %4$.7F %1$.7F, %4$.7F %3$.7F, %2$.7F %3$.7F, %2$.7F %1$.7F))',
            $minLat, $minLng, $maxLat, $maxLng,
        );

        $query->whereRaw("MBRContains(ST_GeomFromText(?, 4326, 'axis-order=long-lat'), location)", [$polygon]);
    }

    /**
     * Reports within $radius metres of a point (great-circle distance).
     *
     * ST_Distance_Sphere cannot use the SPATIAL INDEX, so the query is first narrowed to the
     * bounding box of the circle (MBRContains, which can), and the exact distance is checked
     * only for the reports inside it.
     *
     * @param  Builder<Report>  $query
     */
    public function scopeNearby(Builder $query, Point $point, float $radius): void
    {
        // Angular radius on the sphere used by ST_Distance_Sphere; +0.1% so the box never cuts the circle.
        $angle = $radius * 1.001 / self::EARTH_RADIUS_M;
        $dLat = rad2deg($angle);
        $dLng = rad2deg(asin(min(1.0, sin($angle) / cos(deg2rad($point->lat)))));

        $query->withinBbox(
            max(-90.0, $point->lat - $dLat),
            max(-180.0, $point->lng - $dLng),
            min(90.0, $point->lat + $dLat),
            min(180.0, $point->lng + $dLng),
        )->whereRaw(
            "ST_Distance_Sphere(location, ST_GeomFromText(?, 4326, 'axis-order=long-lat')) <= ?",
            [$point->toWkt(), $radius],
        );
    }

    /**
     * Adds a `distance_m` column: great-circle distance in metres from the point.
     *
     * @param  Builder<Report>  $query
     */
    public function scopeWithDistanceFrom(Builder $query, Point $point): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }

        $query->selectRaw(
            "ST_Distance_Sphere(location, ST_GeomFromText(?, 4326, 'axis-order=long-lat')) AS distance_m",
            [$point->toWkt()],
        );
    }
}
