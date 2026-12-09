<?php

namespace Database\Seeders;

use App\Actions\AssignReport;
use App\Actions\ChangeReportStatus;
use App\Actions\ResolveReport;
use App\Actions\SubmitReport;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Events\ReportAssigned;
use App\Events\ReportStatusChanged;
use App\Models\Category;
use App\Models\Report;
use App\Models\ReportComment;
use App\Models\User;
use App\ValueObjects\Point;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use RuntimeException;

/**
 * Demo accounts and realistic data for the presentation (B070):
 * `php artisan db:seed --class=DemoSeeder` (or `php artisan menel:reset-demo` to start from scratch).
 *
 * - 1 admin (AdminSeeder, SEED_ADMIN_*), 2 officers and 3 residents (password SEED_DEMO_PASSWORD).
 * - 40 reports inside Legnica in every status, spread over the last ~2.5 months, with photos, official
 *   comments, upvotes and a consistent status history.
 *
 * Reports go through the real domain actions (SubmitReport, ChangeReportStatus, AssignReport, ResolveReport)
 * with the clock moved to each step's date, so history, audit log, `resolved_at` and photos follow exactly the
 * same rules as the API. ReportStatusChanged/ReportAssigned are faked while seeding: demo data must not notify anyone.
 *
 * Idempotent: accounts are matched by e-mail (an existing password is never overwritten) and reports are only
 * created when the demo residents have none yet. Deterministic: the same data on every run.
 */
class DemoSeeder extends Seeder
{
    /** @var list<array{email: string, name: string}> */
    public const OFFICERS = [
        ['email' => 'urzednik1@menel.local', 'name' => 'Anna Urzędnicza'],
        ['email' => 'urzednik2@menel.local', 'name' => 'Piotr Referent'],
    ];

    /** @var list<array{email: string, name: string}> */
    public const RESIDENTS = [
        ['email' => 'mieszkaniec1@menel.local', 'name' => 'Jan Kowalczyk'],
        ['email' => 'mieszkaniec2@menel.local', 'name' => 'Maria Zielińska'],
        ['email' => 'mieszkaniec3@menel.local', 'name' => 'Tomasz Wiśniewski'],
    ];

    /**
     * Final status => number of reports (40 in total). `rejected:accepted` = rejected after being accepted.
     *
     * @var array<string, int>
     */
    public const STATUS_DISTRIBUTION = [
        'submitted' => 8,
        'accepted' => 6,
        'assigned' => 5,
        'in_progress' => 7,
        'resolved' => 10,
        'rejected' => 2,
        'rejected:accepted' => 2,
    ];

    /** Area around the city centre (inside config('menel.bbox')) where demo reports are placed. */
    private const AREA = ['min_lat' => 51.185, 'max_lat' => 51.230, 'min_lng' => 16.120, 'max_lng' => 16.205];

