<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');

            $table->string('symbol', 20);

            $table->decimal('target_price', 18, 6);

            $table->enum('direction', ['above', 'below']);

            $table->enum('status', ['active', 'triggered'])
                  ->default('active');

            $table->timestamp('triggered_at')->nullable();

            $table->timestamps();

            $table->index(['symbol', 'status']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
