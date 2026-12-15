<?php

namespace App\Services;

use Predis\Client;

/**
 * Writes alerts into the Redis cache that the Node matching engine reads (R3).
 *
 *   MATCH_MODE=zset (default) -> alerts:z:{SYMBOL}:{direction}  Sorted Set, member = alert id, score = target price
 *   MATCH_MODE=hash (naive)   -> alerts:hash:{SYMBOL}           Hash, field = alert id, value = JSON
 *
 * It uses its own Predis client on purpose: the Laravel Redis facade adds a key prefix
 * ("laravel-database-") and the Node engine would have to guess it. Plain keys = no surprises.
 */
class AlertCache
{
    private static ?Client $client = null;

    public static function redis(): Client
    {
        if (self::$client === null) {
            self::$client = new Client([
                'scheme' => 'tcp',
                'host' => env('REDIS_HOST', '127.0.0.1'),
                'port' => (int) env('REDIS_PORT', 6379),
                'timeout' => 1.0,              // fail fast when Redis is down
                'read_write_timeout' => 1.0,
            ]);
        }

        return self::$client;
    }

    /** @param array{id:int|string, symbol:string, target_price:float|string, direction:string, user_id?:int|string} $a */
    public static function add(array $a): void
    {
        $r = self::redis();
        $symbol = strtoupper($a['symbol']);
        $id = (string) $a['id'];
        $target = (float) $a['target_price'];

        if (strtolower(env('MATCH_MODE', 'zset')) === 'hash') {
            $r->hset("alerts:hash:{$symbol}", $id, json_encode([
                'd' => $a['direction'], 't' => $target, 'u' => (int) ($a['user_id'] ?? 0),
            ]));
        } else {
            $r->zadd("alerts:z:{$symbol}:{$a['direction']}", [$id => $target]);
        }
    }
}
