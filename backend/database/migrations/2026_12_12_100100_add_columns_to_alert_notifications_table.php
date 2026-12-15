<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// R5: the notifications table was an empty stub (id + timestamps only). Add what a notification needs.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->after('id');
            $table->unsignedBigInteger('alert_id')->nullable()->after('user_id');
            $table->text('message')->nullable()->after('alert_id');
            $table->index('alert_id');
        });
    }

    public function down(): void
    {
        Schema::table('alert_notifications', function (Blueprint $table) {
            $table->dropIndex(['alert_id']);
            $table->dropColumn(['user_id', 'alert_id', 'message']);
        });
    }
};
