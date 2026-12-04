<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectSource;
use App\Models\SiteSection;
use App\Services\SourceIngestionService;
use App\Services\WebsiteBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoldenRuleEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_phone_numbers_stay_on_clarify_until_chosen_and_public_site_shows_only_chosen(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $project = Project::create([
            'business_name' => 'Spice Garden',
            'city' => 'Mumbai',
            'slug' => 'spice-garden-mumbai',
            'status' => 'needs_clarification',
            'extracted_analysis' => [
                'candidate_businesses' => [],
                'facts' => [
                    'business_name' => ['value' => 'Spice Garden', 'source' => 'User Input'],
                    'city' => ['value' => 'Mumbai', 'source' => 'User Input'],
                    'description' => ['value' => 'Coastal kitchen since 1998 with 12 seats.', 'source' => 'Menu PDF'],
                ],
                'conflicts' => [[
                    'field' => 'phone',
                    'label' => 'Phone Number',
                    'options' => [
                        ['value' => '9811111111', 'source' => 'Website'],
                        ['value' => '9822222222', 'source' => 'Menu PDF'],
                    ],
                ]],
                'missing_fields' => [],
            ],
        ]);

        // Unresolved phone conflict must be rejected and keep project on clarify
        $this->from(route('projects.clarify', $project))
            ->post(route('projects.clarify.confirm', $project), [
                'business_name' => 'Spice Garden',
                'city' => 'Mumbai',
                'description' => 'Coastal kitchen since 1998 with 12 seats.',
            ])
            ->assertSessionHasErrors('conflicts.phone');

        $this->assertEquals('needs_clarification', $project->fresh()->status);
        $this->assertDatabaseCount('site_sections', 0);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'theme' => ['preset' => 'luxury', 'primary_color' => '#09090b', 'accent_color' => '#d4af37'],
                        'sections' => [
                            'hero' => ['title' => 'Hero', 'is_visible' => true, 'content' => ['badge' => '', 'headline' => 'Spice Garden', 'subheadline' => 'Coastal kitchen since 1998 with 12 seats.', 'cta_text' => 'Call', 'cta_target' => '#contact', 'cover_photo_id' => null]],
                            'about' => ['title' => 'About', 'is_visible' => true, 'content' => ['heading' => 'About', 'story' => 'Coastal kitchen since 1998 with 12 seats.', 'highlights' => []]],
                            'services' => ['title' => 'Services', 'is_visible' => false, 'content' => ['heading' => 'Menu', 'subtitle' => '', 'items' => []]],
                            'gallery' => ['title' => 'Gallery', 'is_visible' => false, 'content' => ['heading' => 'Gallery', 'subtitle' => '', 'photo_ids' => []]],
                            'contact' => ['title' => 'Contact', 'is_visible' => true, 'content' => ['heading' => 'Contact', 'phone' => '9811111111', 'email' => '', 'address' => '', 'city' => 'Mumbai', 'hours' => '9-5', 'website' => '', 'google_business_url' => '', 'social_links' => []]],
                        ],
                    ])]]],
                ]],
            ], 200),
        ]);

        // Choose second phone number & leave hours empty
        $this->post(route('projects.clarify.confirm', $project), [
            'business_name' => 'Spice Garden',
            'city' => 'Mumbai',
            'description' => 'Coastal kitchen since 1998 with 12 seats.',
            'conflicts' => ['phone' => '9822222222'],
        ])->assertRedirect(route('projects.editor', $project));

        $this->post(route('projects.publish', $project));

        // Empty hours omitted; years ("since 1998") and counts ("12 seats") preserved; only chosen phone shown
        $this->get(route('sites.show', $project->fresh()->slug))
            ->assertOk()
            ->assertSee('9822222222')
            ->assertDontSee('9811111111')
            ->assertSee('since 1998')
            ->assertSee('12 seats')
            ->assertDontSee('>Hours<', false);

        $this->assertNull($project->fresh()->verified_facts['hours']);
    }

    public function test_business_name_conflict_updates_project_name_and_preserves_custom_slug_when_customized(): void
    {
        config(['services.gemini.key' => 'test-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'theme' => ['preset' => 'luxury', 'primary_color' => '#09090b', 'accent_color' => '#d4af37'],
                        'sections' => [
                            'hero' => ['title' => 'Hero', 'is_visible' => true, 'content' => ['badge' => '', 'headline' => 'Bombay Roast House', 'subheadline' => 'Mumbai', 'cta_text' => 'Contact', 'cta_target' => '#contact', 'cover_photo_id' => null]],
                            'about' => ['title' => 'About', 'is_visible' => true, 'content' => ['heading' => 'About', 'story' => '', 'highlights' => []]],
                            'services' => ['title' => 'Services', 'is_visible' => false, 'content' => ['heading' => 'Menu', 'subtitle' => '', 'items' => []]],
                            'gallery' => ['title' => 'Gallery', 'is_visible' => false, 'content' => ['heading' => 'Gallery', 'subtitle' => '', 'photo_ids' => []]],
                            'contact' => ['title' => 'Contact', 'is_visible' => true, 'content' => ['heading' => 'Contact']],
                        ],
                    ])]]],
                ]],
            ], 200),
        ]);

        $project = Project::create([
            'business_name' => 'Roast House',
            'city' => 'Mumbai',
            'slug' => 'my-custom-roast',
            'status' => 'needs_clarification',
            'theme_config' => ['preset' => 'luxury', 'primary_color' => '#09090b', 'accent_color' => '#d4af37', 'slug_customized' => true],
            'extracted_analysis' => [
                'candidate_businesses' => [],
                'facts' => [],
                'conflicts' => [[
                    'field' => 'business_name',
                    'label' => 'Business Name',
                    'options' => [
                        ['value' => 'Roast House', 'source' => 'Instagram'],
                        ['value' => 'Bombay Roast House', 'source' => 'Google Business'],
                    ],
                ]],
                'missing_fields' => [],
            ],
        ]);

        $this->post(route('projects.clarify.confirm', $project), [
            'business_name' => 'Roast House',
            'city' => 'Mumbai',
            'conflicts' => ['business_name' => 'Bombay Roast House'],
        ])->assertRedirect(route('projects.editor', $project));

        $project->refresh();
        $this->assertEquals('Bombay Roast House', $project->business_name);
        $this->assertEquals('my-custom-roast', $project->slug);

        // Without description in verified_facts or notes, about text must be confirmed name and city only
        $about = $project->sections()->where('section_key', 'about')->firstOrFail();
        $this->assertEquals('Bombay Roast House, Mumbai', $about->content['story']);
    }

    public function test_two_service_lists_conflict_rejects_unchosen_list_and_locks_confirmed_list(): void
    {
        config(['services.gemini.key' => 'test-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'theme' => ['preset' => 'luxury', 'primary_color' => '#09090b', 'accent_color' => '#d4af37'],
                        'sections' => [
                            'hero' => ['title' => 'Hero', 'is_visible' => true, 'content' => ['badge' => '', 'headline' => 'Lotus Spa', 'subheadline' => 'Mumbai', 'cta_text' => 'Book', 'cta_target' => '#contact', 'cover_photo_id' => null]],
                            'about' => ['title' => 'About', 'is_visible' => true, 'content' => ['heading' => 'About', 'story' => 'Lotus Spa, Mumbai', 'highlights' => []]],
                            // Model attempts to output rejected item + invented price
                            'services' => ['title' => 'Services', 'is_visible' => true, 'content' => [
                                'heading' => 'Treatments',
                                'subtitle' => '',
                                'items' => [
                                    ['name' => 'Rejected Old Facial', 'description' => 'From stale site', 'price' => 'INR 9999'],
                                    ['name' => 'Invented Massage', 'description' => 'Hallucinated', 'price' => 'INR 5000'],
                                ],
                            ]],
                            'gallery' => ['title' => 'Gallery', 'is_visible' => false, 'content' => ['heading' => 'Gallery', 'subtitle' => '', 'photo_ids' => []]],
                            'contact' => ['title' => 'Contact', 'is_visible' => true, 'content' => ['heading' => 'Contact']],
                        ],
                    ])]]],
                ]],
            ], 200),
        ]);

        $project = Project::create([
            'business_name' => 'Lotus Spa',
            'city' => 'Mumbai',
            'slug' => 'lotus-spa-mumbai',
            'status' => 'needs_clarification',
            'extracted_analysis' => [
                'candidate_businesses' => [],
                'facts' => [],
                'conflicts' => [[
                    'field' => 'services',
                    'label' => 'Services & Pricing',
                    'options' => [
                        [
                            'value' => [['name' => 'Swedish Massage', 'description' => '60 mins', 'price' => 'INR 2500']],
                            'source' => 'Menu PDF',
                        ],
                        [
                            'value' => [['name' => 'Rejected Old Facial', 'description' => 'From stale site', 'price' => 'INR 9999']],
                            'source' => 'Old Directory',
                        ],
                    ],
                ]],
                'missing_fields' => [],
            ],
        ]);

        $this->post(route('projects.clarify.confirm', $project), [
            'business_name' => 'Lotus Spa',
            'city' => 'Mumbai',
            'conflicts' => ['services' => '0'],
        ])->assertRedirect(route('projects.editor', $project));

        $services = $project->sections()->where('section_key', 'services')->firstOrFail();
        $names = collect($services->content['items'])->pluck('name')->all();
        $this->assertEquals(['Swedish Massage'], $names);
        $this->assertNotContains('Rejected Old Facial', $names);
        $this->assertNotContains('Invented Massage', $names);
    }

    public function test_supplementing_blocked_social_source_clears_block_and_unblocks_discovery(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $project = Project::create([
            'business_name' => 'Velvet Bakehouse',
            'city' => 'Mumbai',
            'slug' => 'velvet-bakehouse',
            'status' => 'needs_clarification',
        ]);

        ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'social',
            'label' => 'instagram.com',
            'url' => 'https://instagram.com/velvetbakehouse',
            'status' => 'blocked',
            'error_message' => 'Blocked',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'candidate_businesses' => [],
                        'facts' => [
                            'business_name' => ['value' => 'Velvet Bakehouse', 'source' => 'Owner Pasted Bio'],
                            'city' => ['value' => 'Mumbai', 'source' => 'User Input'],
                        ],
                        'conflicts' => [],
                        'missing_fields' => [],
                    ])]]],
                ]],
            ], 200),
        ]);

        $screenshot = UploadedFile::fake()->image('ig-bio.png');
        $this->post(route('projects.supplement', $project), [
            'screenshots' => [$screenshot],
        ])->assertRedirect(route('projects.clarify', $project));

        $project->refresh();
        $this->assertFalse(app(WebsiteBuilderService::class)->hasUnresolvedBlockedSources($project));
        $this->assertFalse(app(WebsiteBuilderService::class)->needsClarification($project));
        $this->assertEquals('ready', $project->status);
    }

    public function test_selecting_candidate_a_drops_candidate_b_phone_from_verified_facts(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $this->app->instance(SourceIngestionService::class, new SourceIngestionService(fn () => ['93.184.216.34']));

        Http::fake([
            'https://cand-a.example/*' => Http::response('<html><title>Alpha Dental</title><body>Alpha Dental Mumbai Call 9800000001</body></html>', 200),
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Found Alpha Dental A (9800000001) and Alpha Dental B (9800000002)']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidate_businesses' => [
                        ['name' => 'Alpha Dental A', 'category' => 'Dental', 'address' => 'Andheri', 'phone' => '9800000001', 'website' => 'https://cand-a.example/home', 'summary' => 'Andheri clinic', 'source' => 'Web Search'],
                        ['name' => 'Alpha Dental B', 'category' => 'Dental', 'address' => 'Colaba', 'phone' => '9800000002', 'website' => 'https://cand-b.example/home', 'summary' => 'Colaba clinic', 'source' => 'Web Search'],
                    ],
                    'facts' => ['business_name' => ['value' => 'Alpha Dental', 'source' => 'User Input'], 'phone' => ['value' => '9800000002', 'source' => 'Candidate B']],
                    'conflicts' => [],
                    'missing_fields' => [],
                ])]]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Alpha Dental A at Andheri, phone 9800000001.']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidate_businesses' => [],
                    'facts' => [
                        'business_name' => ['value' => 'Alpha Dental A', 'source' => 'Website'],
                        'address' => ['value' => 'Andheri', 'source' => 'Web Search'],
                        'city' => ['value' => 'Mumbai', 'source' => 'User Input'],
                        'phone' => ['value' => '9800000001', 'source' => 'Website'],
                        'website' => ['value' => 'https://cand-a.example/home', 'source' => 'Web Search'],
                    ],
                    'conflicts' => [],
                    'missing_fields' => [],
                ])]]]]]], 200),
        ]);

        $this->post(route('projects.store'), [
            'business_name' => 'Alpha Dental',
            'city' => 'Mumbai',
        ])->assertRedirect();

        $project = Project::firstOrFail();

        $this->post(route('projects.select_candidate', $project), [
            'candidate_index' => 0,
        ])->assertRedirect(route('projects.clarify', $project));

        $project->refresh();
        $defaults = app(WebsiteBuilderService::class)->extractVerifiedDefaults($project, $project->extracted_analysis);
        $this->assertEquals('9800000001', $defaults['phone']);
        $this->assertNotEquals('9800000002', $defaults['phone']);
        $this->assertDatabaseMissing('project_sources', [
            'project_id' => $project->id,
            'url' => 'https://cand-b.example/home',
        ]);
    }

    public function test_regenerate_section_strips_injected_phone_and_editor_syncs_and_guards_contact(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $project = Project::create([
            'business_name' => 'Metro Gym',
            'city' => 'Mumbai',
            'slug' => 'metro-gym',
            'status' => 'ready',
            'verified_facts' => [
                'business_name' => 'Metro Gym',
                'city' => 'Mumbai',
                'description' => 'Strength club since 1998 with 12 seats in the lounge.',
                'phone' => '9812345678',
                'email' => null,
                'hours' => null,
                'services' => [['name' => 'Monthly Pass', 'description' => 'Full access', 'price' => 'INR 1500']],
            ],
        ]);

        $hero = SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'hero',
            'title' => 'Hero',
            'is_visible' => true,
            'sort_order' => 1,
            'content' => ['badge' => 'Gym', 'headline' => 'Metro Gym', 'subheadline' => 'Strength club since 1998', 'cta_text' => 'Join', 'cta_target' => '#contact', 'cover_photo_id' => null],
        ]);

        $contact = SiteSection::create([
            'project_id' => $project->id,
            'section_key' => 'contact',
            'title' => 'Contact',
            'is_visible' => true,
            'sort_order' => 2,
            'content' => ['heading' => 'Contact', 'phone' => '9812345678', 'email' => '', 'address' => '', 'city' => 'Mumbai', 'hours' => ''],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'badge' => 'Gym',
                        'headline' => 'Metro Gym Call 999-000-0000 or email fake@evil.com',
                        'subheadline' => 'Strength club since 1998 with 12 seats.',
                        'cta_text' => 'Join',
                        'cta_target' => '#contact',
                        'cover_photo_id' => null,
                    ])]]],
                ]],
            ], 200),
        ]);

        $this->post(route('projects.sections.regenerate', [$project, $hero]), [
            'instruction' => 'add phone 999-000-0000',
        ])->assertRedirect(route('projects.editor', $project));

        $heroHeadline = $hero->fresh()->content['headline'];
        $this->assertStringNotContainsString('999-000-0000', $heroHeadline);
        $this->assertStringNotContainsString('fake@evil.com', $heroHeadline);
        $this->assertStringContainsString('since 1998', $hero->fresh()->content['subheadline']);
        $this->assertStringContainsString('12 seats', $hero->fresh()->content['subheadline']);

        // Manual edit of headline containing unverified phone is refused
        $this->from(route('projects.editor', $project))
            ->put(route('projects.sections.update', [$project, $hero]), [
                'title' => 'Hero',
                'is_visible' => '1',
                'headline' => 'Metro Gym Call 999-000-0000',
                'subheadline' => 'Strength club',
                'cta_text' => 'Join',
            ])
            ->assertSessionHasErrors('headline');
        $this->assertStringNotContainsString('999-000-0000', $hero->fresh()->content['headline']);

        // Manual edit of contact writes back into verified_facts with source "user"
        $this->put(route('projects.sections.update', [$project, $contact]), [
            'title' => 'Contact',
            'is_visible' => '1',
            'heading' => 'Visit Us',
            'phone' => '9899999999',
            'email' => 'hello@metrogym.in',
            'city' => 'Mumbai',
        ])->assertRedirect(route('projects.editor', $project));

        $project->refresh();
        $this->assertEquals('9899999999', $project->verified_facts['phone']);
        $this->assertEquals('hello@metrogym.in', $project->verified_facts['email']);
        $this->assertEquals('user', $project->extracted_analysis['facts']['phone']['source']);
    }

    public function test_public_html_has_wordmark_with_business_name_omits_unverified_phone_and_forbids_external_stock_urls(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $verifiedFacts = [
            'business_name' => 'Aurelia Jewels',
            'city' => 'Jaipur',
            'tagline' => 'Fine Goldsmiths',
            'description' => null,
            'phone' => '+91 98290 12345',
            'email' => null,
            'address' => 'Johari Bazar',
            'hours' => null,
            'website' => null,
            'google_business_url' => null,
            'social_links' => [],
            'services' => [
                ['name' => 'Custom Bridal Ring', 'description' => 'Hallucinated description should not print', 'price' => 'INR 45,000'],
            ],
            'highlights' => [],
        ];

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'theme' => ['preset' => 'classic', 'primary_color' => '#1a1917', 'accent_color' => '#7c2d12'],
                        'sections' => [
                            'hero' => [
                                'title' => 'Hero',
                                'is_visible' => true,
                                'content' => [
                                    'badge' => 'Award-winning',
                                    'headline' => 'Aurelia Jewels — Trusted by thousands Call +91 99999 00000 https://images.unsplash.com/photo-fake',
                                    'subheadline' => 'https://images.pexels.com/photos/fake.jpg Call 9998887777',
                                    'cta_text' => 'Call +91 98290 12345',
                                    'cta_target' => '#contact',
                                    'cover_photo_id' => 99999,
                                ],
                            ],
                            'about' => [
                                'title' => 'About',
                                'is_visible' => true,
                                'content' => [
                                    'heading' => 'Story',
                                    'story' => 'Family-owned since 1920 and award-winning.',
                                    'highlights' => [],
                                ],
                            ],
                            'services' => [
                                'title' => 'Services',
                                'is_visible' => true,
                                'content' => ['heading' => 'Catalogue', 'subtitle' => '', 'items' => []],
                            ],
                            'gallery' => [
                                'title' => 'Gallery',
                                'is_visible' => false,
                                'content' => ['heading' => 'Gallery', 'subtitle' => '', 'photo_ids' => []],
                            ],
                            'contact' => [
                                'title' => 'Contact',
                                'is_visible' => true,
                                'content' => ['heading' => 'Visit', 'phone' => '+91 99999 00000'],
                            ],
                        ],
                    ])]]],
                ]],
            ], 200),
        ]);

        $project = Project::create([
            'business_name' => 'Aurelia Jewels',
            'city' => 'Jaipur',
            'slug' => 'aurelia-jewels-jaipur',
            'status' => 'needs_clarification',
        ]);

        app(WebsiteBuilderService::class)->generateAndPersistSite($project, $verifiedFacts);
        $project->update(['status' => 'published', 'published_at' => now()]);

        $res = $this->get(route('sites.show', $project->slug));
        $res->assertOk();

        $html = $res->getContent();
        $this->assertMatchesRegularExpression('/class="wordmark[^"]*".*?<svg.*?Aurelia Jewels/s', $html);
        $this->assertStringContainsString('+91 98290 12345', $html);
        $this->assertStringContainsString('Aurelia Jewels, Jaipur', $html);
        $this->assertStringContainsString('Custom Bridal Ring', $html);
        $this->assertStringContainsString('INR 45,000', $html);
        $this->assertStringNotContainsString('Hallucinated description should not print', $html);
        $this->assertStringNotContainsString('99999 00000', $html);
        $this->assertStringNotContainsString('9998887777', $html);
        $this->assertStringNotContainsString('images.unsplash.com', $html);
        $this->assertStringNotContainsString('images.pexels.com', $html);
        $this->assertStringNotContainsString('aggregateRating', $html);
        $this->assertStringNotContainsString('Award-winning', $html);
        $this->assertStringNotContainsString('Trusted by thousands', $html);
        $this->assertStringNotContainsString('since 1920', $html);
    }
}
