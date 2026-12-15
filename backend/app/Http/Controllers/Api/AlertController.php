<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Services\AlertCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlertController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'symbol' => 'required|string|max:20',
            'target_price' => 'required|numeric|gt:0',
            'direction' => 'required|in:above,below',
        ]);
        $validated['symbol'] = strtoupper($validated['symbol']);

        return strtolower(env('ALERT_MODE', 'outbox')) === 'naive'
            ? $this->storeNaive($validated)
            : $this->storeWithOutbox($validated);
    }

    /**
     * T1 "before" (naive): save in Postgres, THEN write to Redis. They cannot share a transaction.
     * If Redis is down the alert is already committed but the client gets a 500, retries, and we get duplicates.
     */
    private function storeNaive(array $data)
    {
        $alert = Alert::create($data);
        AlertCache::add($alert->only(['id', 'symbol', 'target_price', 'direction', 'user_id'])); // throws if Redis is down

        return response()->json(['message' => 'Alert created successfully', 'alert' => $alert], 201);
    }

    /**
     * T1 fix (Transactional Outbox): alert + outbox row in ONE Postgres transaction, answer 201 immediately.
     * The API never talks to Redis; `php artisan outbox:work` copies the alert to Redis (and retries while Redis is down).
     */
    private function storeWithOutbox(array $data)
    {
        $alert = DB::transaction(function () use ($data) {
            $alert = Alert::create($data);
            DB::table('outbox')->insert([
                'alert_id' => $alert->id,
                'payload' => json_encode([
                    'id' => $alert->id,
                    'symbol' => $alert->symbol,
                    'target_price' => (float) $alert->target_price,
                    'direction' => $alert->direction,
                    'user_id' => $alert->user_id,
                ]),
            ]);

            return $alert;
        });

        return response()->json(['message' => 'Alert created successfully', 'alert' => $alert], 201);
    }

    public function show(int $id)
    {
        return response()->json(Alert::findOrFail($id));
    }
}
