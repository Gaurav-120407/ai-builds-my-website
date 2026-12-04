<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectSource;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SourceIngestionService
{
    private const MAX_REDIRECT_HOPS = 3;
    private const MAX_BODY_BYTES = 2097152; // 2 MB

    private const BLOCKED_SOCIAL_HOSTS = [
        'instagram.com',
        'www.instagram.com',
        'facebook.com',
        'www.facebook.com',
        'm.facebook.com',
        'fb.com',
        'linkedin.com',
        'www.linkedin.com',
        'x.com',
        'twitter.com',
        'www.twitter.com',
    ];

    /** @var ?\Closure(string): array<int, string> */
    private ?\Closure $dnsResolver;

    /**
     * @param  ?\Closure(string): array<int, string>  $dnsResolver
     */
    public function __construct(?\Closure $dnsResolver = null)
    {
        $this->dnsResolver = $dnsResolver;
    }

    public function ingestUrl(ProjectSource $source): void
    {
        $url = trim((string) $source->url);
        if ($url === '') {
            $source->update(['status' => 'failed', 'error_message' => 'Empty URL provided.']);
            return;
        }

        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9+\-.]*:/', $url)) {
            $url = 'https://' . $url;
            $source->url = $url;
        }

        try {
            $parsed = $this->validateInitialOrRedirectUrl($url);
            $host = strtolower(trim((string) $parsed['host'], '[]'));

            if ($this->isGoogleMapsUrl($host, $parsed['path'] ?? '')) {
                $this->ingestGoogleMapsUrl($source, $url);
                return;
            }

            ['response' => $response, 'body' => $body, 'final_url' => $finalUrl] = $this->fetchSafelyWithRedirectGuard($url);
            $finalHost = strtolower(trim((string) (parse_url($finalUrl, PHP_URL_HOST) ?? $host), '[]'));

            $status = $response->status();

            if (in_array($status, [401, 403, 429, 503], true)) {
                $source->update([
                    'status' => 'blocked',
                    'error_message' => "Access blocked by {$finalHost} (HTTP {$status}). Please paste your bio/details below or upload a screenshot.",
                ]);
                return;
            }

            if ($status >= 400) {
                $source->update([
                    'status' => 'failed',
                    'error_message' => "Could not fetch URL (HTTP {$status}).",
                ]);
                return;
            }

            $extracted = $this->extractHtmlContent($body);
            $isSocial = $this->isSocialHost($finalHost);
            $looksLikeLoginWall = $this->looksLikeLoginOrBotWall($body, $extracted['text'], $finalHost);

            if ($looksLikeLoginWall || ($isSocial && mb_strlen($extracted['text']) < 120)) {
                $partialNote = $extracted['meta_summary'] !== ''
                    ? "Partial preview found:\n" . $extracted['meta_summary']
                    : null;

                $source->update([
                    'status' => 'blocked',
                    'extracted_text' => $partialNote,
                    'error_message' => "{$finalHost} restricted automated scraping (login wall or dynamic shell). Please paste your profile bio/services or upload a screenshot.",
                    'metadata' => ['http_status' => $status, 'host' => $finalHost],
                ]);
                return;
            }

            $combined = trim($extracted['meta_summary'] . "\n\n" . $extracted['json_ld'] . "\n\n" . $extracted['text']);

            $source->update([
                'status' => 'fetched',
                'extracted_text' => Str::limit($combined, 14000, "\n...[truncated]"),
                'error_message' => null,
                'metadata' => ['http_status' => $status, 'host' => $finalHost],
            ]);
        } catch (\Throwable $e) {
            $host = strtolower(trim((string) (parse_url($url, PHP_URL_HOST) ?? ''), '[]'));
            if ($e instanceof \InvalidArgumentException || str_contains($e->getMessage(), 'Private or local') || str_contains($e->getMessage(), 'DNS') || str_contains($e->getMessage(), 'credentials') || str_contains($e->getMessage(), 'scheme') || str_contains($e->getMessage(), 'redirect')) {
                $source->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
                return;
            }

            $isSocial = $host !== '' && $this->isSocialHost($host);
            $source->update([
                'status' => $isSocial ? 'blocked' : 'failed',
                'error_message' => $isSocial
                    ? "{$host} blocked or timed out during fetch. Please paste your bio/details or upload a screenshot."
                    : 'Fetch error: ' . Str::limit($e->getMessage(), 180),
            ]);
        }
    }

    private const ALLOWED_UPLOAD_MIMES = [
        'jpg' => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'gif' => ['image/gif'],
        'pdf' => ['application/pdf', 'application/x-pdf'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-comma-separated-values'],
        'tsv' => ['text/tab-separated-values', 'text/plain'],
        'md' => ['text/markdown', 'text/plain'],
        'json' => ['application/json', 'text/plain'],
        'xml' => ['application/xml', 'text/xml', 'text/plain'],
        'rtf' => ['application/rtf', 'text/rtf', 'text/plain'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
    ];

    private const RASTER_EXTENSIONS = [
        'jpg' => IMAGETYPE_JPEG,
        'jpeg' => IMAGETYPE_JPEG,
        'png' => IMAGETYPE_PNG,
        'webp' => IMAGETYPE_WEBP,
        'gif' => IMAGETYPE_GIF,
    ];

    public static function classifyUploadedKind(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if (isset(self::RASTER_EXTENSIONS[$ext])) {
            return 'photo';
        }

        return $ext === 'pdf' ? 'pdf' : 'price_list';
    }

    public function ingestUploadedFile(Project $project, UploadedFile $file, string $kind): ProjectSource
    {
        $mime = strtolower((string) ($file->getMimeType() ?: 'application/octet-stream'));
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());

        if (! array_key_exists($ext, self::ALLOWED_UPLOAD_MIMES)) {
            throw new \InvalidArgumentException("Unsupported file extension '.{$ext}'.");
        }

        if (! in_array($mime, self::ALLOWED_UPLOAD_MIMES[$ext], true)) {
            throw new \InvalidArgumentException("File extension '.{$ext}' does not match detected content type '{$mime}'.");
        }

        if (isset(self::RASTER_EXTENSIONS[$ext])) {
            $realPath = $file->getRealPath();
            $imageInfo = $realPath ? @getimagesize($realPath) : false;
            if (! is_array($imageInfo) || ($imageInfo[2] ?? null) !== self::RASTER_EXTENSIONS[$ext]) {
                throw new \InvalidArgumentException("Uploaded image '{$originalName}' does not contain valid {$ext} image data.");
            }
        }

        $assetDisk = (string) config('filesystems.asset_disk', 'local');
        $rawBytes = @file_get_contents((string) $file->getRealPath());
        if ($rawBytes === false) {
            throw new \RuntimeException("Unable to read uploaded file '{$originalName}'.");
        }

        // Extract text (and structurally validate docx/xlsx archives) before persisting
        $extractedText = $this->extractReadableText($ext, $rawBytes, $originalName);

        if ($assetDisk === 'database') {
            $storedPath = "projects/{$project->id}/{$kind}/" . Str::random(40) . ($ext !== '' ? ".{$ext}" : '');
        } else {
            $storedPath = $file->store("projects/{$project->id}/{$kind}", 'local');
            $rawBytes = null;
        }

        $assetKind = match (true) {
            $kind === 'photo' && isset(self::RASTER_EXTENSIONS[$ext]) => 'photo',
            $kind === 'screenshot' => 'screenshot',
            default => 'document',
        };

        ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => $originalName,
            'file_path' => $storedPath,
            'file_data' => $rawBytes,
            'mime_type' => $mime,
            'kind' => $assetKind,
            'caption' => pathinfo($originalName, PATHINFO_FILENAME),
            'sort_order' => $project->assets()->count() + 1,
        ]);

        $status = $extractedText !== null ? 'fetched' : 'ready_for_ai';

        return ProjectSource::create([
            'project_id' => $project->id,
            'type' => $kind,
            'label' => $originalName,
            'file_path' => $storedPath,
            'mime_type' => $mime,
            'status' => $status,
            'extracted_text' => $extractedText,
            'metadata' => ['size' => $file->getSize()],
        ]);
    }

    private function extractReadableText(string $ext, string $rawBytes, string $originalName): ?string
    {
        if (in_array($ext, ['txt', 'csv', 'tsv', 'md', 'json'], true)) {
            return Str::limit(trim($rawBytes), 15000, "\n...[truncated]");
        }

        if ($ext === 'xml') {
            $text = html_entity_decode(strip_tags(str_replace('>', '> ', $rawBytes)), ENT_QUOTES | ENT_XML1, 'UTF-8');
            $normalized = preg_replace('/\s+/', ' ', trim($text)) ?? '';

            return $normalized !== '' ? Str::limit($normalized, 15000, "\n...[truncated]") : null;
        }

        if ($ext === 'rtf') {
            $text = preg_replace('/\{\\\\[^{}]+?\}/', ' ', $rawBytes) ?? $rawBytes;
            $text = preg_replace('/\\\\[a-z]+\-?\d*\s?/i', ' ', $text) ?? $text;
            $text = str_replace(['{', '}'], ' ', $text);
            $normalized = preg_replace('/\s+/', ' ', trim($text)) ?? '';

            return $normalized !== '' ? Str::limit($normalized, 15000, "\n...[truncated]") : null;
        }

        if (in_array($ext, ['docx', 'xlsx'], true)) {
            return $this->extractOfficeOpenXmlText($ext, $rawBytes, $originalName);
        }

        return null;
    }

    private function extractOfficeOpenXmlText(string $ext, string $rawBytes, string $originalName): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \InvalidArgumentException("Archive extension unavailable to read '{$originalName}'.");
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'upload_ooxml_');
        if ($tmpPath === false) {
            return null;
        }

        try {
            file_put_contents($tmpPath, $rawBytes);
            $zip = new \ZipArchive();
            if ($zip->open($tmpPath) !== true) {
                throw new \InvalidArgumentException("Uploaded file '{$originalName}' is not a valid {$ext} document.");
            }

            $chunks = [];
            if ($ext === 'docx') {
                $xml = $zip->getFromName('word/document.xml');
                if ($xml === false) {
                    $zip->close();
                    throw new \InvalidArgumentException("Uploaded file '{$originalName}' is not a valid DOCX document.");
                }
                $xml = str_replace(['</w:p>', '</w:tr>', '</w:tc>'], ["\n", "\n", ' | '], $xml);
                $chunks[] = trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            } else {
                $workbook = $zip->getFromName('xl/workbook.xml');
                if ($workbook === false) {
                    $zip->close();
                    throw new \InvalidArgumentException("Uploaded file '{$originalName}' is not a valid XLSX spreadsheet.");
                }
                $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
                if (is_string($sharedXml)) {
                    $sharedXml = str_replace('</si>', "\n", $sharedXml);
                    $chunks[] = trim(html_entity_decode(strip_tags($sharedXml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
                }
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if (preg_match('/^xl\/worksheets\/sheet\d+\.xml$/i', $name)) {
                        $sheetXml = (string) $zip->getFromIndex($i);
                        $sheetXml = str_replace(['</row>', '</c>'], ["\n", ' | '], $sheetXml);
                        $chunks[] = trim(html_entity_decode(strip_tags($sheetXml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
                    }
                }
            }
            $zip->close();

            $combined = preg_replace('/[ \t]+/', ' ', trim(implode("\n", array_filter($chunks)))) ?? '';

            return $combined !== '' ? Str::limit($combined, 15000, "\n...[truncated]") : '';
        } finally {
            @unlink($tmpPath);
        }
    }

    /**
     * Follow HTTP redirects manually (up to 3 hops), validating URL scheme, credentials, DNS, and pinning the approved IP.
     *
     * @return array{response: Response, body: string, final_url: string}
     */
    private function fetchSafelyWithRedirectGuard(string $url, int $maxHops = self::MAX_REDIRECT_HOPS): array
    {
        $currentUrl = $url;

        for ($hop = 0; $hop <= $maxHops; $hop++) {
            $parsed = $this->validateInitialOrRedirectUrl($currentUrl);
            $scheme = strtolower((string) $parsed['scheme']);
            $host = strtolower(trim((string) $parsed['host'], '[]'));
            $port = (int) ($parsed['port'] ?? ($scheme === 'https' ? 443 : 80));

            $approvedIp = $this->resolveAndValidateHost($host);
            $pinAddress = str_contains($approvedIp, ':') ? "[{$approvedIp}]" : $approvedIp;

            $options = [
                'allow_redirects' => false,
            ];
            if (defined('CURLOPT_RESOLVE')) {
                $options['curl'] = [
                    CURLOPT_RESOLVE => ["{$host}:{$port}:{$pinAddress}"],
                ];
            }

            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9',
            ])
                ->withOptions($options)
                ->timeout(8)
                ->connectTimeout(5)
                ->get($currentUrl);

            $status = $response->status();
            if ($status >= 300 && $status < 400 && $response->header('Location')) {
                $response->toPsrResponse()->getBody()->close();
                if ($hop === $maxHops) {
                    throw new \RuntimeException('Too many redirects.');
                }
                $nextUrl = $this->resolveRedirectUrl($currentUrl, (string) $response->header('Location'));
                if ($nextUrl === null) {
                    throw new \RuntimeException('Invalid redirect target.');
                }
                $currentUrl = $nextUrl;
                continue;
            }

            $body = $this->readBodyUpToLimit($response);

            return ['response' => $response, 'body' => $body, 'final_url' => $currentUrl];
        }

        throw new \RuntimeException('Too many redirects.');
    }

    private function validateInitialOrRedirectUrl(string $url): array
    {
        $parsed = parse_url($url);
        if (! is_array($parsed) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Invalid URL format.');
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Unsupported URL scheme. Only http and https are allowed.');
        }

        if (isset($parsed['user']) || isset($parsed['pass'])) {
            throw new \InvalidArgumentException('URLs containing username or password credentials are not permitted.');
        }

        $host = strtolower(trim((string) ($parsed['host'] ?? ''), '[]'));
        if ($host === '') {
            throw new \InvalidArgumentException('URL is missing a valid host.');
        }

        return $parsed;
    }

    private function readBodyUpToLimit(Response $response): string
    {
        $stream = $response->toPsrResponse()->getBody();
        $buffer = '';

        while (! $stream->eof() && strlen($buffer) < self::MAX_BODY_BYTES) {
            $remaining = self::MAX_BODY_BYTES - strlen($buffer);
            $chunk = $stream->read(min(65536, $remaining));
            if ($chunk === '') {
                break;
            }
            $buffer .= $chunk;
        }

        $stream->close();

        return $buffer;
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+\-.]*:/', $location)) {
            return filter_var($location, FILTER_VALIDATE_URL) ? $location : null;
        }
        $base = parse_url($baseUrl);
        if (! isset($base['scheme'], $base['host'])) {
            return null;
        }
        $port = isset($base['port']) ? ':' . $base['port'] : '';
        if (str_starts_with($location, '//')) {
            $resolved = "{$base['scheme']}:{$location}";
            return filter_var($resolved, FILTER_VALIDATE_URL) ? $resolved : null;
        }
        if (str_starts_with($location, '/')) {
            $path = $location;
        } else {
            $baseDir = rtrim(dirname((string) ($base['path'] ?? '/')), '/');
            $path = ($baseDir === '' ? '' : $baseDir) . '/' . $location;
        }
        $resolved = "{$base['scheme']}://{$base['host']}{$port}{$path}";

        return filter_var($resolved, FILTER_VALIDATE_URL) ? $resolved : null;
    }

    private function ingestGoogleMapsUrl(ProjectSource $source, string $url): void
    {
        $finalUrl = $url;
        $metaSummary = '';

        try {
            ['body' => $body, 'final_url' => $resolvedUrl] = $this->fetchSafelyWithRedirectGuard($url);
            $finalUrl = $resolvedUrl;
            $extracted = $this->extractHtmlContent($body);
            $metaSummary = $extracted['meta_summary'];
        } catch (\Throwable $e) {
            $source->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
            return;
        }

        $placeHint = '';
        if (preg_match('#/maps/place/([^/]+)#', $finalUrl, $m)) {
            $placeHint = urldecode(str_replace('+', ' ', $m[1]));
        }

        $lines = array_filter([
            "Google Business / Maps URL: {$finalUrl}",
            $placeHint !== '' ? "Place name hint from Maps URL: {$placeHint}" : null,
            $metaSummary !== '' ? $metaSummary : null,
        ]);

        $source->update([
            'url' => $finalUrl,
            'status' => 'fetched',
            'extracted_text' => implode("\n", $lines),
            'error_message' => null,
            'metadata' => ['place_hint' => $placeHint],
        ]);
    }

    private function isGoogleMapsUrl(string $host, string $path): bool
    {
        return $host === 'maps.app.goo.gl'
            || $host === 'g.co'
            || (str_contains($host, 'google.') && str_starts_with($path, '/maps'));
    }

    private function extractHtmlContent(string $html): array
    {
        if (trim($html) === '') {
            return ['meta_summary' => '', 'json_ld' => '', 'text' => ''];
        }

        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);

        $title = trim((string) ($xpath->query('//title')->item(0)?->textContent ?? ''));
        $metaLines = [];
        if ($title !== '') {
            $metaLines[] = "Page Title: {$title}";
        }

        foreach ($xpath->query('//meta[@name or @property]') as $meta) {
            /** @var \DOMElement $meta */
            $key = strtolower($meta->getAttribute('name') ?: $meta->getAttribute('property'));
            $content = trim($meta->getAttribute('content'));
            if ($content !== '' && in_array($key, ['description', 'og:title', 'og:description', 'og:site_name', 'twitter:title', 'twitter:description'], true)) {
                $metaLines[] = "{$key}: {$content}";
            }
        }

        $jsonLdParts = [];
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            $json = trim($script->textContent);
            if ($json !== '') {
                $jsonLdParts[] = Str::limit($json, 3000);
            }
        }

        foreach ($xpath->query('//script|//style|//noscript|//svg') as $node) {
            $node->parentNode?->removeChild($node);
        }

        $rawText = $dom->textContent ?? '';
        $cleanText = preg_replace('/\s+/u', ' ', trim($rawText)) ?? '';

        return [
            'meta_summary' => implode("\n", array_unique($metaLines)),
            'json_ld' => $jsonLdParts ? "Structured Schema Data:\n" . implode("\n", $jsonLdParts) : '',
            'text' => $cleanText,
        ];
    }

    private function isSocialHost(string $host): bool
    {
        foreach (self::BLOCKED_SOCIAL_HOSTS as $social) {
            if ($host === $social || Str::endsWith($host, '.' . $social)) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeLoginOrBotWall(string $rawHtml, string $cleanText, string $host): bool
    {
        $haystack = strtolower($rawHtml . ' ' . $cleanText);
        $markers = [
            'accounts/login',
            'log in to instagram',
            'log into facebook',
            'you must log in to continue',
            'authwall',
            'join linkedin',
            'cf-browser-verification',
            'enable javascript to run this app',
            'just a moment...',
            'verify you are human',
        ];

        foreach ($markers as $marker) {
            if (str_contains($haystack, $marker) && mb_strlen($cleanText) < 400) {
                return true;
            }
        }

        if ($this->isSocialHost($host) && mb_strlen($cleanText) < 80) {
            return true;
        }

        return false;
    }

    public function isPrivateOrLocalHost(string $host): bool
    {
        try {
            $this->resolveAndValidateHost($host);
            return false;
        } catch (\Throwable) {
            return true;
        }
    }

    private function resolveAndValidateHost(string $host): string
    {
        $clean = strtolower(trim($host, "[] \t\n\r\0\x0B"));
        if ($clean === '' || $clean === 'localhost' || Str::endsWith($clean, ['.localhost', '.local', '.internal'])) {
            throw new \RuntimeException('Private or local network URLs are not permitted.');
        }

        $ips = filter_var($clean, FILTER_VALIDATE_IP)
            ? [$clean]
            : $this->resolveHostIps($clean);

        if ($ips === []) {
            throw new \RuntimeException("DNS resolution failed for {$clean}.");
        }

        foreach ($ips as $ip) {
            if ($this->isForbiddenIp($ip)) {
                throw new \RuntimeException('Private or local network URLs are not permitted.');
            }
        }

        return $ips[0];
    }

    /**
     * @return array<int, string>
     */
    private function resolveHostIps(string $host): array
    {
        if ($this->dnsResolver !== null) {
            return array_values(array_filter(array_map('strval', ($this->dnsResolver)($host))));
        }

        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = (string) $record['ip'];
                }
                if (! empty($record['ipv6'])) {
                    $ips[] = (string) $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = array_merge($ips, $v4);
            }
        }

        return array_values(array_unique($ips));
    }

    public function isForbiddenIp(string $ip): bool
    {
        $clean = trim($ip, "[] \t\n\r\0\x0B");
        $packed = @inet_pton($clean);
        if ($packed === false) {
            return true;
        }

        if (strlen($packed) === 16) {
            $v4MappedPrefix = str_repeat("\x00", 10) . "\xff\xff";
            if (substr($packed, 0, 12) === $v4MappedPrefix) {
                $ipv4 = inet_ntop(substr($packed, 12, 4));
                return $ipv4 === false || $this->isForbiddenIpv4($ipv4);
            }

            $v4CompatPrefix = str_repeat("\x00", 12);
            if (substr($packed, 0, 12) === $v4CompatPrefix) {
                $tail = substr($packed, 12, 4);
                if ($tail === "\x00\x00\x00\x00" || $tail === "\x00\x00\x00\x01") {
                    return true; // :: and ::1
                }
                $ipv4 = inet_ntop($tail);
                return $ipv4 === false || $this->isForbiddenIpv4($ipv4);
            }

            $b0 = ord($packed[0]);
            $b1 = ord($packed[1]);

            if ($b0 === 0xfe && ($b1 & 0xc0) === 0x80) {
                return true; // fe80::/10 link-local
            }
            if (($b0 & 0xfe) === 0xfc) {
                return true; // fc00::/7 unique local (private)
            }
            if ($b0 === 0xff) {
                return true; // ff00::/8 multicast
            }

            return ! filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return $this->isForbiddenIpv4($clean);
    }

    private function isForbiddenIpv4(string $ipv4): bool
    {
        if (! filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return true;
        }

        $parts = array_map('intval', explode('.', $ipv4));
        [$o0, $o1] = [$parts[0], $parts[1]];

        if ($o0 === 0 || $o0 === 10 || $o0 === 127) {
            return true; // 0.0.0.0/8, 10.0.0.0/8, 127.0.0.0/8
        }
        if ($o0 === 100 && $o1 >= 64 && $o1 <= 127) {
            return true; // 100.64.0.0/10 CGNAT
        }
        if ($o0 === 169 && $o1 === 254) {
            return true; // 169.254.0.0/16 link-local & cloud metadata 169.254.169.254
        }
        if ($o0 === 172 && $o1 >= 16 && $o1 <= 31) {
            return true; // 172.16.0.0/12
        }
        if ($o0 === 192 && $o1 === 168) {
            return true; // 192.168.0.0/16
        }
        if ($o0 >= 224) {
            return true; // 224.0.0.0/4 multicast & 240.0.0.0/4 reserved + 255.255.255.255 broadcast
        }

        return ! filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
}
