<?php

namespace App\Console\Commands;

use App\Models\Alert;
use App\Services\AlertCache;
use Illuminate\Console\Command;

/** R3: load every ACTIVE alert from Postgres into Redis (run it once at startup, or after Redis lost its data). */
class CacheWarm extends Command
{
    protected $signature = 'cache:warm';

    protected $description = 'Load all active alerts from Postgres into Redis';

    public function handle(): int
    {
        $n = 0;
        Alert::where('status', 'active')->orderBy('id')->chunkById(2000, function ($alerts) use (&$n) {
            foreach ($alerts as $a) {
                AlertCache::add($a->only(['id', 'symbol', 'target_price', 'direction', 'user_id']));
                $n++;
            }
        });
        $this->info("warmed {$n} active alert(s) into Redis");

        return self::SUCCESS;
    }
}
