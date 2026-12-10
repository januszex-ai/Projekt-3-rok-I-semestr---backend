<?php

namespace Tests\Feature\Api\V1;

use App\Actions\SubmitReport;
use App\Enums\PhotoType;
use App\Models\Category;
use App\Models\Report;
use App\Models\ReportPhoto;
use App\Models\User;
use App\ValueObjects\Point;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ReportPhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->category = Category::factory()->create();
    }

    /**
     * Multipart request, as sent by the SPA.
     *
     * @param  array<int, mixed>  $photos
     * @return TestResponse<JsonResponse>
     */
    private function submit(User $user, array $photos): TestResponse
    {
        return $this->actingAs($user, 'web')->post('/api/v1/reports', [
            'category_id' => $this->category->id,
            'lat' => '51.2101234',
            'lng' => '16.1612345',
            'description' => 'Dziura w jezdni przy ul. Chojnowskiej.',
            'photos' => $photos,
        ], ['Accept' => 'application/json']);
    }

    /**
     * A real JPEG with an EXIF APP1 segment holding a GPS position (51°12'36" N, 16°9'40" E).
     */
    private function jpegWithGpsExif(): string
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 80, 20));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        // Little-endian TIFF: IFD0 with a single GPSInfo pointer, then the GPS IFD and its rational values.
        $entry = fn (int $tag, int $type, int $count, string $value): string => pack('vvV', $tag, $type, $count).$value;
        $tiff = 'II'.pack('v', 42).pack('V', 8)
            .pack('v', 1).$entry(0x8825, 4, 1, pack('V', 26)).pack('V', 0)
            .pack('v', 4)
            .$entry(0x0001, 2, 2, "N\0\0\0")
            .$entry(0x0002, 5, 3, pack('V', 80))
            .$entry(0x0003, 2, 2, "E\0\0\0")
            .$entry(0x0004, 5, 3, pack('V', 104))
            .pack('V', 0)
            .pack('V*', 51, 1, 12, 1, 3600, 100)
            .pack('V*', 16, 1, 9, 1, 4000, 100);
        $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\0\0".$tiff;

        // Insert right after the SOI marker (FFD8).
        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    private function assertNoPhotosStored(): void
    {
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('report_photos', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_resident_can_upload_photos_with_a_report(): void
    {
        $author = User::factory()->create();

        $response = $this->submit($author, [
            UploadedFile::fake()->image('front.jpg', 640, 480),
            UploadedFile::fake()->image('side.png', 300, 200),
            UploadedFile::fake()->image('detail.webp', 120, 90),
        ]);

        $report = Report::query()->sole();
        $photos = ReportPhoto::query()->orderBy('id')->get();
        $response->assertCreated()
            ->assertJsonCount(3, 'data.photos')
            ->assertJsonStructure(['data' => ['photos' => [['id', 'type', 'url']]]]);
        $this->assertCount(3, $photos);

        $expectedSizes = [[640, 480], [300, 200], [120, 90]];
        foreach ($photos as $i => $photo) {
            $this->assertSame($report->id, $photo->report_id);
            $this->assertSame(PhotoType::Report, $photo->type);
            $this->assertSame($author->id, $photo->uploaded_by);
            $this->assertMatchesRegularExpression("#^reports/{$report->id}/[0-9a-f-]{36}\\.jpg$#", $photo->path);
            Storage::disk('public')->assertExists($photo->path);

            // Every format is re-encoded to JPEG with the original dimensions.
            $info = getimagesizefromstring((string) Storage::disk('public')->get($photo->path));
            $this->assertSame('image/jpeg', $info['mime'] ?? null);
            $this->assertSame($expectedSizes[$i], [$info[0], $info[1]]);

            $response->assertJsonPath("data.photos.{$i}.id", $photo->id)
                ->assertJsonPath("data.photos.{$i}.type", 'report')
                ->assertJsonPath("data.photos.{$i}.url", Storage::disk('public')->url($photo->path));
        }
    }

    public function test_photo_urls_are_absolute(): void
    {
        $photo = ReportPhoto::factory()->create(['path' => 'reports/7/abc.jpg']);

        // Real disk config (not the fake): APP_URL/storage/... served via `storage:link`.
        Storage::forgetDisk('public');
        $this->assertSame(rtrim((string) config('app.url'), '/').'/storage/reports/7/abc.jpg', $photo->url);
    }

    public function test_exif_metadata_including_gps_is_removed(): void
    {
        $upload = UploadedFile::fake()->createWithContent('gps.jpg', $this->jpegWithGpsExif());

        // Sanity check: the uploaded file really carries the GPS position.
        $source = exif_read_data($upload->getRealPath());
        $this->assertIsArray($source);
        $this->assertSame('N', $source['GPSLatitudeRef'] ?? null);
        $this->assertArrayHasKey('GPSLongitude', $source);

        $this->submit(User::factory()->create(), [$upload])->assertCreated();

        $path = Storage::disk('public')->path(ReportPhoto::query()->sole()->path);
        $stored = (string) file_get_contents($path);
        $this->assertStringNotContainsString("Exif\0\0", $stored);
        $exif = exif_read_data($path);
        $this->assertIsArray($exif);
        foreach (['GPSLatitude', 'GPSLatitudeRef', 'GPSLongitude', 'GPSLongitudeRef'] as $key) {
            $this->assertArrayNotHasKey($key, $exif);
        }
        $this->assertStringNotContainsString('GPS', $exif['SectionsFound']);
        $this->assertStringNotContainsString('EXIF', $exif['SectionsFound']);
    }

    public function test_report_without_photos_is_still_accepted(): void
    {
        $this->submit(User::factory()->create(), [])->assertCreated()->assertJsonPath('data.photos', []);

        $this->assertDatabaseCount('report_photos', 0);
    }

    public function test_four_photos_are_rejected(): void
    {
        $photos = array_map(fn (int $i): UploadedFile => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 4));

        $this->submit(User::factory()->create(), $photos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos' => 'You can attach at most 3 photos.']);

        $this->assertNoPhotosStored();
    }

    /**
     * @return array<string, array{Closure(): mixed}>
     */
    public static function invalidPhotos(): array
    {
        return [
            'pdf document' => [fn () => UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf')],
            'gif image' => [fn () => UploadedFile::fake()->image('animation.gif')],
            'svg image' => [fn () => UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>')],
            'text file renamed to .jpg' => [fn () => UploadedFile::fake()->createWithContent('photo.jpg', 'this is not an image')],
            'larger than 5 MB' => [fn () => UploadedFile::fake()->image('huge.jpg')->size(5 * 1024 + 1)],
            'not a file' => [fn () => 'photo.jpg'],
        ];
    }

    /**
     * @param  Closure(): mixed  $photo
     */
    #[DataProvider('invalidPhotos')]
    public function test_invalid_photo_is_rejected(Closure $photo): void
    {
        $this->submit(User::factory()->create(), [$photo()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photos.0');

        $this->assertNoPhotosStored();
    }

    public function test_photos_must_be_an_array(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->post('/api/v1/reports', [
            'category_id' => $this->category->id,
            'lat' => '51.2101234',
            'lng' => '16.1612345',
            'description' => 'Dziura w jezdni przy ul. Chojnowskiej.',
            'photos' => UploadedFile::fake()->image('single.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photos');

        $this->assertNoPhotosStored();
    }

    public function test_photo_of_exactly_5_mb_is_accepted(): void
    {
        $this->submit(User::factory()->create(), [UploadedFile::fake()->image('limit.jpg')->size(5 * 1024)])
            ->assertCreated()
            ->assertJsonCount(1, 'data.photos');
    }

    public function test_broken_image_with_a_valid_signature_is_rejected(): void
    {
        $broken = UploadedFile::fake()->createWithContent('broken.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat("\x00garbage", 64));

        $this->submit(User::factory()->create(), [UploadedFile::fake()->image('ok.jpg'), $broken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos.1' => 'The photo could not be read. Upload a valid jpg, png or webp image.']);

        $this->assertNoPhotosStored();
    }

    public function test_guest_cannot_upload_photos(): void
    {
        $this->post('/api/v1/reports', ['photos' => [UploadedFile::fake()->image('a.jpg')]], ['Accept' => 'application/json'])
            ->assertUnauthorized();

        $this->assertNoPhotosStored();
    }

    public function test_inactive_user_cannot_upload_photos(): void
    {
        $this->submit(User::factory()->inactive()->create(), [UploadedFile::fake()->image('a.jpg')])
            ->assertForbidden();

        $this->assertNoPhotosStored();
    }

    public function test_stored_files_are_removed_when_saving_the_report_fails(): void
    {
        $saved = 0;
        ReportPhoto::creating(function () use (&$saved): void {
            if (++$saved === 2) {
                throw new RuntimeException('photo row write failed');
            }
        });

        try {
            app(SubmitReport::class)->handle(
                User::factory()->create(),
                $this->category->id,
                new Point(51.2, 16.16),
                'Opis zgłoszenia testowego.',
                [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            );
            $this->fail('Expected the photo row write to fail.');
        } catch (RuntimeException $e) {
            $this->assertSame('photo row write failed', $e->getMessage());
        }

        $this->assertNoPhotosStored();
        // The rolled-back report's own directory is gone too; only the shared parent remains.
        Storage::disk('public')->assertDirectoryEmpty('reports');
    }

    public function test_report_details_list_photos_without_the_uploader(): void
    {
        $uploader = User::factory()->create(['email' => 'uploader@example.com']);
        $report = Report::factory()->create();
        $first = ReportPhoto::factory()->for($report)->create(['uploaded_by' => $uploader->id]);
        $second = ReportPhoto::factory()->for($report)->afterFix()->create(['uploaded_by' => $uploader->id]);
        ReportPhoto::factory()->create(); // another report's photo

        $response = $this->getJson("/api/v1/reports/{$report->id}")->assertOk();

        // Report and after-fix photos are listed separately (B047).
        $response->assertExactJson(['data' => array_merge($response->json('data'), [
            'photos' => [
                ['id' => $first->id, 'type' => 'report', 'url' => Storage::disk('public')->url($first->path)],
            ],
            'after_fix_photos' => [
                ['id' => $second->id, 'type' => 'after_fix', 'url' => Storage::disk('public')->url($second->path)],
            ],
        ])]);
        $this->assertStringNotContainsString('uploader@example.com', $response->getContent());
        $response->assertJsonMissingPath('data.photos.0.uploaded_by');
        $response->assertJsonMissingPath('data.after_fix_photos.0.uploaded_by');
    }

    public function test_openapi_documents_photo_upload_and_response(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();

        $photos = $docs->json('components.schemas.StoreReportRequest.properties.photos');
        $this->assertSame('array', $photos['type']);
        $this->assertSame(3, $photos['maxItems']);
        $this->assertSame('binary', $photos['items']['format']);
        $this->assertNotContains('photos', $docs->json('components.schemas.StoreReportRequest.required'));

        $this->assertSame('#/components/schemas/ReportPhotoResource', $docs->json('components.schemas.ReportResource.properties.photos.items.$ref'));
        $this->assertSame(['id', 'type', 'url'], $docs->json('components.schemas.ReportPhotoResource.required'));
        $this->assertSame(['report', 'after_fix'], $docs->json('components.schemas.PhotoType.enum'));
    }
}
