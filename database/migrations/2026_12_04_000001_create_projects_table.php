<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('city')->nullable();
            $table->string('slug')->unique();
            $table->string('status', 40)->default('draft');
            $table->text('google_business_url')->nullable();
            $table->json('social_links')->nullable();
            $table->text('notes')->nullable();
            $table->longText('raw_research')->nullable();
            $table->json('extracted_analysis')->nullable();
            $table->json('verified_facts')->nullable();
            $table->json('theme_config')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
