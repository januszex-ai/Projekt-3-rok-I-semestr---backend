<?php

namespace Database\Seeders;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * 20 random reports inside the Legnica bounding box, authored by a demo resident,
 * so the map has data during development. Only statuses shown on the public map
 * are used (never `rejected`). Realistic data with staff, assignees and history is B070.
 */
class DemoReportSeeder extends Seeder
{
    public const RESIDENT_EMAIL = 'mieszkaniec@menel.local';

    public const REPORT_COUNT = 20;

    /**
     * Status => number of reports (sums to REPORT_COUNT); mostly open reports.
     *
     * @var array<string, int>
     */
    private const STATUS_DISTRIBUTION = [
        'submitted' => 8,
        'accepted' => 4,
        'assigned' => 3,
        'in_progress' => 3,
        'resolved' => 2,
    ];

    /**
     * Sample descriptions per category slug (user-facing, Polish).
     *
     * @var array<string, list<string>>
     */
    private const DESCRIPTIONS = [
        'street-lighting' => [
            'Latarnia nie świeci od kilku dni, wieczorem na chodniku jest zupełnie ciemno.',
            'Lampa miga przez całą noc i gaśnie co kilka minut.',
        ],
        'road-damage' => [
            'Głęboka dziura w jezdni przy przejściu dla pieszych, samochody gwałtownie hamują.',
            'Zapadnięta studzienka kanalizacyjna na środku pasa ruchu.',
        ],
        'signs' => [
            'Znak „ustąp pierwszeństwa” jest przekrzywiony i słabo widoczny.',
            'Brakuje tabliczki z nazwą ulicy na skrzyżowaniu.',
        ],
        'street-furniture' => [
            'Połamana ławka w parku, z siedziska wystają gwoździe.',
            'Przewrócony kosz na śmieci przy przystanku autobusowym.',
        ],
        'illegal-waste' => [
            'Ktoś wyrzucił stare meble i opony pod lasem przy ścieżce rowerowej.',
            'Worki ze śmieciami budowlanymi leżą na trawniku od tygodnia.',
        ],
        'other' => [
            'Zniszczony fragment ogrodzenia placu zabaw.',
            'Zatkana kratka ściekowa, po deszczu stoi duża kałuża.',
        ],
    ];

    public function run(): void
    {
        // Runnable on its own (db:seed --class=DemoReportSeeder). Checks the data rather than
        // using callOnce(), whose static "already called" list survives database resets.
        $slugs = array_keys(self::DESCRIPTIONS);
        if (Category::query()->whereIn('slug', $slugs)->count() < count($slugs)) {
            $this->call(CategorySeeder::class);
        }

        $resident = User::query()->where('email', self::RESIDENT_EMAIL)->first()
            ?? User::factory()->create(['name' => 'Jan Mieszkaniec', 'email' => self::RESIDENT_EMAIL]);

        // Do not duplicate demo reports when db:seed runs again without migrate:fresh.
        if ($resident->reports()->exists()) {
            return;
        }

        $categories = Category::query()->whereIn('slug', $slugs)->get();

        foreach (self::STATUS_DISTRIBUTION as $status => $count) {
            for ($i = 0; $i < $count; $i++) {
                $category = $categories->random();

                Report::factory()
                    ->for($resident, 'author')
                    ->for($category)
                    ->withStatus(ReportStatus::from($status))
                    ->create([
                        'description' => fake()->randomElement(self::DESCRIPTIONS[$category->slug]),
                        'created_at' => fake()->dateTimeBetween('-60 days'),
                    ]);
            }
        }
    }
}
