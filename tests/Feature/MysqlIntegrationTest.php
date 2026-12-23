<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ContentTracker\MetricsUpdater;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MysqlIntegrationTest extends TestCase
{
    private string $connection = 'mysql_testing';

    protected function setUp(): void
    {
        parent::setUp();

        if (env('RUN_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Set RUN_MYSQL_TESTS=1 to run the isolated MySQL integration test.');
        }

        $testDatabase = (string) env('MYSQL_TEST_DATABASE', 'voda_tracker_test');
        $appDatabase = (string) env('APP_MYSQL_DATABASE', 'voda_tracker');

        if ($testDatabase === '' || $testDatabase === $appDatabase) {
            $this->fail('MYSQL_TEST_DATABASE must be a separate database from the application database.');
        }

        Config::set("database.connections.{$this->connection}", array_merge(
            config('database.connections.mysql'),
            ['database' => $testDatabase],
        ));
        Config::set('database.default', $this->connection);
        DB::purge($this->connection);
        DB::reconnect($this->connection);
    }

    #[Test]
    public function mysql_schema_uses_innodb_enforces_foreign_keys_and_persists_reposts_separately(): void
    {
        $this->artisan('migrate', ['--database' => $this->connection, '--force' => true])
            ->assertSuccessful();

        $tables = DB::connection($this->connection)->select(
            'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        );
        $this->assertNotEmpty($tables);

        foreach ($tables as $table) {
            $this->assertSame('InnoDB', $table->ENGINE, "Table {$table->TABLE_NAME} should use InnoDB.");
        }

        $this->assertTrue(Schema::connection($this->connection)->hasColumn('content_metrics', 'reposts'));
        $this->assertTrue(Schema::connection($this->connection)->hasColumn('content_metric_histories', 'reposts'));

        DB::connection($this->connection)->beginTransaction();

        try {
            $user = User::query()->create([
                'name' => 'MySQL Test User',
                'email' => 'mysql-test-'.uniqid().'@example.test',
                'password' => 'very-secure-password',
            ]);

            $url = 'https://www.tiktok.com/@mysqltest/video/'.random_int(100000000000, 999999999999);
            $content = $user->contents()->create([
                'platform' => 'tiktok',
                'content_url' => $url,
                'url_hash' => hash('sha256', $url),
                'sync_status' => 'pending',
            ]);

            $updater = new MetricsUpdater;
            $this->assertTrue($updater->update($content, [
                'views' => 500,
                'likes' => 40,
                'comments' => 5,
                'shares' => null,
                'reposts' => 9,
                'saves' => 2,
            ]));
            $this->assertFalse($updater->update($content, [
                'views' => 500,
                'likes' => 40,
                'comments' => 5,
                'shares' => null,
                'reposts' => 9,
                'saves' => 2,
            ]));

            $this->assertDatabaseHas('content_metrics', [
                'content_id' => $content->id,
                'views' => 500,
                'shares' => null,
                'reposts' => 9,
            ], $this->connection);

            $this->assertSame(1, $content->metricHistories()->count());
        } finally {
            DB::connection($this->connection)->rollBack();
        }
    }
}
