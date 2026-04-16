<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $tableName = config('activity-log.table_name', 'activity_logs');

        if (Schema::hasTable($tableName)) {
            return;
        }

        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->string('type', 50);
            $table->json('snapshot')->nullable();
            $table->text('note')->nullable();
            $table->string('request_id', 100)->nullable()->index();
            $table->string('related_id', 100)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('activity-log.table_name', 'activity_logs'));
    }
};
