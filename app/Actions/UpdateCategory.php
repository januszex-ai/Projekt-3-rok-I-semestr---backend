<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\Category;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Changes a report category on behalf of an admin (B059): name, slug, icon or the active flag.
 *
 * Categories are never deleted (reports reference them through a foreign key); `is_active = false`
 * retires one instead. A change writes one `category.updated` audit entry with the old and new values
 * of the changed fields only; a request that changes nothing writes no entry.
 */
class UpdateCategory
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name?: string, slug?: string, icon?: string|null, is_active?: bool}  $data
     */
    public function handle(Category $category, array $data, User $actor): Category
    {
        return DB::transaction(function () use ($category, $data, $actor): Category {
            // Re-read under a row lock: concurrent admin edits of the same category are applied one after another.
            $locked = Category::query()->lockForUpdate()->findOrFail($category->getKey());
            $locked->fill($data);

            $changed = array_keys($locked->getDirty());

            if ($changed === []) {
                return $locked;
            }

            $old = [];
            foreach ($changed as $attribute) {
                $old[$attribute] = $locked->getOriginal($attribute);
            }

            $locked->save();

            $this->audit->log(AuditAction::CategoryUpdated, $locked, $old, $locked->only($changed), $actor);

            return $locked;
        });
    }
}
