<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if (Schema::hasTable('wa_logs')) {
            if ($driver === 'pgsql') {
                DB::statement('CREATE INDEX IF NOT EXISTS idx_wa_logs_status_created ON wa_logs (status, created_at DESC)');
                DB::statement('CREATE INDEX IF NOT EXISTS idx_wa_logs_type_created ON wa_logs (type, created_at DESC)');
                DB::statement('CREATE INDEX IF NOT EXISTS idx_wa_logs_created_at ON wa_logs (created_at DESC)');
            } else {
                Schema::table('wa_logs', function (Blueprint $table) {
                    if (!Schema::hasIndex('wa_logs', 'idx_wa_logs_status_created')) {
                        $table->index(['status', 'created_at'], 'idx_wa_logs_status_created');
                    }
                    if (!Schema::hasIndex('wa_logs', 'idx_wa_logs_type_created')) {
                        $table->index(['type', 'created_at'], 'idx_wa_logs_type_created');
                    }
                    if (!Schema::hasIndex('wa_logs', 'idx_wa_logs_created_at')) {
                        $table->index('created_at', 'idx_wa_logs_created_at');
                    }
                });
            }
        }

        if (Schema::hasTable('settings')) {
            $newDefaults = [
                'wa_gateway_host_ip' => '',
                'wa_gateway_internal_url' => '',
                'wa_connect_timeout' => '3',
                'wa_request_timeout' => '8',
            ];

            foreach ($newDefaults as $key => $value) {
                $exists = DB::table('settings')->where('key', $key)->exists();
                if (!$exists) {
                    DB::table('settings')->insert([
                        'key' => $key,
                        'value' => $value,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if (Schema::hasTable('wa_logs')) {
            if ($driver === 'pgsql') {
                DB::statement('DROP INDEX IF EXISTS idx_wa_logs_status_created');
                DB::statement('DROP INDEX IF EXISTS idx_wa_logs_type_created');
                DB::statement('DROP INDEX IF EXISTS idx_wa_logs_created_at');
            } else {
                Schema::table('wa_logs', function (Blueprint $table) {
                    if (Schema::hasIndex('wa_logs', 'idx_wa_logs_status_created')) {
                        $table->dropIndex('idx_wa_logs_status_created');
                    }
                    if (Schema::hasIndex('wa_logs', 'idx_wa_logs_type_created')) {
                        $table->dropIndex('idx_wa_logs_type_created');
                    }
                    if (Schema::hasIndex('wa_logs', 'idx_wa_logs_created_at')) {
                        $table->dropIndex('idx_wa_logs_created_at');
                    }
                });
            }
        }
    }
};
