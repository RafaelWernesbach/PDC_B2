<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 50)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable()->index();
            $table->string('endpoint')->nullable();
            $table->string('method', 10)->nullable();
            $table->unsignedSmallInteger('status_code')->nullable()->index();
            $table->text('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['status', 'id']);
            $table->index(['event_type', 'created_at']);
        });

        Schema::create('security_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('alert_type', 50)->index();
            $table->string('severity', 20)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable()->index();
            $table->text('message');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('security_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('metric_type', 50)->index();
            $table->string('metric_key')->index();
            $table->decimal('metric_value', 20, 4);
            $table->timestamp('period_start')->index();
            $table->timestamp('period_end')->index();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['metric_type', 'period_start', 'period_end']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_metrics');
        Schema::dropIfExists('security_alerts');
        Schema::dropIfExists('security_events');
    }
};