    /**
     * Report descriptions per category slug (user-facing, Polish).
     *
     * @var array<string, list<string>>
     */
    private const DESCRIPTIONS = [
        'street-lighting' => [
            'Latarnia nie świeci od kilku dni, wieczorem na chodniku jest zupełnie ciemno.',
            'Lampa miga przez całą noc i gaśnie co kilka minut.',
            'Dwie sąsiednie latarnie świecą także w dzień.',
            'Przechylony słup oświetleniowy przy przejściu dla pieszych, wygląda na uderzony przez samochód.',
            'Brak oświetlenia na całym odcinku ścieżki rowerowej wzdłuż parku.',
            'Rozbity klosz lampy, odłamki szkła leżą na chodniku.',
            'Latarnia przy przystanku zapala się dopiero około północy.',
        ],
        'road-damage' => [
            'Głęboka dziura w jezdni przy przejściu dla pieszych, samochody gwałtownie hamują.',
            'Zapadnięta studzienka kanalizacyjna na środku pasa ruchu.',
            'Popękany asfalt na zjeździe z ronda, po deszczu tworzą się duże kałuże.',
            'Wybrzuszone płyty chodnikowe przed szkołą, łatwo się potknąć.',
            'Ubytek w nawierzchni ścieżki rowerowej, szczególnie groźny po zmroku.',
            'Koleiny na skrzyżowaniu, woda stoi w nich kilka dni po opadach.',
            'Wyrwa przy krawężniku na parkingu osiedlowym.',
        ],
        'signs' => [
            'Znak „ustąp pierwszeństwa” jest przekrzywiony i słabo widoczny.',
            'Brakuje tabliczki z nazwą ulicy na skrzyżowaniu.',
            'Zasłonięty przez gałęzie znak ograniczenia prędkości.',
            'Wyblakłe pasy na przejściu dla pieszych przy przedszkolu.',
            'Sygnalizator dla pieszych nie reaguje na przycisk.',
            'Pomalowany sprayem znak zakazu wjazdu, napis nieczytelny.',
        ],
        'street-furniture' => [
            'Połamana ławka w parku, z siedziska wystają gwoździe.',
            'Przewrócony kosz na śmieci przy przystanku autobusowym.',
            'Zniszczona wiata przystankowa, wybita szyba.',
            'Uszkodzony stojak na rowery, nie da się przypiąć roweru.',
            'Huśtawka na placu zabaw ma zerwany łańcuch.',
            'Przepełnione kosze na śmieci na skwerze od tygodnia.',
        ],
        'illegal-waste' => [
            'Ktoś wyrzucił stare meble i opony pod lasem przy ścieżce rowerowej.',
            'Worki ze śmieciami budowlanymi leżą na trawniku od tygodnia.',
            'Porzucona lodówka przy garażach.',
            'Dzikie wysypisko gruzu na nieużytku za blokami.',
            'Rozsypane śmieci wokół pojemników na odpady segregowane.',
            'Porzucony wrak skutera na chodniku.',
        ],
        'other' => [
            'Zniszczony fragment ogrodzenia placu zabaw.',
            'Zatkana kratka ściekowa, po deszczu stoi duża kałuża.',
            'Złamana gałąź zwisa nad chodnikiem, grozi upadkiem.',
            'Uszkodzony hydrant, wycieka z niego woda.',
            'Graffiti na elewacji budynku przy rynku.',
            'Niedziałająca fontanna w parku, woda stoi i brzydko pachnie.',
        ],
    ];

    /** Official comments posted while a report is being handled. */
    private const PROGRESS_COMMENTS = [
        'Dziękujemy za zgłoszenie. Sprawa została przekazana do właściwego wydziału.',
        'Zgłoszenie zostało zweryfikowane, prace zaplanowano na najbliższe dni.',
        'Ekipa wykonawcy była na miejscu, naprawa wymaga zamówienia części.',
        'Prace rozpoczęte, prosimy o ostrożność w rejonie zgłoszenia.',
    ];

    /** Official comments added when resolving. */
    private const RESOLVE_COMMENTS = [
        'Usterka została usunięta. Dziękujemy za pomoc w dbaniu o miasto.',
        'Naprawa zakończona, teren został uporządkowany.',
        'Prace zakończone zgodnie z harmonogramem.',
    ];

    /** Reasons shown to the author of a rejected report. */
    private const REJECTION_REASONS = [
        'Zgłoszenie dotyczy terenu prywatnego, który nie należy do miasta.',
        'To zgłoszenie jest duplikatem innego, już obsługiwanego zgłoszenia.',
        'Usterka została usunięta przed weryfikacją zgłoszenia.',
        'Zgłoszenie dotyczy drogi wojewódzkiej – przekazaliśmy informację zarządcy drogi.',
    ];

    /** Background colour of the generated placeholder photos, per category slug. */
    private const PHOTO_COLOURS = [
        'street-lighting' => [234, 179, 8],
        'road-damage' => [87, 83, 78],
        'signs' => [37, 99, 235],
        'street-furniture' => [22, 163, 74],
        'illegal-waste' => [124, 58, 237],
        'other' => [100, 116, 139],
    ];

    /** @var list<string> */
    private array $tempFiles = [];

    public function __construct(
        private readonly SubmitReport $submitReport,
        private readonly ChangeReportStatus $changeStatus,
        private readonly AssignReport $assignReport,
        private readonly ResolveReport $resolveReport,
    ) {}

