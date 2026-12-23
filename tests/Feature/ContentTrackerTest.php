<?php

namespace Tests\Feature;

use App\Jobs\SyncContentMetrics;
use App\Models\ContentMetric;
use App\Models\User;
use App\Services\ContentTracker\MetricsNormalizer;
use App\Services\ContentTracker\MetricsUpdater;
use App\Services\ContentTracker\YtDlpException;
use App\Services\ContentTracker\YtDlpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContentTrackerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function api_routes_require_authentication_and_records_are_scoped_to_the_owner(): void
    {
        $this->getJson('/api/contents')->assertUnauthorized();

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $content = $otherUser->contents()->create($this->contentAttributes());

        $this->actingAs($owner)
            ->getJson('/api/contents/'.$content->id)
            ->assertNotFound();
    }

    #[Test]
    public function dashboard_is_session_protected_and_login_page_is_available(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/dashboard')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('VODA Content Tracker')
            ->assertSee('Refresh view')
            ->assertSee('Pending (Menunggu)');
    }

    #[Test]
    public function a_new_user_can_register_and_receive_a_dashboard_session(): void
    {
        $this->post('/register', [
            'name' => 'Tracker user',
            'email' => 'tracker@example.test',
            'password' => 'very-secure-password',
            'password_confirmation' => 'very-secure-password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'tracker@example.test']);
    }

    #[Test]
    public function adding_a_content_normalizes_urls_and_prevents_duplicates(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->actingAs($user);

        $first = $this->postJson('/api/contents', [
            'url' => 'https://www.instagram.com/reel/AbC_123/?igsh=first',
        ])->assertCreated();

        $this->postJson('/api/contents', [
            'url' => 'https://www.instagram.com/reel/AbC_123/?igsh=second',
        ])->assertOk();

        $this->assertDatabaseCount('contents', 1);
        $first->assertJsonPath('data.url', 'https://www.instagram.com/reel/AbC_123');
        Queue::assertPushed(SyncContentMetrics::class, 1);
    }

    #[Test]
    public function adding_a_private_or_unsupported_url_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/contents', ['url' => 'http://127.0.0.1/private'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');
    }

    #[Test]
    public function api_tokens_authenticate_and_can_only_be_issued_with_valid_credentials(): void
    {
        $user = User::factory()->create(['password' => Hash::make('correct-horse-battery')]);

        $this->postJson('/api/auth/token', [
            'email' => $user->email,
            'password' => 'incorrect',
        ])->assertUnauthorized();

        $tokenResponse = $this->postJson('/api/auth/token', [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertCreated();

        $this->withToken($tokenResponse->json('data.access_token'))
            ->getJson('/api/contents')
            ->assertOk();

        $this->deleteJson('/api/auth/token')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    #[Test]
    public function metric_updates_preserve_valid_values_and_only_record_changed_snapshots(): void
    {
        $content = User::factory()->create()->contents()->create($this->contentAttributes());
        $updater = new MetricsUpdater;
        $initial = ['views' => 100, 'likes' => 10, 'comments' => 2, 'shares' => 3, 'saves' => null];

        $this->assertTrue($updater->update($content, $initial));
        $this->assertFalse($updater->update($content, $initial));
        $this->assertTrue($updater->update($content, [
            'views' => 120,
            'likes' => null,
            'comments' => 2,
            'shares' => null,
            'saves' => null,
        ]));

        $this->assertDatabaseCount('content_metric_histories', 2);
        $this->assertDatabaseHas('content_metrics', [
            'content_id' => $content->id,
            'views' => 120,
            'likes' => 10,
            'shares' => 3,
        ]);
    }

    #[Test]
    public function dashboard_analytics_are_account_scoped_and_metrics_are_paginated(): void
    {
        $owner = User::factory()->create();
        $anotherOwner = User::factory()->create();
        $content = $owner->contents()->create($this->contentAttributes());
        $otherContent = $anotherOwner->contents()->create($this->contentAttributes());
        ContentMetric::query()->create([
            'content_id' => $content->id,
            'views' => 120,
            'likes' => 10,
            'comments' => 4,
            'shares' => 2,
            'engagement_rate' => 13.3333,
        ]);
        ContentMetric::query()->create([
            'content_id' => $otherContent->id,
            'views' => 999,
        ]);
        $content->metricHistories()->create([
            'views' => 100,
            'likes' => 10,
            'comments' => 4,
            'shares' => 2,
            'engagement_rate' => 16,
            'recorded_at' => now()->subMinutes(10),
            'created_at' => now()->subMinutes(10),
        ]);
        $content->metricHistories()->create([
            'views' => 120,
            'likes' => 10,
            'comments' => 4,
            'shares' => 2,
            'engagement_rate' => 13.3333,
            'recorded_at' => now(),
            'created_at' => now(),
        ]);

        $this->actingAs($owner)
            ->getJson('/api/dashboard/analytics')
            ->assertOk()
            ->assertJsonPath('data.total_contents', 1)
            ->assertJsonPath('data.total_views', 120)
            ->assertJsonPath('data.views_trend.0.views', 120);

        $this->getJson('/api/contents?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function scheduler_dispatches_only_due_active_content(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $due = $user->contents()->create($this->contentAttributes(['next_sync_at' => now()->subMinute()]));
        $user->contents()->create($this->contentAttributes(['next_sync_at' => now()->addHour()]));
        $user->contents()->create($this->contentAttributes([
            'is_active' => false,
            'next_sync_at' => now()->subMinute(),
        ]));

        $this->artisan('content:dispatch-sync')->assertSuccessful();

        Queue::assertPushed(SyncContentMetrics::class, 1);
        Queue::assertPushed(SyncContentMetrics::class, fn ($job) => $job->contentId === $due->id);
    }

    #[Test]
    public function repeated_manual_sync_requests_do_not_queue_the_same_content_twice(): void
    {
        Queue::fake();
        $content = User::factory()->create()->contents()->create($this->contentAttributes());
        $this->actingAs($content->user)
            ->postJson('/api/contents/'.$content->id.'/sync')
            ->assertAccepted();

        $this->postJson('/api/contents/'.$content->id.'/sync')->assertAccepted();

        Queue::assertPushed(SyncContentMetrics::class, 1);
    }

    #[Test]
    public function successful_jobs_update_metadata_metrics_and_sync_logs_without_network_access(): void
    {
        $content = User::factory()->create()->contents()->create($this->contentAttributes());
        $extractor = \Mockery::mock(YtDlpService::class);
        $extractor->shouldReceive('extract')->once()->with($content->content_url)->andReturn([
            'id' => 'external-123',
            'title' => 'Example post',
            'uploader' => 'creator',
            'view_count' => 100,
            'like_count' => 8,
            'comment_count' => 2,
            'share_count' => 1,
        ]);

        (new SyncContentMetrics($content->id))->handle(
            $extractor,
            new MetricsNormalizer,
            new MetricsUpdater,
        );

        $this->assertDatabaseHas('contents', [
            'id' => $content->id,
            'external_id' => 'external-123',
            'title' => 'Example post',
            'sync_status' => 'succeeded',
        ]);
        $this->assertDatabaseHas('content_metrics', [
            'content_id' => $content->id,
            'views' => 100,
            'shares' => 1,
        ]);
        $this->assertDatabaseHas('content_sync_logs', [
            'content_id' => $content->id,
            'status' => 'succeeded',
        ]);
    }

    #[Test]
    public function failed_extraction_keeps_the_last_valid_metrics(): void
    {
        $content = User::factory()->create()->contents()->create($this->contentAttributes());
        ContentMetric::query()->create([
            'content_id' => $content->id,
            'views' => 77,
            'likes' => 4,
        ]);
        $extractor = \Mockery::mock(YtDlpService::class);
        $extractor->shouldReceive('extract')->once()->andThrow(new YtDlpException('yt-dlp timed out.'));
        $job = new SyncContentMetrics($content->id);

        try {
            $job->handle($extractor, new MetricsNormalizer, new MetricsUpdater);
            $this->fail('The extractor exception should reach the queue worker for retry.');
        } catch (YtDlpException $exception) {
            $job->failed($exception);
        }

        $this->assertDatabaseHas('content_metrics', [
            'content_id' => $content->id,
            'views' => 77,
            'likes' => 4,
        ]);
        $this->assertDatabaseHas('contents', [
            'id' => $content->id,
            'sync_status' => 'failed',
            'sync_error' => 'yt-dlp timed out.',
        ]);
    }

    #[Test]
    public function users_can_log_in_and_out_via_session_routes(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secure-passphrase-123')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secure-passphrase-123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    #[Test]
    public function ownership_is_enforced_across_metrics_history_sync_and_bulk_endpoints(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherContent = $otherUser->contents()->create($this->contentAttributes());

        $this->actingAs($owner)
            ->getJson('/api/contents/'.$otherContent->id.'/metrics')
            ->assertNotFound();

        $this->getJson('/api/contents/'.$otherContent->id.'/history')
            ->assertNotFound();

        $this->postJson('/api/contents/'.$otherContent->id.'/sync')
            ->assertNotFound();

        $this->postJson('/api/content-sync/bulk', ['ids' => [$otherContent->id]])
            ->assertNotFound();
    }

    #[Test]
    public function analytics_returns_null_when_no_metrics_exist_instead_of_fake_zeroes(): void
    {
        $user = User::factory()->create();
        $user->contents()->create($this->contentAttributes());

        $this->actingAs($user)
            ->getJson('/api/dashboard/analytics')
            ->assertOk()
            ->assertJsonPath('data.total_contents', 1)
            ->assertJsonPath('data.total_views', null)
            ->assertJsonPath('data.total_likes', null)
            ->assertJsonPath('data.total_comments', null)
            ->assertJsonPath('data.total_shares', null)
            ->assertJsonPath('data.total_reposts', null)
            ->assertJsonPath('data.average_engagement_rate', null);
    }

    #[Test]
    public function platform_and_date_filters_scope_contents_and_analytics(): void
    {
        $user = User::factory()->create();
        $tiktok = $user->contents()->create($this->contentAttributes(['platform' => 'tiktok']));
        $instagramUrl = 'https://www.instagram.com/reel/FilterTest1';
        $instagram = $user->contents()->create([
            'platform' => 'instagram',
            'content_url' => $instagramUrl,
            'url_hash' => hash('sha256', $instagramUrl),
            'sync_status' => 'pending',
        ]);
        ContentMetric::query()->create(['content_id' => $tiktok->id, 'views' => 500, 'reposts' => 12]);
        ContentMetric::query()->create(['content_id' => $instagram->id, 'views' => 250, 'shares' => 5]);

        $this->actingAs($user)
            ->getJson('/api/contents?platform=tiktok')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $tiktok->id);

        $this->getJson('/api/dashboard/analytics?platform=tiktok')
            ->assertOk()
            ->assertJsonPath('data.total_contents', 1)
            ->assertJsonPath('data.total_views', 500)
            ->assertJsonPath('data.total_reposts', 12)
            ->assertJsonPath('data.total_shares', null);

        $this->getJson('/api/dashboard/analytics?date_from=2099-01-01&date_to=2099-01-02')
            ->assertOk()
            ->assertJsonPath('data.total_contents', 0)
            ->assertJsonPath('data.total_views', null);
    }

    #[Test]
    public function inactive_content_cannot_be_manually_synced(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $content = $user->contents()->create($this->contentAttributes(['is_active' => false]));

        $this->actingAs($user)
            ->postJson('/api/contents/'.$content->id.'/sync')
            ->assertUnprocessable();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function reposts_are_persisted_separately_from_shares_and_invalidates_filtered_cache(): void
    {
        $user = User::factory()->create();
        $content = $user->contents()->create($this->contentAttributes());
        $updater = new MetricsUpdater;

        $this->actingAs($user)
            ->getJson('/api/dashboard/analytics?platform=tiktok')
            ->assertOk()
            ->assertJsonPath('data.total_views', null);

        $updater->update($content, [
            'views' => 1000,
            'likes' => 100,
            'comments' => 10,
            'shares' => null,
            'reposts' => 42,
            'saves' => 5,
        ]);

        $this->assertDatabaseHas('content_metrics', [
            'content_id' => $content->id,
            'shares' => null,
            'reposts' => 42,
        ]);

        $this->getJson('/api/dashboard/analytics?platform=tiktok')
            ->assertOk()
            ->assertJsonPath('data.total_views', 1000)
            ->assertJsonPath('data.total_reposts', 42)
            ->assertJsonPath('data.total_shares', null);
    }

    /**
     * @return array<string, mixed>
     */
    private function contentAttributes(array $overrides = []): array
    {
        $url = 'https://www.tiktok.com/@creator/video/'.fake()->unique()->numerify('###############');

        return array_merge([
            'platform' => 'tiktok',
            'content_url' => $url,
            'url_hash' => hash('sha256', $url),
            'sync_status' => 'pending',
        ], $overrides);
    }
}
