<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectAsset extends Model
{
    protected $fillable = [
        'project_id',
        'original_name',
        'file_path',
        'file_data',
        'mime_type',
        'kind',
        'caption',
        'sort_order',
    ];

    protected $hidden = [
        'file_data',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function publicUrl(): string
    {
        return route('assets.show', $this);
    }
}
