<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\SiteSection;
use App\Services\GeminiService;
use App\Services\SourceIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_project_document_and_screenshot_assets_return_404_while_photo_returns_200_with_nosniff(): void
    {
        Storage::fake('local');

        $project = Project::create([
            'business_name' => 'Kala Studio',
            'city' => 'Mumbai',
            'slug' => 'kala-studio',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $docPath = "projects/{$project->id}/pdf/pricelist.pdf";
        Storage::disk('local')->put($docPath, '%PDF-1.4 confidential price list');
        $docAsset = ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'pricelist.pdf',
            'file_path' => $docPath,
            'mime_type' => 'application/pdf',
            'kind' => 'document',
        ]);

        $shotFile = UploadedFile::fake()->image('ig-screenshot.png');
        $shotPath = $shotFile->store("projects/{$project->id}/screenshot", 'local');
        $shotAsset = ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'ig-screenshot.png',
            'file_path' => $shotPath,
            'mime_type' => 'image/png',
            'kind' => 'screenshot',
        ]);

        $photoFile = UploadedFile::fake()->image('storefront.jpg');
        $photoPath = $photoFile->store("projects/{$project->id}/photo", 'local');
        $photoAsset = ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'storefront.jpg',
            'file_path' => $photoPath,
            'mime_type' => 'image/jpeg',
            'kind' => 'photo',
        ]);

        // Fake photo row pointing to SVG bytes must also be blocked (404)
        $fakeSvgPath = "projects/{$project->id}/photo/evil.svg";
        Storage::disk('local')->put($fakeSvgPath, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $fakeSvgPhoto = ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'evil.svg',
            'file_path' => $fakeSvgPath,
            'mime_type' => 'image/svg+xml',
            'kind' => 'photo',
        ]);

        $this->get(route('assets.show', $docAsset))->assertNotFound();
        $this->get(route('assets.show', $shotAsset))->assertNotFound();
        $this->get(route('assets.show', $fakeSvgPhoto))->assertNotFound();

        $ok = $this->get(route('assets.show', $photoAsset));
        $ok->assertOk();
        $ok->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('image/jpeg', (string) $ok->headers->get('Content-Type'));
    }

    public function test_uploading_svg_or_php_renamed_as_jpg_is_rejected(): void
    {
        Http::fake();

        $svg = UploadedFile::fake()->createWithContent(
            'logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $this->post(route('projects.store'), [
            'business_name' => 'Vector Test',
            'photos' => [$svg],
        ])->assertSessionHasErrors('photos.0');

        $this->post(route('projects.store'), [
            'business_name' => 'Vector Doc Test',
            'documents' => [$svg],
        ])->assertSessionHasErrors('documents.0');

        $phpAsJpg = UploadedFile::fake()->createWithContent(
            'shell.jpg',
            "<?php system(\$_GET['cmd']); ?>"
        );

        $this->post(route('projects.store'), [
            'business_name' => 'Disguised PHP Test',
            'photos' => [$phpAsJpg],
        ])->assertSessionHasErrors('photos.0');

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_script_tags_in_sections_and_json_ld_are_escaped_on_public_and_preview_routes(): void
    {
        Http::fake();

        $project = Project::create([
            'business_name' => 'Safe Bakery </script><script>alert(9)</script>',
            'city' => 'Pune',
            'slug' => 'safe-bakery',
            'status' => 'published',
            'published_at' => now(),
            'verified_facts' => [
                'business_name' => 'Safe Bakery </script><script>alert(9)</script>',
                'description' => 'Fresh bread </script><script>alert(2)</script>',
                'city' => 'Pune',
                'phone' => '+91 98000 11111',
            ],
            'theme_config' => [
                'preset' => 'luxury',
                'primary_color' => '#09090b',
                'accent_color' => '#d4af37',
            ],
        ]);

        SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'hero',
            'title' => 'Hero',
            'is_visible' => true,
            'sort_order' => 1,
            'content' => [
                'badge' => 'Bakery',
                'headline' => 'Hello <script>alert("xss")</script>',
                'subheadline' => 'Subheadline <img src=x onerror=alert(1)>',
                'cta_text' => 'Call',
                'cta_target' => '#contact',
                'cover_photo_id' => null,
            ],
        ]);

        foreach ([route('sites.show', $project->slug), route('projects.preview', $project)] as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $response->assertDontSee('<script>alert("xss")</script>', false);
            $response->assertDontSee('<script>alert(9)</script>', false);
            $response->assertDontSee('<script>alert(2)</script>', false);
            $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
            $response->assertSee('\u003C\/script\u003E\u003Cscript\u003Ealert(9)\u003C\/script\u003E', false);
        }
    }

    public function test_theme_update_with_css_injection_is_rejected_and_preserves_previous_theme(): void
    {
        Http::fake();

        $originalTheme = [
            'preset' => 'luxury',
            'primary_color' => '#09090b',
            'accent_color' => '#d4af37',
        ];

        $project = Project::create([
            'business_name' => 'Theme Guard',
            'slug' => 'theme-guard',
            'status' => 'ready',
            'theme_config' => $originalTheme,
        ]);

        $this->from(route('projects.editor', $project))
            ->put(route('projects.theme.update', $project), [
                'preset' => 'luxury',
                'primary_color' => 'red;background:url(https://evil.test/x)',
                'accent_color' => '#d4af37',
            ])
            ->assertSessionHasErrors('primary_color');

        $this->assertEquals($originalTheme, $project->fresh()->theme_config);
    }

    public function test_health_endpoint_returns_ok_without_calling_gemini(): void
    {
        Http::fake();

        $this->get('/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);

        Http::assertNothingSent();
    }

    public function test_local_asset_driver_stores_and_serves_photo_and_blocks_document_with_404(): void
    {
        Storage::fake('local');
        config(['filesystems.asset_disk' => 'local']);

        $project = Project::create([
            'business_name' => 'Local Disk Cafe',
            'slug' => 'local-disk-cafe',
            'status' => 'ready',
        ]);

        $ingestion = app(SourceIngestionService::class);
        $photo = UploadedFile::fake()->image('hero.jpg');
        $doc = UploadedFile::fake()->createWithContent('menu.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<<>>\n%%EOF");

        $ingestion->ingestUploadedFile($project, $photo, 'photo');
        $ingestion->ingestUploadedFile($project, $doc, 'pdf');

        $photoAsset = ProjectAsset::where('project_id', $project->id)->where('kind', 'photo')->firstOrFail();
        $docAsset = ProjectAsset::where('project_id', $project->id)->where('kind', 'document')->firstOrFail();

        Storage::disk('local')->assertExists($photoAsset->file_path);
        Storage::disk('local')->assertExists($docAsset->file_path);
        $this->assertNull($photoAsset->file_data);
        $this->assertNull($docAsset->file_data);

        $res = $this->get(route('assets.show', $photoAsset));
        $res->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('image/jpeg', (string) $res->headers->get('Content-Type'));

        $this->get(route('assets.show', $docAsset))->assertNotFound();
    }

    public function test_database_asset_driver_stores_bytes_serves_photo_blocks_document_and_feeds_gemini(): void
    {
        Storage::fake('local');
        config([
            'filesystems.asset_disk' => 'database',
            'services.gemini.key' => 'test-key',
        ]);

        $project = Project::create([
            'business_name' => 'Cloud Container Cafe',
            'city' => 'Pune',
            'slug' => 'cloud-container-cafe',
            'status' => 'draft',
        ]);

        $ingestion = app(SourceIngestionService::class);
        $photo = UploadedFile::fake()->image('storefront.png');
        $doc = UploadedFile::fake()->createWithContent('prices.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<<>>\n%%EOF");
        $shot = UploadedFile::fake()->image('ig-bio.png');

        $ingestion->ingestUploadedFile($project, $photo, 'photo');
        $ingestion->ingestUploadedFile($project, $doc, 'pdf');
        $ingestion->ingestUploadedFile($project, $shot, 'screenshot');

        $photoAsset = ProjectAsset::where('project_id', $project->id)->where('kind', 'photo')->firstOrFail();
        $docAsset = ProjectAsset::where('project_id', $project->id)->where('kind', 'document')->firstOrFail();
        $shotAsset = ProjectAsset::where('project_id', $project->id)->where('kind', 'screenshot')->firstOrFail();

        Storage::disk('local')->assertMissing($photoAsset->file_path);
        Storage::disk('local')->assertMissing($docAsset->file_path);
        $this->assertNotEmpty($photoAsset->file_data);
        $this->assertNotEmpty($docAsset->file_data);
        $this->assertStringNotContainsString('file_data', json_encode($photoAsset->toArray()));

        $res = $this->get(route('assets.show', $photoAsset));
        $res->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('image/png', (string) $res->headers->get('Content-Type'));

        $this->get(route('assets.show', $docAsset))->assertNotFound();
        $this->get(route('assets.show', $shotAsset))->assertNotFound();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'candidate_businesses' => [],
                                'facts' => ['business_name' => ['value' => 'Cloud Container Cafe', 'source' => 'prices.pdf']],
                                'conflicts' => [],
                                'missing_fields' => [],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        app(GeminiService::class)->analyzeAndExtractFacts($project);

        Http::assertSent(function (HttpClientRequest $req): bool {
            $json = json_encode($req->data());
            return str_contains($json, 'application\/pdf') && str_contains($json, 'image\/png');
        });
    }
}
