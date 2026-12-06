<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Report categories. Idempotent: matched by slug, so it can run on any environment.
 * Names are user-facing (Polish); icons are Lucide icon names used by the frontend.
 */
class CategorySeeder extends Seeder
{
    /**
     * @var list<array{slug: string, name: string, icon: string}>
     */
    public const CATEGORIES = [
        ['slug' => 'street-lighting', 'name' => 'Oświetlenie uliczne', 'icon' => 'lightbulb'],
        ['slug' => 'road-damage', 'name' => 'Uszkodzenia nawierzchni', 'icon' => 'construction'],
        ['slug' => 'signs', 'name' => 'Znaki drogowe', 'icon' => 'signpost'],
        ['slug' => 'street-furniture', 'name' => 'Ławki i mała architektura', 'icon' => 'armchair'],
        ['slug' => 'illegal-waste', 'name' => 'Nielegalne odpady', 'icon' => 'trash-2'],
        ['slug' => 'other', 'name' => 'Inne', 'icon' => 'circle-help'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $category) {
            Category::query()->updateOrCreate(
                ['slug' => $category['slug']],
                ['name' => $category['name'], 'icon' => $category['icon'], 'is_active' => true],
            );
        }
    }
}
