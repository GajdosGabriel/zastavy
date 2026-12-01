<?php

namespace Tests\Feature;

use App\Jobs\QueueHeartbeat;
use App\Services\OperationsHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'operations.heartbeat_max_age' => 900]);
        Log::spy();
    }

    private function heartbeat(): void
    {
        Cache::put('ops:scheduler-heartbeat', now()->timestamp);
        (new QueueHeartbeat)->handle();
    }

    public function test_healthy_dependencies_and_heartbeats_succeed(): void
    {
        $this->heartbeat();
        $this->artisan('ops:check', ['--json' => true])->assertExitCode(0);
        $this->assertNotContains('failed', app(OperationsHealth::class)->checks());
    }

    public function test_missing_or_stale_worker_is_reported_without_customer_payload(): void
    {
        Cache::put('ops:scheduler-heartbeat', now()->timestamp);
        Cache::put('ops:worker-heartbeat', now()->subMinutes(16)->timestamp);
        $this->artisan('ops:check', ['--json' => true])->assertExitCode(1);
        $this->assertSame('failed', app(OperationsHealth::class)->checks()['queue_worker']);
        Log::shouldHaveReceived('error')->with('operations.unhealthy', \Mockery::on(fn ($data) => $data['checks']['queue_worker'] === 'failed'));
    }

    public function test_worker_gets_time_to_process_probe_after_scheduler_outage(): void
    {
        $health = app(OperationsHealth::class);
        $this->heartbeat();

        $this->travel(20)->minutes();
        $health->recordSchedulerHeartbeat();
        $this->assertSame('ok', $health->checks()['queue_worker']);
        Log::shouldHaveReceived('warning')->with('operations.scheduler_gap', ['seconds' => 1200]);

        // Worker, ktorý sa neozve ani potom, sa nahlási.
        foreach (range(1, 4) as $_) {
            $this->travel(5)->minutes();
            $health->recordSchedulerHeartbeat();
        }
        $this->assertSame('failed', $health->checks()['queue_worker']);
    }

    public function test_dead_worker_is_reported_when_scheduler_runs_regularly(): void
    {
        $health = app(OperationsHealth::class);
        $this->heartbeat();
        foreach (range(1, 4) as $_) {
            $this->travel(5)->minutes();
            $health->recordSchedulerHeartbeat();
        }
        $this->assertSame('failed', $health->checks()['queue_worker']);
    }

    public function test_deploy_cache_clear_does_not_erase_heartbeats(): void
    {
        // Produkcia: predvolená cache je databázová, heartbeaty v súborovom store.
        config(['cache.default' => 'database', 'operations.heartbeat_store' => 'operations']);
        $heartbeats = Cache::store('operations');
        try {
            $this->heartbeat();
            $heartbeats->put('ops:scheduler-heartbeat', now()->timestamp);
            // Nasadenie spúšťa optimize:clear → cache:clear predvolenej cache.
            $this->artisan('cache:clear')->assertExitCode(0);
            $this->assertNotContains('failed', app(OperationsHealth::class)->checks());
        } finally {
            $heartbeats->flush();
        }
    }
    public function test_missing_scheduler_is_not_masked_by_running_worker(): void
    {
        (new QueueHeartbeat)->handle();
        $this->assertSame('failed', app(OperationsHealth::class)->checks()['scheduler']);
    }

    public function test_queue_backlog_and_failed_jobs_are_detected(): void
    {
        $this->heartbeat();
        config(['operations.queue_max_size' => 0]);
        QueueHeartbeat::dispatch();
        $this->assertSame('failed', app(OperationsHealth::class)->checks()['queue_backlog']);
        app('queue.failer')->log('database', 'default', json_encode(['uuid' => (string) Str::uuid()]), 'Test failure');
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertSame('failed', app(OperationsHealth::class)->checks()['failed_jobs']);
    }

    public function test_synchronous_queue_is_not_a_healthy_background_worker(): void
    {
        $this->heartbeat();
        config(['queue.default' => 'sync']);
        $this->assertSame('failed', app(OperationsHealth::class)->checks()['queue_worker']);
    }

    public function test_cron_worker_consumes_queue_until_empty_with_system_log_subscriber(): void
    {
        $this->freezeTime();
        QueueHeartbeat::dispatch();
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1, '--sleep' => 0])->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(now()->timestamp, Cache::get('ops:worker-heartbeat'));
    }

    public function test_heartbeat_job_is_consumed_by_database_worker(): void
    {
        $this->freezeTime();
        $this->assertNull(Cache::get('ops:worker-heartbeat'));
        QueueHeartbeat::dispatch();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1, '--sleep' => 0])->assertExitCode(0);
        $this->assertSame(now()->timestamp, Cache::get('ops:worker-heartbeat'));
        $this->assertDatabaseCount('jobs', 0);
    }
}
