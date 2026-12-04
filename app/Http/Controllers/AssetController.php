<?php

namespace App\Http\Controllers;

use App\Models\ProjectAsset;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AssetController extends Controller
{
    private const ALLOWED_IMAGE_TYPES = [
        IMAGETYPE_JPEG,
        IMAGETYPE_PNG,
        IMAGETYPE_WEBP,
        IMAGETYPE_GIF,
    ];

    public function show(ProjectAsset $asset): Response
    {
        abort_unless($asset->kind === 'photo', 404);
        abort_unless($asset->project()->exists(), 404);

        if (config('filesystems.asset_disk', 'local') === 'database' || $asset->file_data !== null) {
            $bytes = $asset->file_data;
            abort_unless(is_string($bytes) && $bytes !== '', 404);

            $imageInfo = @getimagesizefromstring($bytes);
            $imageType = $imageInfo[2] ?? null;

            abort_unless(in_array($imageType, self::ALLOWED_IMAGE_TYPES, true), 404);

            return response($bytes, 200, [
                'Content-Type' => image_type_to_mime_type($imageType),
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=3600',
            ]);
        }

        abort_unless(Storage::disk('local')->exists($asset->file_path), 404);

        $fullPath = Storage::disk('local')->path($asset->file_path);
        $imageInfo = @getimagesize($fullPath);
        $imageType = $imageInfo[2] ?? null;

        abort_unless(in_array($imageType, self::ALLOWED_IMAGE_TYPES, true), 404);

        return response()->file($fullPath, [
            'Content-Type' => image_type_to_mime_type($imageType),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
