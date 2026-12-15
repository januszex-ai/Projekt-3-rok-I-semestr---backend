<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class ReportStatistics
{
    /**
     * @return array{total: int, resolved: int, average_resolution_days: float|null, categories: list<array{id: int, name: string, slug: string, icon: string|null, count: int}>}
     */
    public function forPeriod(?Carbon $from, ?Carbon $to): array
    {
        $key = 'stats:'.($from?->toDateString() ?? 'all').':'.($to?->toDateString() ?? 'all');

        return Cache::remember($key, (int) config('menel.stats_cache_ttl'), fn (): array => $this->compute($from, $to));
    }

    /**
     * @return array{total: int, resolved: int, average_resolution_days: float|null, categories: list<array{id: int, name: string, slug: string, icon: string|null, count: int}>}
     */
    private function compute(?Carbon $from, ?Carbon $to): array
    {
        $inPeriod = function (Builder $query) use ($from, $to): void {
            $query->where('status', '!=', ReportStatus::Rejected)
                ->when($from !== null, fn (Builder $query) => $query->where('created_at', '>=', $from))
                ->when($to !== null, fn (Builder $query) => $query->where('created_at', '<=', $to));
        };

        $resolved = Report::query()->where($inPeriod)->where('status', ReportStatus::Resolved);

        $averageSeconds = (clone $resolved)
            ->whereNotNull('resolved_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, created_at, resolved_at)) AS average_seconds')
            ->value('average_seconds');

        $categories = Category::query()
            ->withCount(['reports' => $inPeriod])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(fn (Category $category): bool => $category->is_active || $category->reports_count > 0)
            ->sortByDesc('reports_count')
            ->values()
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'icon' => $category->icon,
                'count' => (int) $category->reports_count,
            ])
            ->all();

        return [
            'total' => Report::query()->where($inPeriod)->count(),
            'resolved' => $resolved->count(),
            'average_resolution_days' => $averageSeconds === null ? null : round((float) $averageSeconds / 86400, 1),
            'categories' => $categories,
        ];
    }
}
