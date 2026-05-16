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
        Schema::create('system_performance_metrics', function (Blueprint $table): void {
            $table->id();
            $table->string('host_name');
            $table->decimal('cpu_usage_percent', 5, 2);
            $table->decimal('memory_usage_percent', 5, 2);
            $table->unsignedBigInteger('memory_used_bytes');
            $table->unsignedBigInteger('memory_total_bytes');
            $table->decimal('swap_usage_percent', 5, 2)->nullable();
            $table->decimal('disk_usage_percent', 5, 2);
            $table->unsignedBigInteger('disk_used_bytes');
            $table->unsignedBigInteger('disk_total_bytes');
            $table->decimal('load_avg_1m', 8, 2)->nullable();
            $table->decimal('load_avg_5m', 8, 2)->nullable();
            $table->decimal('load_avg_15m', 8, 2)->nullable();
            $table->unsignedBigInteger('disk_read_bytes_per_sec')->default(0);
            $table->unsignedBigInteger('disk_write_bytes_per_sec')->default(0);
            $table->unsignedBigInteger('network_sent_bytes_per_sec')->default(0);
            $table->unsignedBigInteger('network_received_bytes_per_sec')->default(0);
            $table->unsignedInteger('process_count')->default(0);
            $table->unsignedSmallInteger('cpu_logical_cores')->nullable();
            $table->unsignedSmallInteger('cpu_physical_cores')->nullable();
            $table->timestamp('booted_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('collected_at');
            $table->timestamp('created_at')->nullable();

            $table->index('collected_at');
            $table->index(['host_name', 'collected_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_performance_metrics');
    }
};
