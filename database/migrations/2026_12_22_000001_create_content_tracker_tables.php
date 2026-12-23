<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 16);
            $table->string('external_id', 191)->nullable();
            $table->text('content_url');
            $table->char('url_hash', 64);
            $table->string('title', 1000)->nullable();
            $table->longText('description')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->string('creator_name')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('next_sync_at')->nullable()->index();
            $table->string('sync_status', 20)->default('pending')->index();
            $table->text('sync_error')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'platform', 'external_id']);
            $table->unique(['user_id', 'platform', 'url_hash']);
            $table->index('platform');
            $table->index('external_id');
            $table->index(['is_active', 'next_sync_at']);
        });

        Schema::create('content_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('likes')->nullable();
            $table->unsignedBigInteger('comments')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->unsignedBigInteger('saves')->nullable();
            $table->decimal('engagement_rate', 10, 4)->nullable();
            $table->timestamps();
        });

        Schema::create('content_metric_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('likes')->nullable();
            $table->unsignedBigInteger('comments')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->unsignedBigInteger('saves')->nullable();
            $table->decimal('engagement_rate', 10, 4)->nullable();
            $table->timestamp('recorded_at', 6);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['content_id', 'recorded_at']);
        });

        Schema::create('content_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->unsignedInteger('execution_time_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('synced_at', 6);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['content_id', 'synced_at']);
            $table->index(['status', 'synced_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_sync_logs');
        Schema::dropIfExists('content_metric_histories');
        Schema::dropIfExists('content_metrics');
        Schema::dropIfExists('contents');
    }
};
