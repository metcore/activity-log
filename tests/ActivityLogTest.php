<?php

namespace Herca\ActivityLog\Tests;

use Herca\ActivityLog\Events\ActivityLogged;
use Herca\ActivityLog\Models\ActivityLog;
use Herca\ActivityLog\Tests\Fixtures\Post;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

class ActivityLogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->string('type', 50);
            $table->json('snapshot')->nullable();
            $table->text('note')->nullable();
            $table->string('request_id', 100)->nullable()->index();
            $table->string('related_id', 100)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['type', 'created_at']);
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('content')->nullable();
            $table->timestamps();
        });
    }

    public function test_it_logs_created_updated_and_deleted_events(): void
    {
        $post = Post::create([
            'title' => 'Draft',
            'content' => 'Initial',
        ]);

        $post->update([
            'title' => 'Published',
        ]);

        $post->delete();

        $this->assertSame(3, ActivityLog::query()->count());
        $this->assertSame(['created', 'updated', 'deleted'], ActivityLog::query()->orderBy('id')->pluck('type')->all());
    }

    public function test_it_skips_update_log_when_only_ignored_attributes_change(): void
    {
        $post = Post::create([
            'title' => 'Draft',
            'content' => 'Initial',
        ]);

        $post->touch();

        $this->assertSame(1, ActivityLog::query()->count());
    }

    public function test_it_can_create_manual_log_entries(): void
    {
        $post = Post::create([
            'title' => 'Draft',
            'content' => 'Initial',
        ]);

        $post->logActivity('approved', [
            'changes' => ['status' => 'approved'],
            'old' => ['status' => 'pending'],
            'note' => 'Approved by moderator',
        ]);

        $log = ActivityLog::query()->latest('id')->first();

        $this->assertSame('approved', $log->type);
        $this->assertSame('Approved by moderator', $log->note);
        $this->assertSame(['status' => 'approved'], $log->snapshot['changes']);
    }

    public function test_it_dispatches_activity_logged_event(): void
    {
        Event::fake([ActivityLogged::class]);

        Post::create([
            'title' => 'Draft',
            'content' => 'Initial',
        ]);

        Event::assertDispatched(ActivityLogged::class);
    }
}
