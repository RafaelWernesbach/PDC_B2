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
        Schema::table('security_events', function (Blueprint $table) {
            // Índices para otimização de queries críticas do realtime processor
            
            // Fetch pending events: WHERE status = 'pending' ORDER BY id ASC LIMIT ?
            $table->index(['status', 'id'], 'idx_se_status_id');
            
            // Requeue stale events: WHERE status = 'processing' AND created_at <= ?
            $table->index('created_at', 'idx_se_created_at_perf');
            
            // Queries adicionais por event_type
            $table->index('event_type', 'idx_se_event_type_perf');
            
            // Queries por IP (detecção de anomalias)
            $table->index('ip', 'idx_se_ip_perf');
        });

        Schema::table('security_alerts', function (Blueprint $table) {
            // Queries por severity e data
            $table->index(['severity', 'created_at'], 'idx_sa_severity_created');
            
            // Queries por alert_type
            $table->index('alert_type', 'idx_sa_alert_type_perf');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('security_events', function (Blueprint $table) {
            $table->dropIndex('idx_se_status_id');
            $table->dropIndex('idx_se_created_at_perf');
            $table->dropIndex('idx_se_event_type_perf');
            $table->dropIndex('idx_se_ip_perf');
        });

        Schema::table('security_alerts', function (Blueprint $table) {
            $table->dropIndex('idx_sa_severity_created');
            $table->dropIndex('idx_sa_alert_type_perf');
        });
    }
};
