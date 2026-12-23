<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_metrics', function (Blueprint $table) {
            if (! Schema::hasColumn('content_metrics', 'reposts')) {
                $table->unsignedBigInteger('reposts')->nullable()->after('shares');
            }
        });

        Schema::table('content_metric_histories', function (Blueprint $table) {
            if (! Schema::hasColumn('content_metric_histories', 'reposts')) {
                $table->unsignedBigInteger('reposts')->nullable()->after('shares');
            }
        });

        Schema::table('contents', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'contents_user_id_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('contents', function (Blueprint $table) {
            $table->dropIndex('contents_user_id_created_at_index');
        });

        Schema::table('content_metric_histories', function (Blueprint $table) {
            if (Schema::hasColumn('content_metric_histories', 'reposts')) {
                $table->dropColumn('reposts');
            }
        });

        Schema::table('content_metrics', function (Blueprint $table) {
            if (Schema::hasColumn('content_metrics', 'reposts')) {
                $table->dropColumn('reposts');
            }
        });
    }
};
