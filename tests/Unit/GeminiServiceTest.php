<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Models\ProjectSource;
use App\Services\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GeminiServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_strips_thought_parts_and_retries_rate_limit_and_flags_oversized_files(): void
    {
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-missing-model']);
        Storage::fake('local');

        $bigPath = 'projects/1/pdf/huge.pdf';
        Storage::disk('local')->put($bigPath, str_repeat('A', (8 * 1024 * 1024) + 10));

        $project = Project::create([
            'business_name' => 'Test Studio',
            'slug' => 'test-studio',
            'status' => 'draft',
        ]);

        $bigSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'pdf',
            'label' => 'huge.pdf',
            'file_path' => $bigPath,
            'mime_type' => 'application/pdf',
            'status' => 'ready_for_ai',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Model not found']], 404)
                ->push(['error' => ['message' => 'Rate limited']], 429)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [
                                ['thought' => true, 'text' => '{"facts":{"business_name":{"value":"WRONG_THOUGHT"}}}'],
                                ['text' => "```json\n" . json_encode([
                                    'candidate_businesses' => [],
                                    'facts' => ['business_name' => ['value' => 'Test Studio', 'source' => 'User Input']],
                                    'conflicts' => [],
                                    'missing_fields' => [],
                                ]) . "\n```"],
                            ],
                        ],
                    ]],
                ], 200),
        ]);

        $result = app(GeminiService::class)->analyzeAndExtractFacts($project);

        $this->assertEquals('Test Studio', $result['facts']['business_name']['value']);
        $this->assertEquals('failed', $bigSource->fresh()->status);
        $this->assertStringContainsString('8MB', (string) $bigSource->fresh()->error_message);
    }
}
