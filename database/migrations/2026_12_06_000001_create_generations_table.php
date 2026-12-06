<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            // Our own id doubles as the Idempotency-Key and metadata.generation_id sent to Pixelforge.
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('pixelforge_id')->nullable()->unique();
            $table->string('status')->index();

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            // Money is integer nanodollars (1 USD = 1e9). Estimates are what the user is charged, markup included.
            $table->unsignedBigInteger('estimate_typical_nano');
            $table->unsignedBigInteger('estimate_max_nano');
            $table->unsignedBigInteger('provider_cost_nano')->nullable();
            $table->unsignedBigInteger('user_cost_nano')->nullable();
            $table->json('rates');
            $table->json('usage')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            // What is happening right now while it isn't final, e.g. "Pixelforge is busy, retrying".
            $table->string('notice')->nullable();

            $table->timestamp('started_at')->nullable();
            // Pixelforge's completed_at: the UTC day Pixelforge bills a generation on.
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            // A delivery repeated by Pixelforge has the same event id; the unique index makes it a no-op.
            $table->string('event_id')->unique();
            $table->string('type');
            $table->foreignUlid('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('delivery_attempt')->nullable();
            $table->json('payload');
            $table->timestamps();
        });

        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // purchase | charge
            // Signed nanodollars: purchases are positive, charges negative. A balance is the sum.
            $table->bigInteger('amount_nano');
            // One charge per generation, enforced by the database as well as by the code.
            $table->foreignUlid('generation_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('generations');
    }
};
