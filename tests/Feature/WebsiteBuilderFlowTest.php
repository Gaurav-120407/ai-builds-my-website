<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectSource;
use App\Services\SourceIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteBuilderFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_workflow_handles_blocked_social_conflicts_edit_and_publish(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $this->app->instance(SourceIngestionService::class, new SourceIngestionService(fn () => ['93.184.216.34']));

        Http::fake([
            'https://instagram.com/*' => Http::response('<html><body>Log in to Instagram</body></html>', 403),
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => 'Found Sharma Bakery in Pune. Phone 9811111111 on web.']]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode([
                            'candidate_businesses' => [],
                            'facts' => [
                                'business_name' => ['value' => 'Sharma Bakery', 'source' => 'User Input'],
                                'tagline' => ['value' => 'Fresh Bread Daily', 'source' => 'Price List'],
                                'category' => ['value' => 'Bakery', 'source' => 'Web Search'],
                                'description' => ['value' => 'Neighborhood bakery in Pune.', 'source' => 'Web Search'],
                                'address' => ['value' => '12 MG Road', 'source' => 'Web Search'],
                                'city' => ['value' => 'Pune', 'source' => 'User Input'],
                                'phone' => ['value' => null, 'source' => null],
                                'email' => ['value' => null, 'source' => null],
                                'website' => ['value' => null, 'source' => null],
                                'hours' => ['value' => '8 AM - 9 PM', 'source' => 'Price List'],
                                'services' => [
                                    ['name' => 'Sourdough Loaf', 'description' => 'Artisan loaf', 'price' => 'INR 180', 'source' => 'Price List'],
                                ],
                                'highlights' => [
                                    ['text' => 'Freshly baked every morning', 'source' => 'Price List'],
                                ],
                            ],
                            'conflicts' => [[
                                'field' => 'phone',
                                'label' => 'Phone Number',
                                'options' => [
                                    ['value' => '9811111111', 'source' => 'Web Search'],
                                    ['value' => '9822222222', 'source' => 'Price List'],
                                ],
                            ]],
                            'missing_fields' => [],
                        ])]]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode([
                            'theme' => ['preset' => 'warm', 'primary_color' => '#451a03', 'accent_color' => '#d97706'],
                            'sections' => [
                                'hero' => [
                                    'title' => 'Hero',
                                    'is_visible' => true,
                                    'content' => [
                                        'badge' => 'Bakery',
                                        'headline' => 'Sharma Bakery',
                                        'subheadline' => 'Fresh Bread Daily',
                                        'cta_text' => 'Call Us',
                                        'cta_target' => '#contact',
                                        'cover_photo_id' => null,
                                    ],
                                ],
                                'about' => [
                                    'title' => 'About Us',
                                    'is_visible' => true,
                                    'content' => [
                                        'heading' => 'About Sharma Bakery',
                                        'story' => 'Neighborhood bakery in Pune.',
                                        'highlights' => ['Freshly baked every morning'],
                                    ],
                                ],
                                'services' => [
                                    'title' => 'Services & Pricing',
                                    'is_visible' => true,
                                    'content' => [
                                        'heading' => 'Menu',
                                        'subtitle' => '',
                                        'items' => [['name' => 'Sourdough Loaf', 'description' => 'Artisan loaf', 'price' => 'INR 180']],
                                    ],
                                ],
                                'gallery' => [
                                    'title' => 'Gallery',
                                    'is_visible' => false,
                                    'content' => ['heading' => 'Photos', 'subtitle' => '', 'photo_ids' => []],
                                ],
                                'contact' => [
                                    'title' => 'Contact & Hours',
                                    'is_visible' => true,
                                    'content' => [
                                        'heading' => 'Visit Us',
                                        'phone' => '9822222222',
                                        'email' => '',
                                        'address' => '12 MG Road',
                                        'city' => 'Pune',
                                        'hours' => '8 AM - 9 PM',
                                        'website' => '',
                                        'google_business_url' => '',
                                        'social_links' => ['https://instagram.com/sharmabakery'],
                                    ],
                                ],
                            ],
                        ])]]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode([
                            'badge' => 'Pune Bakery',
                            'headline' => 'Fresh Artisan Bakes at Sharma Bakery',
                            'subheadline' => 'Fresh Bread Daily',
                            'cta_text' => 'Contact Us',
                            'cta_target' => '#contact',
                            'cover_photo_id' => null,
                        ])]]],
                    ]],
                ], 200),
        ]);

        $priceList = UploadedFile::fake()->createWithContent('prices.txt', "Sourdough Loaf - INR 180\nPhone: 9822222222");

        $response = $this->post(route('projects.store'), [
            'business_name' => 'Sharma Bakery',
            'city' => 'Pune',
            'social_links_text' => 'https://instagram.com/sharmabakery',
            'documents' => [$priceList],
        ]);

        $project = Project::firstOrFail();
        $response->assertRedirect(route('projects.clarify', $project));
        $this->assertEquals('needs_clarification', $project->status);
        $this->assertEquals('blocked', ProjectSource::where('project_id', $project->id)->where('type', 'social')->value('status'));

        $this->post(route('projects.clarify.confirm', $project), [
            'business_name' => 'Sharma Bakery',
            'city' => 'Pune',
            'address' => '12 MG Road',
            'hours' => '8 AM - 9 PM',
            'conflicts' => ['phone' => '9822222222'],
            'services_name' => ['Sourdough Loaf'],
            'services_description' => ['Artisan loaf'],
            'services_price' => ['INR 180'],
        ])->assertRedirect(route('projects.editor', $project));

        $hero = $project->sections()->where('section_key', 'hero')->firstOrFail();
        $this->post(route('projects.sections.regenerate', [$project, $hero]), [
            'instruction' => 'Make headline warmer',
        ])->assertRedirect(route('projects.editor', $project));

        $this->assertEquals('Fresh Artisan Bakes at Sharma Bakery', $hero->fresh()->content['headline']);

        $this->post(route('projects.publish', $project))
            ->assertRedirect(route('projects.editor', $project));

        $this->get(route('sites.show', $project->fresh()->slug))
            ->assertOk()
            ->assertSee('Fresh Artisan Bakes at Sharma Bakery')
            ->assertSee('9822222222')
            ->assertSee('Sourdough Loaf');
    }

    public function test_accepts_any_mix_without_business_name_and_allows_photo_upload_in_editor(): void
    {
        config(['services.gemini.key' => 'test-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Research found Cafe Bloom in Mumbai.']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidate_businesses' => [],
                    'facts' => [
                        'business_name' => ['value' => 'Cafe Bloom', 'source' => 'Menu'],
                        'tagline' => ['value' => null, 'source' => null],
                        'category' => ['value' => 'Cafe', 'source' => 'Menu'],
                        'description' => ['value' => 'Cozy cafe in Bandra.', 'source' => 'Menu'],
                        'address' => ['value' => 'Bandra West', 'source' => 'Menu'],
                        'city' => ['value' => 'Mumbai', 'source' => 'Menu'],
                        'phone' => ['value' => '9900000000', 'source' => 'Menu'],
                        'email' => ['value' => null, 'source' => null],
                        'website' => ['value' => null, 'source' => null],
                        'hours' => ['value' => '9 AM - 10 PM', 'source' => 'Menu'],
                        'services' => [],
                        'highlights' => [],
                    ],
                    'conflicts' => [],
                    'missing_fields' => [],
                ])]]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'theme' => ['preset' => 'modern', 'primary_color' => '#0f172a', 'accent_color' => '#2563eb'],
                    'sections' => [
                        'hero' => ['title' => 'Hero', 'is_visible' => true, 'content' => ['badge' => 'Cafe', 'headline' => 'Cafe Bloom', 'subheadline' => 'Cozy cafe in Bandra.', 'cta_text' => 'Call Us', 'cta_target' => '#contact', 'cover_photo_id' => null]],
                        'about' => ['title' => 'About', 'is_visible' => true, 'content' => ['heading' => 'About', 'story' => 'Cozy cafe in Bandra.', 'highlights' => []]],
                        'services' => ['title' => 'Services', 'is_visible' => false, 'content' => ['heading' => 'Menu', 'subtitle' => '', 'items' => []]],
                        'gallery' => ['title' => 'Gallery', 'is_visible' => false, 'content' => ['heading' => 'Photos', 'subtitle' => '', 'photo_ids' => []]],
                        'contact' => ['title' => 'Contact', 'is_visible' => true, 'content' => ['heading' => 'Contact', 'phone' => '9900000000', 'email' => '', 'address' => 'Bandra West', 'city' => 'Mumbai', 'hours' => '9 AM - 10 PM', 'website' => '', 'google_business_url' => '', 'social_links' => []]],
                    ],
                ])]]]]]], 200),
        ]);

        $menu = UploadedFile::fake()->createWithContent('menu.txt', 'Cafe Bloom, Bandra West, Mumbai. Phone 9900000000.');

        $this->post(route('projects.store'), [
            'documents' => [$menu],
        ])->assertRedirect();

        $project = Project::firstOrFail();
        $this->assertEquals('Cafe Bloom', $project->business_name);

        $photo = UploadedFile::fake()->image('cafe.jpg');
        $this->post(route('projects.photos.upload', $project), [
            'photos' => [$photo],
        ])->assertRedirect(route('projects.editor', $project));

        $this->assertCount(1, $project->fresh()->photos);
        $this->assertTrue($project->sections()->where('section_key', 'gallery')->firstOrFail()->is_visible);
    }
}
