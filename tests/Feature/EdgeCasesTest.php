<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\SourceIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_submission_is_rejected(): void
    {
        $this->post(route('projects.store'), [])
            ->assertSessionHasErrors('business_name');

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_multiple_businesses_disambiguation_and_targeted_research(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $this->app->instance(SourceIngestionService::class, new SourceIngestionService(fn () => ['93.184.216.34']));

        Http::fake([
            'https://royalcafe-bandra.example/*' => Http::response('<html><title>Royal Cafe Bandra</title><body>Authentic espresso bar in Bandra West. Call 9820012345</body></html>', 200),
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Found 2 Royal Cafes in Mumbai.']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidate_businesses' => [
                        ['name' => 'Royal Cafe Fort', 'category' => 'Cafe', 'address' => 'Fort, Mumbai', 'phone' => '9810000001', 'website' => null, 'summary' => 'Branch 1', 'source' => 'Web Search'],
                        ['name' => 'Royal Cafe Bandra', 'category' => 'Espresso Bar', 'address' => 'Pali Hill, Bandra', 'phone' => '9820012345', 'website' => 'https://royalcafe-bandra.example/about', 'summary' => 'Branch 2', 'source' => 'Web Search'],
                    ],
                    'facts' => ['business_name' => ['value' => 'Royal Cafe', 'source' => 'User Input']],
                    'conflicts' => [],
                    'missing_fields' => [],
                ])]]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Targeted search for Royal Cafe Bandra.']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidate_businesses' => [],
                    'facts' => [
                        'business_name' => ['value' => 'Royal Cafe Bandra', 'source' => 'Website'],
                        'category' => ['value' => 'Espresso Bar', 'source' => 'Web Search'],
                        'description' => ['value' => 'Authentic espresso bar in Bandra West.', 'source' => 'Website'],
                        'address' => ['value' => 'Pali Hill, Bandra', 'source' => 'Web Search'],
                        'city' => ['value' => 'Mumbai', 'source' => 'User Input'],
                        'phone' => ['value' => '9820012345', 'source' => 'Website'],
                        'email' => ['value' => null, 'source' => null],
                        'website' => ['value' => 'https://royalcafe-bandra.example/about', 'source' => 'Web Search'],
                        'hours' => ['value' => null, 'source' => null],
                        'services' => [],
                        'highlights' => [],
                    ],
                    'conflicts' => [],
                    'missing_fields' => [],
                ])]]]]]], 200),
        ]);

        $this->post(route('projects.store'), [
            'business_name' => 'Royal Cafe',
            'city' => 'Mumbai',
        ])->assertRedirect();

        $project = Project::firstOrFail();
        $this->assertEquals('needs_clarification', $project->status);
        $this->assertCount(2, $project->extracted_analysis['candidate_businesses']);

        $this->post(route('projects.select_candidate', $project), [
            'candidate_index' => 1,
        ])->assertRedirect(route('projects.clarify', $project));

        $project->refresh();
        $this->assertEquals('Royal Cafe Bandra', $project->business_name);
        $this->assertEmpty($project->extracted_analysis['candidate_businesses']);
        $this->assertDatabaseHas('project_sources', [
            'project_id' => $project->id,
            'url' => 'https://royalcafe-bandra.example/about',
            'status' => 'fetched',
        ]);
    }

    public function test_deterministic_guardrail_blocks_ai_hallucinated_contact_and_services_and_supports_editor_controls(): void
    {
        config(['services.gemini.key' => 'test-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Research text']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidate_businesses' => [],
                    'facts' => [
                        'business_name' => ['value' => 'Veritas Studio', 'source' => 'User Input'],
                        'city' => ['value' => 'Delhi', 'source' => 'User Input'],
                        'phone' => ['value' => '9876543210', 'source' => 'User Input'],
                    ],
                    'conflicts' => [],
                    'missing_fields' => [],
                ])]]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'theme' => ['preset' => 'luxury', 'primary_color' => '#09090b', 'accent_color' => '#d4af37'],
                    'sections' => [
                        'hero' => ['title' => 'Hero', 'is_visible' => true, 'content' => ['badge' => 'Studio', 'headline' => 'Veritas Studio', 'subheadline' => 'Crafted in Delhi', 'cta_text' => 'Contact', 'cta_target' => '#contact', 'cover_photo_id' => 9999]],
                        'about' => ['title' => 'About', 'is_visible' => true, 'content' => ['heading' => 'About', 'story' => 'Studio in Delhi.', 'highlights' => []]],
                        'services' => ['title' => 'Services', 'is_visible' => true, 'content' => ['heading' => 'Fake Services', 'subtitle' => '', 'items' => [['name' => 'Hallucinated Package', 'description' => 'Fake', 'price' => '$999']]]],
                        'gallery' => ['title' => 'Gallery', 'is_visible' => true, 'content' => ['heading' => 'Photos', 'subtitle' => '', 'photo_ids' => [9999]]],
                        'contact' => ['title' => 'Contact', 'is_visible' => true, 'content' => ['heading' => 'Visit Us', 'phone' => '0000000000', 'email' => 'hallucinated@fake.com', 'address' => '123 Fake Street', 'city' => 'Delhi', 'hours' => '24/7 Fake', 'website' => '', 'google_business_url' => '', 'social_links' => []]],
                    ],
                ])]]]]]], 200),
        ]);

        $photo = UploadedFile::fake()->image('studio.jpg');
        $this->post(route('projects.store'), [
            'business_name' => 'Veritas Studio',
            'city' => 'Delhi',
            'notes' => 'Phone: 9876543210',
            'photos' => [$photo],
        ])->assertRedirect();

        $project = Project::firstOrFail();
        $contact = $project->sections()->where('section_key', 'contact')->firstOrFail();
        $services = $project->sections()->where('section_key', 'services')->firstOrFail();

        // Guardrail must enforce exact verified phone & omit unverified email/address/services
        $this->assertEquals('9876543210', $contact->content['phone']);
        $this->assertEquals('', $contact->content['email']);
        $this->assertEquals('', $contact->content['address']);
        $this->assertFalse($services->is_visible);
        $this->assertEmpty($services->content['items']);

        // Section reorder + custom slug + publish + unpublish check
        $about = $project->sections()->where('section_key', 'about')->firstOrFail();
        $initialOrder = $about->sort_order;
        $this->post(route('projects.sections.move', [$project, $about]), ['direction' => 'down'])
            ->assertRedirect(route('projects.editor', $project));
        $this->assertGreaterThan($initialOrder, $about->fresh()->sort_order);

        $this->put(route('projects.slug.update', $project), ['slug' => 'veritas-delhi-official'])
            ->assertRedirect(route('projects.editor', $project));
        $this->assertEquals('veritas-delhi-official', $project->fresh()->slug);

        $this->post(route('projects.publish', $project));
        $this->get(route('sites.show', 'veritas-delhi-official'))
            ->assertOk()
            ->assertSee('9876543210')
            ->assertDontSee('hallucinated@fake.com')
            ->assertDontSee('123 Fake Street')
            ->assertDontSee('Hallucinated Package')
            ->assertSee('application/ld+json', false);

        // Delete uploaded photo cleans up gallery & hero cover reference
        $asset = $project->photos()->firstOrFail();
        $this->delete(route('projects.photos.delete', [$project, $asset]))
            ->assertRedirect(route('projects.editor', $project));
        $this->assertCount(0, $project->fresh()->photos);

        // Unpublish makes public route return 404 while preview remains 200
        $this->post(route('projects.unpublish', $project));
        $this->get(route('sites.show', 'veritas-delhi-official'))->assertNotFound();
        $this->get(route('projects.preview', $project))->assertOk();
    }
}
