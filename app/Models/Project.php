<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Project extends Model
{
    public const RESERVED_SLUGS = ['site', 'projects', 'assets', 'up', 'storage'];

    public const MAX_SLUG_LENGTH = 80;

    /**
     * @var array<int, list<string>>
     */
    protected static array $pendingAssetDeletions = [];

    protected $fillable = [
        'business_name',
        'city',
        'slug',
        'status',
        'google_business_url',
        'social_links',
        'notes',
        'raw_research',
        'extracted_analysis',
        'verified_facts',
        'theme_config',
        'published_at',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Project $project): void {
            static::$pendingAssetDeletions[$project->id] = $project->assets()
                ->pluck('file_path')
                ->filter()
                ->values()
                ->all();
        });

        static::deleted(function (Project $project): void {
            $paths = static::$pendingAssetDeletions[$project->id] ?? [];
            unset(static::$pendingAssetDeletions[$project->id]);

            foreach ($paths as $path) {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
            }

            Storage::disk('local')->deleteDirectory("projects/{$project->id}");
        });
    }

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'extracted_analysis' => 'array',
            'verified_facts' => 'array',
            'theme_config' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function sources(): HasMany
    {
        return $this->hasMany(ProjectSource::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(ProjectAsset::class)->orderBy('sort_order')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProjectAsset::class)
            ->where('kind', 'photo')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(SiteSection::class)->orderBy('sort_order')->orderBy('id');
    }

    public static function generateUniqueSlug(
        string $businessName,
        ?string $city = null,
        ?int $ignoreId = null,
        array $excludeSlugs = []
    ): string {
        $base = Str::slug(trim($businessName . ($city ? ' ' . $city : '')));
        $base = trim(substr($base, 0, self::MAX_SLUG_LENGTH), '-');
        if ($base === '') {
            $base = 'site-' . Str::lower(Str::random(6));
        }

        $counter = 1;
        while (true) {
            if ($counter === 1) {
                $slug = $base;
            } else {
                $suffix = '-' . $counter;
                $prefixMax = max(1, self::MAX_SLUG_LENGTH - strlen($suffix));
                $prefix = trim(substr($base, 0, $prefixMax), '-');
                $slug = ($prefix !== '' ? $prefix : 'site') . $suffix;
            }

            $isReserved = in_array($slug, self::RESERVED_SLUGS, true);
            $isExcluded = in_array($slug, $excludeSlugs, true);
            $existsInDb = ! $isReserved && ! $isExcluded && static::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if (! $isReserved && ! $isExcluded && ! $existsInDb) {
                return $slug;
            }

            $counter++;
        }
    }

    /**
     * Create a project and retry slug generation if a unique-index collision happens concurrently.
     */
    public static function createWithUniqueSlug(array $attributes, string $businessName, ?string $city = null): self
    {
        $excludeSlugs = [];

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $slug = static::generateUniqueSlug($businessName, $city, null, $excludeSlugs);
            if ($attempt >= 3) {
                $suffix = '-' . Str::lower(Str::random(4));
                $slug = trim(substr($slug, 0, self::MAX_SLUG_LENGTH - strlen($suffix)), '-') . $suffix;
            }

            try {
                return static::create(array_merge($attributes, ['slug' => $slug]));
            } catch (UniqueConstraintViolationException|QueryException $e) {
                if (! static::isSlugUniqueCollision($e) || $attempt === 7) {
                    throw $e;
                }
                $excludeSlugs[] = $slug;
            }
        }

        return static::create(array_merge($attributes, [
            'slug' => static::generateUniqueSlug($businessName, $city, null, $excludeSlugs),
        ]));
    }

    /**
     * Update a project with a regenerated unique slug, retrying on unique-index collisions.
     */
    public function updateWithUniqueSlug(array $attributes, string $businessName, ?string $city = null): bool
    {
        $excludeSlugs = [];

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $slug = static::generateUniqueSlug($businessName, $city, $this->id, $excludeSlugs);
            if ($attempt >= 3) {
                $suffix = '-' . Str::lower(Str::random(4));
                $slug = trim(substr($slug, 0, self::MAX_SLUG_LENGTH - strlen($suffix)), '-') . $suffix;
            }

            try {
                return $this->update(array_merge($attributes, ['slug' => $slug]));
            } catch (UniqueConstraintViolationException|QueryException $e) {
                if (! static::isSlugUniqueCollision($e) || $attempt === 7) {
                    throw $e;
                }
                $excludeSlugs[] = $slug;
            }
        }

        return false;
    }

    protected static function isSlugUniqueCollision(QueryException $e): bool
    {
        if ($e instanceof UniqueConstraintViolationException) {
            return true;
        }

        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $message = strtolower($e->getMessage());

        return in_array($sqlState, ['23000', '23505', '19'], true)
            && (str_contains($message, 'slug') || str_contains($message, 'unique'));
    }
}
