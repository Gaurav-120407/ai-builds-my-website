<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectSource extends Model
{
    protected $fillable = [
        'project_id',
        'type',
        'label',
        'url',
        'file_path',
        'mime_type',
        'status',
        'error_message',
        'extracted_text',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
