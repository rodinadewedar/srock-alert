<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// T1: transactional outbox. A row is written in the SAME transaction as the alert.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained('alerts');
            $table->jsonb('payload');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
        });

        // Small partial index: the worker only ever looks at rows that are not processed yet.
        DB::statement('CREATE INDEX outbox_pending_idx ON outbox (id) WHERE processed_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox');
    }
};
