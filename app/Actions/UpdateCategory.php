<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\Category;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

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
