<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Models\ProjectSource;
use App\Services\SourceIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SourceIngestionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocks_loopback_private_metadata_cgnat_ipv6_schemes_credentials_and_redirect_ssrf(): void
    {
        Http::fake([
            'https://public-redirect.example/*' => Http::response('', 302, [
                'Location' => 'http://127.0.0.1/admin',
            ]),
            'https://rebind-host.example/*' => Http::response('ok', 200),
            '*' => Http::response('should never be reached', 200),
        ]);

        $project = Project::create([
            'business_name' => 'Test Biz',
            'slug' => 'test-biz',
            'status' => 'draft',
        ]);

        $service = new SourceIngestionService(function (string $host): array {
            return match ($host) {
                'public-redirect.example' => ['93.184.216.34'],
                'rebind-host.example' => ['93.184.216.34', '100.64.0.12'],
                default => ['93.184.216.34'],
            };
        });

        $blockedUrls = [
            'http://127.0.0.1:8080/secret',
            'http://localhost/admin',
            'http://169.254.169.254/latest/meta-data/',
            'http://[::1]/secret',
            'http://[::ffff:127.0.0.1]/secret',
            'http://[::ffff:169.254.169.254]/latest/meta-data/',
            'http://100.64.0.1/cgnat',
            'ftp://example.com/file.txt',
            'https://user:pass@public.example/page',
            'https://public-redirect.example/go',
            'https://rebind-host.example/mixed-dns',
        ];

        foreach ($blockedUrls as $url) {
            $source = ProjectSource::create([
                'project_id' => $project->id,
                'type' => 'website',
                'url' => $url,
                'status' => 'pending',
            ]);
            $service->ingestUrl($source);
            $this->assertEquals('failed', $source->fresh()->status, "Expected failed status for {$url}");
            $this->assertNotEmpty($source->fresh()->error_message);
        }

        Http::assertNotSent(function (HttpClientRequest $request) {
            $host = parse_url($request->url(), PHP_URL_HOST);
            return in_array($host, ['127.0.0.1', 'localhost', '169.254.169.254', '[::1]', '100.64.0.1', 'rebind-host.example'], true)
                || str_contains($request->url(), '::ffff:');
        });
    }

    public function test_pins_approved_ip_enforces_redirect_limit_and_caps_body_at_2mb(): void
    {
        $oversizedHtml = '<html><body><p>START_MARKER</p>' . str_repeat('X', 2200000) . '<p>TAIL_SHOULD_BE_DROPPED</p></body></html>';

        Http::fake([
            'https://pinned.example/*' => Http::response('<html><title>Pinned Site</title><body><p>Verified business info.</p></body></html>', 200),
            'https://big.example/*' => Http::response($oversizedHtml, 200),
            'https://hop1.example/*' => Http::response('', 302, ['Location' => 'https://hop2.example/']),
            'https://hop2.example/*' => Http::response('', 302, ['Location' => 'https://hop3.example/']),
            'https://hop3.example/*' => Http::response('', 302, ['Location' => 'https://hop4.example/']),
            'https://hop4.example/*' => Http::response('', 302, ['Location' => 'https://hop5.example/']),
        ]);

        $project = Project::create([
            'business_name' => 'Pinned Biz',
            'slug' => 'pinned-biz',
            'status' => 'draft',
        ]);

        $service = new SourceIngestionService(fn () => ['93.184.216.34']);

        $pinnedSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'website',
            'url' => 'https://pinned.example/about',
            'status' => 'pending',
        ]);
        $service->ingestUrl($pinnedSource);
        $this->assertEquals('fetched', $pinnedSource->fresh()->status);

        if (defined('CURLOPT_RESOLVE')) {
            Http::assertSent(function (HttpClientRequest $request) {
                if (! str_contains($request->url(), 'pinned.example')) {
                    return false;
                }
                return true;
            });
        }

        $bigSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'website',
            'url' => 'https://big.example/huge',
            'status' => 'pending',
        ]);
        $service->ingestUrl($bigSource);
        $this->assertEquals('fetched', $bigSource->fresh()->status);
        $this->assertStringContainsString('START_MARKER', (string) $bigSource->fresh()->extracted_text);
        $this->assertStringNotContainsString('TAIL_SHOULD_BE_DROPPED', (string) $bigSource->fresh()->extracted_text);

        $hopSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'website',
            'url' => 'https://hop1.example/start',
            'status' => 'pending',
        ]);
        $service->ingestUrl($hopSource);
        $this->assertEquals('failed', $hopSource->fresh()->status);
        $this->assertStringContainsString('Too many redirects', (string) $hopSource->fresh()->error_message);
    }

    public function test_detects_instagram_403_and_facebook_login_wall_and_parses_google_maps_short_links(): void
    {
        Http::fake([
            'https://instagram.com/*' => Http::response('<html><body>Forbidden</body></html>', 403),
            'https://www.facebook.com/*' => Http::response('<html><title>Facebook</title><body>Log into Facebook to continue</body></html>', 200),
            'https://maps.app.goo.gl/*' => Http::response('', 302, [
                'Location' => 'https://www.google.com/maps/place/Blue+Tokai+Coffee+Roasters/@19.06,72.83',
            ]),
            'https://www.google.com/maps/*' => Http::response('<html><title>Blue Tokai</title></html>', 200),
            'https://artisan.example/*' => Http::response(
                '<html><head><title>Artisan Bistro</title><meta name="description" content="Wood-fired kitchen in Mumbai"><script type="application/ld+json">{"@type":"Restaurant","telephone":"+91 98200 11223"}</script></head><body><script>var x=1;</script><p>Fresh sourdough and pasta.</p></body></html>',
                200
            ),
        ]);

        $project = Project::create([
            'business_name' => 'Artisan Bistro',
            'slug' => 'artisan-bistro',
            'status' => 'draft',
        ]);
        $service = new SourceIngestionService(fn () => ['93.184.216.34']);

        $igSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'social',
            'url' => 'https://instagram.com/artisanbistro',
            'status' => 'pending',
        ]);
        $service->ingestUrl($igSource);
        $this->assertEquals('blocked', $igSource->fresh()->status);
        $this->assertStringContainsString('paste your bio/details', strtolower((string) $igSource->fresh()->error_message));

        $fbSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'social',
            'url' => 'https://www.facebook.com/artisanbistro',
            'status' => 'pending',
        ]);
        $service->ingestUrl($fbSource);
        $this->assertEquals('blocked', $fbSource->fresh()->status);

        $mapsSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'google_business',
            'url' => 'https://maps.app.goo.gl/abc123',
            'status' => 'pending',
        ]);
        $service->ingestUrl($mapsSource);
        $this->assertEquals('fetched', $mapsSource->fresh()->status);
        $this->assertStringContainsString('Blue Tokai Coffee Roasters', (string) $mapsSource->fresh()->extracted_text);

        $webSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'website',
            'url' => 'https://artisan.example/menu',
            'status' => 'pending',
        ]);
        $service->ingestUrl($webSource);
        $this->assertEquals('fetched', $webSource->fresh()->status);
        $this->assertStringContainsString('Wood-fired kitchen in Mumbai', (string) $webSource->fresh()->extracted_text);
        $this->assertStringContainsString('+91 98200 11223', (string) $webSource->fresh()->extracted_text);
        $mapsBlockedSource = ProjectSource::create([
            'project_id' => $project->id,
            'type' => 'google_business',
            'url' => 'https://maps.app.goo.gl/evil',
            'status' => 'pending',
        ]);
        Http::fake([
            'https://maps.app.goo.gl/evil' => Http::response('', 302, [
                'Location' => 'http://127.0.0.1/internal-maps',
            ]),
        ]);
        $service->ingestUrl($mapsBlockedSource);
        $this->assertEquals('failed', $mapsBlockedSource->fresh()->status);

        $this->assertTrue($service->isForbiddenIp('0.0.0.0'));
        $this->assertTrue($service->isForbiddenIp('10.0.0.1'));
        $this->assertTrue($service->isForbiddenIp('172.16.0.1'));
        $this->assertTrue($service->isForbiddenIp('192.168.1.1'));
        $this->assertTrue($service->isForbiddenIp('100.64.0.1'));
        $this->assertTrue($service->isForbiddenIp('169.254.169.254'));
        $this->assertTrue($service->isForbiddenIp('224.0.0.1'));
        $this->assertTrue($service->isForbiddenIp('255.255.255.255'));
        $this->assertTrue($service->isForbiddenIp('::'));
        $this->assertTrue($service->isForbiddenIp('::1'));
        $this->assertTrue($service->isForbiddenIp('fe80::1'));
        $this->assertTrue($service->isForbiddenIp('fc00::1'));
        $this->assertTrue($service->isForbiddenIp('ff02::1'));
        $this->assertTrue($service->isForbiddenIp('::ffff:127.0.0.1'));
        $this->assertTrue($service->isForbiddenIp('::ffff:169.254.169.254'));
        $this->assertFalse($service->isForbiddenIp('93.184.216.34'));
        $this->assertFalse($service->isForbiddenIp('2606:2800:220:1:248:1893:25c8:1946'));
    }
}
