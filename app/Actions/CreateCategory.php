<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\Category;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Creates a report category on behalf of an admin (B059) and writes a `category.created` audit entry
 * with the stored values, in one transaction.
 */
class CreateCategory
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, slug: string, icon: string|null, is_active: bool}  $data
     */
    public function handle(array $data, User $actor): Category
    {
        return DB::transaction(function () use ($data, $actor): Category {
            $category = Category::query()->create($data);

            $this->audit->log(
                AuditAction::CategoryCreated,
                $category,
                null,
                $category->only(['name', 'slug', 'icon', 'is_active']),
                $actor,
            );

            return $category;
        });
    }
}