    public function run(): void
    {
        $password = self::password();

        if ($password === null) {
            $this->command?->warn('DemoSeeder skipped: set SEED_DEMO_PASSWORD to create the demo accounts outside local/testing.');

            return;
        }

        $this->call([AdminSeeder::class, CategorySeeder::class]);

        $officers = collect(self::OFFICERS)->map(fn (array $user): User => $this->account($user, UserRole::Officer, $password));
        $residents = collect(self::RESIDENTS)->map(fn (array $user): User => $this->account($user, UserRole::Resident, $password));

        // Do not duplicate demo reports when db:seed runs again without migrate:fresh.
        if (Report::query()->whereIn('author_id', $residents->pluck('id'))->exists()) {
            $this->command?->info('DemoSeeder: demo reports already exist, only the accounts were updated.');

            return;
        }

        fake()->seed(2026);

        try {
            Event::fakeFor(fn () => $this->seedReports($officers->values(), $residents->values()), [
                ReportStatusChanged::class,
                ReportAssigned::class,
            ]);
        } finally {
            Carbon::setTestNow();
            array_map('unlink', array_filter($this->tempFiles, 'is_file'));
            $this->tempFiles = [];
        }
    }

    /**
     * SEED_DEMO_PASSWORD, or "password" on local/testing only; null = do not create accounts.
     */
    public static function password(): ?string
    {
        $password = config('menel.seed_demo.password') ?: null;

        if ($password === null && app()->environment(['local', 'testing'])) {
            return 'password';
        }

        return is_string($password) ? $password : null;
    }

