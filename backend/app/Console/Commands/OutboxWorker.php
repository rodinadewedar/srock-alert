<?php

namespace App\Console\Commands;

use App\Services\AlertCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * T1 fix, part 2. Copies alerts from the Postgres outbox into Redis.
 *  - FOR UPDATE SKIP LOCKED: several workers can run at once without taking the same rows.
 *  - A row is marked processed only after the Redis write worked (same transaction).
 *  - Redis down? The transaction rolls back and we retry every second. Nothing is lost.
 *  - HSET / ZADD are idempotent, so a retry never creates a duplicate in Redis.
 */
class OutboxWorker extends Command
{
    protected $signature = 'outbox:work {--sleep=300 : milliseconds to wait when the outbox is empty}';

    protected $description = 'Move alerts from the Postgres outbox into Redis';

    public function handle(): int
    {
        $this->info('outbox worker started (Ctrl+C to stop)');
        $idleMs = (int) $this->option('sleep');

        while (true) {
            try {
                $count = DB::transaction(function () {
                    $rows = DB::table('outbox')
                        ->whereNull('processed_at')
                        ->orderBy('id')
                        ->limit(100)
                        ->lock('FOR UPDATE SKIP LOCKED')
                        ->get();

                    foreach ($rows as $row) {
                        AlertCache::add(json_decode($row->payload, true)); // throws if Redis is down
                        DB::table('outbox')->where('id', $row->id)->update(['processed_at' => now()]);
                    }

                    return $rows->count();
                });

                if ($count === 0) {
                    usleep($idleMs * 1000);
                } else {
                    $this->line("synced {$count} alert(s) to Redis");
                }
            } catch (\Throwable $e) {
                $this->warn('Redis/DB unavailable, retrying in 1s: '.$e->getMessage());
                sleep(1);
            }
        }
    }
}
