<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectSource;
use App\Models\SiteSection;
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
}
