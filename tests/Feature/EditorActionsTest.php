<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectSource;
use App\Models\SiteSection;
use App\Services\WebsiteBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EditorActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_asset_controller_blocks_documents_and_serves_photos_with_nosniff(): void
    {
        Storage::fake('local');

        $project = Project::create([
            'business_name' => 'Apex Dental',
            'slug' => 'apex-dental',
            'status' => 'ready',
        ]);

        $docPath = 'projects/' . $project->id . '/pdf/rates.pdf';
        Storage::disk('local')->put($docPath, '%PDF-1.4 fake');
        $doc = ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'rates.pdf',
            'file_path' => $docPath,
            'mime_type' => 'application/pdf',
            'kind' => 'document',
        ]);

        $photoFile = UploadedFile::fake()->image('clinic.jpg');
        $photoPath = $photoFile->store('projects/' . $project->id . '/photo', 'local');
        $photo = ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'clinic.jpg',
            'file_path' => $photoPath,
            'mime_type' => 'image/jpeg',
            'kind' => 'photo',
        ]);

        $this->get(route('assets.show', $doc))->assertNotFound();

        $res = $this->get(route('assets.show', $photo));
        $res->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_supplement_blocked_social_source_and_edit_all_sections_and_delete_project(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $project = Project::create([
            'business_name' => 'Noor Salon',
            'city' => 'Mumbai',
            'slug' => 'noor-salon',
            'status' => 'needs_clarification',
        ]);

        $social = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'social',
            'label' => 'instagram.com',
            'url' => 'https://instagram.com/noorsalon',
            'status' => 'blocked',
            'error_message' => 'Blocked',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidate_businesses' => [],
                    'facts' => [
                        'business_name' => ['value' => 'Noor Salon', 'source' => 'Owner Pasted Bio'],
                        'phone' => ['value' => '+91 98201 00001', 'source' => 'Owner Pasted Bio'],
                    ],
                    'conflicts' => [],
                    'missing_fields' => [],
                ])]]]]]], 200),
        ]);

        $this->post(route('projects.supplement', $project), [
            'supplemental_notes' => 'Noor Salon Mumbai. Haircut INR 700. Call +91 98201 00001.',
        ])->assertRedirect(route('projects.clarify', $project));

        $this->assertEquals('supplemented', $social->fresh()->status);

        $hero = SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'hero',
            'title' => 'Hero',
            'content' => ['headline' => 'Old'],
            'is_visible' => true,
            'sort_order' => 1,
        ]);

        $services = SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'services',
            'title' => 'Services',
            'content' => ['heading' => 'Menu', 'items' => []],
            'is_visible' => true,
            'sort_order' => 2,
        ]);

        $this->put(route('projects.sections.update', [$project, $hero]), [
            'title' => 'Welcome Hero',
            'is_visible' => '1',
            'badge' => 'Salon',
            'headline' => 'Noor Luxury Salon',
            'subheadline' => 'Mumbai',
            'cta_text' => 'Book Now',
        ])->assertRedirect(route('projects.editor', $project));

        $this->assertEquals('Noor Luxury Salon', $hero->fresh()->content['headline']);

        $this->put(route('projects.sections.update', [$project, $services]), [
            'title' => 'Services',
            'is_visible' => '1',
            'heading' => 'Treatments',
            'item_name' => ['Haircut'],
            'item_description' => ['Precision cut'],
            'item_price' => ['INR 700'],
        ])->assertRedirect(route('projects.editor', $project));

        $this->assertEquals('Haircut', $services->fresh()->content['items'][0]['name']);

        $this->put(route('projects.theme.update', $project), [
            'preset' => 'classic',
            'primary_color' => '#111827',
            'accent_color' => '#b45309',
        ])->assertRedirect(route('projects.editor', $project));

        $this->assertEquals('classic', $project->fresh()->theme_config['preset']);

        $this->delete(route('projects.destroy', $project))
            ->assertRedirect(route('projects.index'));

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }

    public function test_deleting_photo_clears_hero_cover_and_gallery_references_and_handles_missing_file(): void
    {
        Storage::fake('local');

        $project = Project::create([
            'business_name' => 'Aurora Atelier',
            'slug' => 'aurora-atelier',
            'status' => 'ready',
        ]);

        $coverFile = UploadedFile::fake()->image('cover.jpg');
        $coverPath = $coverFile->store("projects/{$project->id}/photo", 'local');
        $coverAsset = ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'cover.jpg',
            'file_path' => $coverPath,
            'mime_type' => 'image/jpeg',
            'kind' => 'photo',
        ]);

        $secondAsset = ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'missing-on-disk.jpg',
            'file_path' => "projects/{$project->id}/photo/missing-on-disk.jpg",
            'mime_type' => 'image/jpeg',
            'kind' => 'photo',
        ]);

        $hero = SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'hero',
            'title' => 'Hero',
            'is_visible' => true,
            'sort_order' => 1,
            'content' => ['headline' => 'Aurora Atelier', 'cover_photo_id' => $coverAsset->id],
        ]);

        $gallery = SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'gallery',
            'title' => 'Gallery',
            'is_visible' => true,
            'sort_order' => 2,
            'content' => ['heading' => 'Photos', 'photo_ids' => [$coverAsset->id, $secondAsset->id]],
        ]);

        Storage::disk('local')->assertExists($coverPath);

        $this->delete(route('projects.photos.delete', [$project, $coverAsset]))
            ->assertRedirect(route('projects.editor', $project));

        $this->assertDatabaseMissing('project_assets', ['id' => $coverAsset->id]);
        Storage::disk('local')->assertMissing($coverPath);
        $this->assertNull($hero->fresh()->content['cover_photo_id']);
        $this->assertSame([$secondAsset->id], $gallery->fresh()->content['photo_ids']);
        $this->assertTrue($gallery->fresh()->is_visible);

        // Missing file on disk still removes the DB row and updates gallery visibility
        $this->delete(route('projects.photos.delete', [$project, $secondAsset]))
            ->assertRedirect(route('projects.editor', $project));

        $this->assertDatabaseMissing('project_assets', ['id' => $secondAsset->id]);
        $this->assertSame([], $gallery->fresh()->content['photo_ids']);
        $this->assertFalse($gallery->fresh()->is_visible);
    }

    public function test_move_section_on_top_or_bottom_keeps_order_unchanged(): void
    {
        $project = Project::create([
            'business_name' => 'Order Check',
            'slug' => 'order-check',
            'status' => 'ready',
        ]);

        $hero = SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'hero',
            'title' => 'Hero',
            'is_visible' => true,
            'sort_order' => 1,
            'content' => ['headline' => 'Order Check'],
        ]);

        $about = SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'about',
            'title' => 'About',
            'is_visible' => true,
            'sort_order' => 2,
            'content' => ['heading' => 'About'],
        ]);

        $this->post(route('projects.sections.move', [$project, $hero]), ['direction' => 'up'])
            ->assertRedirect(route('projects.editor', $project));

        $this->assertSame(1, $hero->fresh()->sort_order);
        $this->assertSame(2, $about->fresh()->sort_order);

        $this->post(route('projects.sections.move', [$project, $about]), ['direction' => 'down'])
            ->assertRedirect(route('projects.editor', $project));

        $this->assertSame(1, $hero->fresh()->sort_order);
        $this->assertSame(2, $about->fresh()->sort_order);
    }

    public function test_two_projects_cannot_end_on_same_slug_and_slug_validation_rules_hold(): void
    {
        $first = Project::createWithUniqueSlug([
            'business_name' => 'Royal Tea House',
            'city' => 'Pune',
            'status' => 'ready',
        ], 'Royal Tea House', 'Pune');

        $second = Project::createWithUniqueSlug([
            'business_name' => 'Royal Tea House',
            'city' => 'Pune',
            'status' => 'ready',
        ], 'Royal Tea House', 'Pune');

        $this->assertNotEquals($first->slug, $second->slug);
        $this->assertEquals('royal-tea-house-pune', $first->slug);
        $this->assertEquals('royal-tea-house-pune-2', $second->slug);

        // Reserved slugs, uppercase/underscore, and >80 chars are rejected
        foreach (Project::RESERVED_SLUGS as $reserved) {
            $this->from(route('projects.editor', $second))
                ->put(route('projects.slug.update', $second), ['slug' => $reserved])
                ->assertSessionHasErrors('slug');
        }

        $this->from(route('projects.editor', $second))
            ->put(route('projects.slug.update', $second), ['slug' => 'Bad_Slug'])
            ->assertSessionHasErrors('slug');

        $this->from(route('projects.editor', $second))
            ->put(route('projects.slug.update', $second), ['slug' => str_repeat('a', 81)])
            ->assertSessionHasErrors('slug');

        $this->from(route('projects.editor', $second))
            ->put(route('projects.slug.update', $second), ['slug' => $first->slug])
            ->assertSessionHasErrors('slug');

        // Reserved base name in generateUniqueSlug avoids reserved slugs and caps at 80 chars
        $reservedGenerated = Project::generateUniqueSlug('Storage');
        $this->assertNotContains($reservedGenerated, Project::RESERVED_SLUGS);
        $longGenerated = Project::generateUniqueSlug(str_repeat('long-business-name ', 10));
        $this->assertLessThanOrEqual(80, strlen($longGenerated));
    }

    public function test_deleting_project_removes_asset_files_and_directory_and_index_avoids_n_plus_one(): void
    {
        Storage::fake('local');

        foreach (['Alpha Studio', 'Beta Studio', 'Gamma Studio'] as $idx => $name) {
            $project = Project::create([
                'business_name' => $name,
                'slug' => 'studio-' . ($idx + 1),
                'status' => 'ready',
            ]);

            $filePath = "projects/{$project->id}/photo/sample.jpg";
            Storage::disk('local')->put($filePath, 'fake-bytes');
            ProjectAsset::create([
                'project_id' => $project->id,
                'original_name' => 'sample.jpg',
                'file_path' => $filePath,
                'mime_type' => 'image/jpeg',
                'kind' => 'photo',
            ]);

            SiteSection::create([
                'project_id' => $project->id,
                'section_key' => 'hero',
                'title' => 'Hero',
                'content' => ['headline' => $name],
                'is_visible' => true,
                'sort_order' => 1,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('projects.index'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $projectQueries = collect($queries)->filter(
            fn (array $q) => str_contains($q['query'], 'from "projects"') || str_contains($q['query'], 'from `projects`')
        );
        $this->assertCount(1, $projectQueries);
        $this->assertCount(1, $queries);

        $target = Project::firstOrFail();
        $dir = "projects/{$target->id}";
        Storage::disk('local')->assertExists("{$dir}/photo/sample.jpg");

        $this->delete(route('projects.destroy', $target))
            ->assertRedirect(route('projects.index'));

        $this->assertFalse(Storage::disk('local')->exists($dir));
    }

    public function test_domain_aware_harmonic_theme_varies_palette_and_layout_by_industry_with_accessible_contrast(): void
    {
        /** @var WebsiteBuilderService $builder */
        $builder = app(WebsiteBuilderService::class);

        $fintech = $builder->buildHarmonicTheme([], [
            'business_name' => 'PayLedger',
            'category' => 'Fintech Payments & Analytics',
        ]);
        $food = $builder->buildHarmonicTheme([], [
            'business_name' => 'SpiceRoute Kitchen',
            'category' => 'Food Delivery & Catering',
        ]);
        $eyewear = $builder->buildHarmonicTheme([], [
            'business_name' => 'ClearView Optical',
            'category' => 'Eyewear & Optometry Retail',
        ]);

        $this->assertSame('bento_tech', $fintech['layout_style']);
        $this->assertSame('geometric', $fintech['font_pairing']);
        $this->assertSame('menu_atelier', $food['layout_style']);
        $this->assertSame('warm_serif', $food['font_pairing']);
        $this->assertSame('catalog_grid', $eyewear['layout_style']);

        $this->assertNotEquals('#d4af37', strtolower($fintech['accent_color']));
        $this->assertNotEquals('#d4af37', strtolower($food['accent_color']));
        $this->assertNotEquals('#d4af37', strtolower($eyewear['accent_color']));

        $this->assertNotEquals($fintech['accent_color'], $food['accent_color']);
        $this->assertNotEquals($food['surface_color'], $fintech['surface_color']);

        foreach ([$fintech, $food, $eyewear] as $theme) {
            $this->assertGreaterThanOrEqual(
                4.5,
                $builder->contrastRatio($theme['text_color'], $theme['surface_color'])
            );
            $this->assertGreaterThanOrEqual(
                4.0,
                $builder->contrastRatio($theme['muted_color'], $theme['surface_color'])
            );
        }
    }

    public function test_updating_layout_style_font_pairing_and_surface_color_renders_dynamically_on_public_site(): void
    {
        $project = Project::create([
            'business_name' => 'PayFlow Cloud',
            'slug' => 'payflow-cloud',
            'city' => 'Bengaluru',
            'status' => 'published',
        ]);

        SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'hero',
            'title' => 'Hero',
            'content' => ['badge' => 'Fintech', 'headline' => 'Instant Treasury', 'subheadline' => 'Built for teams', 'cta_text' => 'Start'],
            'is_visible' => true,
            'sort_order' => 1,
        ]);

        SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'services',
            'title' => 'Services',
            'content' => [
                'heading' => 'Platform',
                'items' => [['name' => 'API Payouts', 'description' => 'Fast bank rails', 'price' => 'INR 999']],
            ],
            'is_visible' => true,
            'sort_order' => 2,
        ]);

        $this->put(route('projects.theme.update', $project), [
            'preset' => 'bold',
            'layout_style' => 'bento_tech',
            'font_pairing' => 'geometric',
            'primary_color' => '#0f172a',
            'accent_color' => '#10b981',
            'surface_color' => '#0b1120',
        ])->assertRedirect(route('projects.editor', $project));

        $fintechPreview = $this->get(route('sites.show', $project->slug));
        $fintechPreview->assertOk();
        $fintechPreview->assertSee('data-layout="bento_tech"', false);
        $fintechPreview->assertSee('--brand-accent: #10b981', false);
        $fintechPreview->assertSee('--surface-bg: #0b1120', false);
        $fintechPreview->assertSee('Space Grotesk', false);
        $fintechPreview->assertDontSee('#d4af37', false);

        $this->put(route('projects.theme.update', $project), [
            'preset' => 'warm',
            'layout_style' => 'menu_atelier',
            'font_pairing' => 'warm_serif',
            'primary_color' => '#431407',
            'accent_color' => '#c2410c',
        ])->assertRedirect(route('projects.editor', $project));

        $foodPreview = $this->get(route('sites.show', $project->slug));
        $foodPreview->assertOk();
        $foodPreview->assertSee('data-layout="menu_atelier"', false);
        $foodPreview->assertSee('--brand-accent: #c2410c', false);
        $foodPreview->assertSee('Fraunces', false);
        $foodPreview->assertDontSee('#09090b', false);
    }

    public function test_unified_attachments_accepts_multiple_mixed_files_and_exposes_remove_controls(): void
    {
        Storage::fake('local');
        config(['services.gemini.key' => 'test-key']);

        $home = $this->get(route('projects.index'));
        $home->assertOk();
        $home->assertSee('name="attachments[]"', false);
        $home->assertSee('multiFileUploader()', false);
        $home->assertSee('removeFile(item.id)', false);
        $home->assertSee('clearAll()', false);

        // SVG still rejected inside unified attachments[]
        $svg = UploadedFile::fake()->createWithContent('bad.svg', '<svg><script>alert(1)</script></svg>');
        $this->post(route('projects.store'), [
            'business_name' => 'Unsafe SVG Check',
            'attachments' => [$svg],
        ])->assertSessionHasErrors('attachments.0');
        $this->assertDatabaseCount('projects', 0);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidate_businesses' => [],
                    'facts' => [
                        'business_name' => ['value' => 'Vista Eyewear', 'source' => 'rates.csv'],
                        'city' => ['value' => 'Mumbai', 'source' => 'brochure.docx'],
                        'phone' => ['value' => '+91 98201 55555', 'source' => 'brochure.docx'],
                    ],
                    'conflicts' => [],
                    'missing_fields' => [],
                ])]]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'theme' => ['preset' => 'modern', 'layout_style' => 'catalog_grid', 'font_pairing' => 'geometric', 'primary_color' => '#000042', 'accent_color' => '#00b4d8'],
                    'section_order' => ['hero', 'about', 'services', 'gallery', 'contact'],
                    'sections' => [
                        'hero' => ['title' => 'Hero', 'is_visible' => true, 'content' => ['badge' => 'Optical', 'headline' => 'Vista Eyewear', 'subheadline' => 'Mumbai', 'cta_text' => 'Call', 'cta_target' => '#contact', 'cover_photo_id' => null]],
                        'about' => ['title' => 'About', 'is_visible' => true, 'content' => ['heading' => 'Story', 'story' => 'Mumbai optical studio.', 'highlights' => []]],
                        'services' => ['title' => 'Services', 'is_visible' => true, 'content' => ['heading' => 'Rates', 'subtitle' => '', 'items' => [['name' => 'Eye Exam', 'description' => 'Free test', 'price' => 'INR 0']]]],
                        'gallery' => ['title' => 'Gallery', 'is_visible' => true, 'content' => ['heading' => 'Photos', 'subtitle' => '', 'photo_ids' => []]],
                        'contact' => ['title' => 'Contact', 'is_visible' => true, 'content' => ['heading' => 'Visit', 'phone' => '+91 98201 55555', 'email' => '', 'address' => '', 'city' => 'Mumbai', 'hours' => '', 'website' => '', 'google_business_url' => '', 'social_links' => []]],
                    ],
                ])]]]]]], 200),
        ]);

        // Create valid DOCX in temp path
        $docxTmp = tempnam(sys_get_temp_dir(), 'test_docx_');
        $zip = new \ZipArchive();
        $zip->open($docxTmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>Vista Eyewear Mumbai Phone +91 98201 55555</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $docxBytes = (string) file_get_contents($docxTmp);
        @unlink($docxTmp);

        $photo = UploadedFile::fake()->image('storefront.jpg');
        $pdf = UploadedFile::fake()->createWithContent('menu.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        $csv = UploadedFile::fake()->createWithContent('rates.csv', "Service,Price\nEye Exam,INR 0\n");
        $docx = UploadedFile::fake()->createWithContent('brochure.docx', $docxBytes);

        $this->post(route('projects.store'), [
            'business_name' => 'Vista Eyewear',
            'city' => 'Mumbai',
            'attachments' => [$photo, $pdf, $csv, $docx],
        ])->assertRedirect();

        $project = Project::where('business_name', 'Vista Eyewear')->firstOrFail();

        $this->assertSame(1, $project->photos()->count());
        $this->assertSame(3, $project->assets()->where('kind', 'document')->count());
        $this->assertDatabaseHas('project_sources', [
            'project_id' => $project->id,
            'type' => 'price_list',
            'label' => 'brochure.docx',
            'status' => 'fetched',
        ]);
        $docxSource = $project->sources()->where('label', 'brochure.docx')->firstOrFail();
        $this->assertStringContainsString('Vista Eyewear Mumbai Phone +91 98201 55555', (string) $docxSource->extracted_text);
    }
}
