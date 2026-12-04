<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\View\View;

class PublicSiteController extends Controller
{
    public function show(string $slug): View
    {
        $project = Project::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->with(['sections' => fn ($q) => $q->where('is_visible', true), 'photos'])
            ->firstOrFail();

        return $this->renderSite($project, false);
    }

    public function preview(Project $project): View
    {
        $project->load(['sections' => fn ($q) => $q->where('is_visible', true), 'photos']);

        return $this->renderSite($project, true);
    }

    private function renderSite(Project $project, bool $isPreview): View
    {
        $sections = $project->sections->keyBy('section_key');
        $photosById = $project->photos->keyBy('id');
        $theme = $project->theme_config ?? [
            'preset' => 'luxury',
            'primary_color' => '#09090b',
            'accent_color' => '#d4af37',
        ];

        return view('sites.public', compact('project', 'sections', 'photosById', 'theme', 'isPreview'));
    }
}