    /**
     * @param  array{email: string, name: string}  $data
     */
    private function account(array $data, UserRole $role, string $password): User
    {
        $user = User::query()->firstOrNew(['email' => $data['email']]);

        if (! $user->exists) {
            $user->name = $data['name'];
            $user->password = $password;
            $user->email_verified_at = now();
        }

        $user->role = $role;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    /**
     * @param  Collection<int, User>  $officers
     * @param  Collection<int, User>  $residents
     */
    private function seedReports(Collection $officers, Collection $residents): void
    {
        $categories = Category::query()->whereIn('slug', array_keys(self::DESCRIPTIONS))->orderBy('id')->get()->values();
        $realNow = Carbon::now();
        $index = 0;

        foreach (self::STATUS_DISTRIBUTION as $target => $count) {
            for ($i = 0; $i < $count; $i++, $index++) {
                $category = $categories[$index % $categories->count()];
                $author = $residents[$index % $residents->count()];
                $officer = $officers[$index % $officers->count()];
                $descriptions = self::DESCRIPTIONS[$category->slug];
                $description = $descriptions[intdiv($index, $categories->count()) % count($descriptions)];

                // Older reports got further in the lifecycle; every step stays before the real "now".
                $time = $realNow->copy()->subDays(fake()->numberBetween(12, 75))->setTime(fake()->numberBetween(7, 20), fake()->numberBetween(0, 59));
                $this->at($time);

                $report = $this->submitReport->handle(
                    $author,
                    $category->id,
                    new Point(
                        fake()->randomFloat(7, self::AREA['min_lat'], self::AREA['max_lat']),
                        fake()->randomFloat(7, self::AREA['min_lng'], self::AREA['max_lng']),
                    ),
                    $description,
                    $this->photos($category->slug, $index % 3), // 0, 1 or 2 photos
                );

                $this->upvote($report, $residents->reject(fn (User $user): bool => $user->is($author)), $index % 3, $time);
                $this->advance($report, $target, $officer, $time, $index);
            }
        }
    }

    /**
     * Moves a submitted report to its target status through the domain actions, one step at a time.
     */
    private function advance(Report $report, string $target, User $officer, Carbon $time, int $index): void
    {
        if ($target === 'submitted') {
            return;
        }

        $time = $this->at($time->copy()->addHours(fake()->numberBetween(2, 30)));

        if ($target === 'rejected') {
            $this->changeStatus->handle($report, ReportStatus::Rejected, $officer, self::REJECTION_REASONS[$index % count(self::REJECTION_REASONS)]);

            return;
        }

        $this->changeStatus->handle($report, ReportStatus::Accepted, $officer);

        if ($index % 2 === 0) {
            $this->comment($report, $officer, self::PROGRESS_COMMENTS[0], $time->copy()->addMinutes(5));
        }

        if ($target === 'accepted') {
            return;
        }

        $time = $this->at($time->copy()->addHours(fake()->numberBetween(2, 30)));

        if ($target === 'rejected:accepted') {
            $this->changeStatus->handle($report, ReportStatus::Rejected, $officer, self::REJECTION_REASONS[$index % count(self::REJECTION_REASONS)]);

            return;
        }

        $this->assignReport->handle($report, $officer, $officer);

        if ($target === 'assigned') {
            return;
        }

        $time = $this->at($time->copy()->addHours(fake()->numberBetween(12, 72)));
        $this->changeStatus->handle($report, ReportStatus::InProgress, $officer);
        $this->comment($report, $officer, self::PROGRESS_COMMENTS[1 + $index % 3], $time->copy()->addMinutes(30));

        if ($target === 'in_progress') {
            return;
        }

        $this->at($time->copy()->addHours(fake()->numberBetween(24, 120)));
        $this->resolveReport->handle(
            $report,
            $officer,
            $this->photo($report->category->slug, 'Po naprawie'),
            self::RESOLVE_COMMENTS[$index % count(self::RESOLVE_COMMENTS)],
        );
    }

    /**
     * Moves the application clock to the given moment (timestamps, `resolved_at`, history, audit log).
     */
    private function at(Carbon $time): Carbon
    {
        Carbon::setTestNow($time->copy());

        return $time;
    }

    private function comment(Report $report, User $officer, string $body, Carbon $time): void
    {
        $comment = new ReportComment(['body' => $body]);
        $comment->report()->associate($report);
        $comment->author()->associate($officer);
        $comment->created_at = $time;
        $comment->updated_at = $time;
        $comment->save();
    }

    /**
     * Upvotes from other residents within two hours of submission, i.e. before the earliest next step (the API
     * accepts upvotes only on open reports).
     *
     * @param  Collection<int, User>  $voters
     */
    private function upvote(Report $report, Collection $voters, int $count, Carbon $submittedAt): void
    {
        foreach ($voters->take($count) as $voter) {
            $report->upvoters()->attach($voter->id, ['created_at' => $submittedAt->copy()->addMinutes(fake()->numberBetween(5, 115))]);
        }
    }

    /**
     * @return list<UploadedFile>
     */
    private function photos(string $slug, int $count): array
    {
        $photos = [];

        for ($n = 1; $n <= $count; $n++) {
            $photos[] = $this->photo($slug, "Zgloszenie - zdjecie {$n}");
        }

        return $photos;
    }

    /**
     * Placeholder JPEG (category colour with a label): the demo needs real images that pass the same
     * decoding/re-encoding as uploads, without shipping binary files in the repository.
     */
    private function photo(string $slug, string $label): UploadedFile
    {
        [$r, $g, $b] = self::PHOTO_COLOURS[$slug] ?? self::PHOTO_COLOURS['other'];
        $image = imagecreatetruecolor(640, 480);

        if ($image === false) {
            throw new RuntimeException('GD could not create a demo photo.');
        }

        for ($y = 0; $y < 480; $y++) {
            $shade = 1 - $y / 960; // darker towards the bottom
            imageline($image, 0, $y, 639, $y, (int) imagecolorallocate($image, (int) ($r * $shade), (int) ($g * $shade), (int) ($b * $shade)));
        }

        $white = (int) imagecolorallocate($image, 255, 255, 255);
        imagestring($image, 5, 24, 24, 'MENEL - dane demonstracyjne', $white);
        imagestring($image, 5, 24, 48, $label, $white);

        $path = tempnam(sys_get_temp_dir(), 'menel-demo-');

        $written = $path !== false && imagejpeg($image, $path, 85);
        unset($image);

        if (! $written) {
            throw new RuntimeException('Could not write a demo photo.');
        }

        $this->tempFiles[] = $path;

        return new UploadedFile($path, 'demo.jpg', 'image/jpeg', null, true);
    }
}
