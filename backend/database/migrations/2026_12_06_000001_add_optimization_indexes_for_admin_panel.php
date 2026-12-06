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

        if ($driver === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS idx_reg_registration_status ON registrations (registration_status)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_reg_package_type ON registrations (package_type)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_reg_school_id ON registrations (school_name, id)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_reg_school_name_lower ON registrations ((LOWER(TRIM(school_name))))');

            DB::statement('CREATE INDEX IF NOT EXISTS idx_schools_name_lower ON schools ((LOWER(TRIM(name))))');

            DB::statement('CREATE INDEX IF NOT EXISTS idx_registrants_school_name ON registrants (school_name)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_registrants_role_active ON registrants (registrant_role, is_active)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_registrants_district ON registrants (school_district)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_registrants_school_name_lower ON registrants ((LOWER(TRIM(school_name))))');
            return;
        }

        // Fallback untuk SQLite / MySQL
        Schema::table('registrations', function (Blueprint $table) {
            if (Schema::hasColumn('registrations', 'registration_status') && !Schema::hasIndex('registrations', 'idx_reg_registration_status')) {
                $table->index('registration_status', 'idx_reg_registration_status');
            }
            if (Schema::hasColumn('registrations', 'package_type') && !Schema::hasIndex('registrations', 'idx_reg_package_type')) {
                $table->index('package_type', 'idx_reg_package_type');
            }
            if (Schema::hasColumn('registrations', 'school_name') && !Schema::hasIndex('registrations', 'idx_reg_school_id')) {
                $table->index(['school_name', 'id'], 'idx_reg_school_id');
            }
        });

        Schema::table('registrants', function (Blueprint $table) {
            if (Schema::hasColumn('registrants', 'school_name') && !Schema::hasIndex('registrants', 'idx_registrants_school_name')) {
                $table->index('school_name', 'idx_registrants_school_name');
            }
            if (Schema::hasColumn('registrants', 'registrant_role') && Schema::hasColumn('registrants', 'is_active') && !Schema::hasIndex('registrants', 'idx_registrants_role_active')) {
                $table->index(['registrant_role', 'is_active'], 'idx_registrants_role_active');
            }
            if (Schema::hasColumn('registrants', 'school_district') && !Schema::hasIndex('registrants', 'idx_registrants_district')) {
                $table->index('school_district', 'idx_registrants_district');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS idx_reg_registration_status');
            DB::statement('DROP INDEX IF EXISTS idx_reg_package_type');
            DB::statement('DROP INDEX IF EXISTS idx_reg_school_id');
            DB::statement('DROP INDEX IF EXISTS idx_reg_school_name_lower');
            DB::statement('DROP INDEX IF EXISTS idx_schools_name_lower');
            DB::statement('DROP INDEX IF EXISTS idx_registrants_school_name');
            DB::statement('DROP INDEX IF EXISTS idx_registrants_role_active');
            DB::statement('DROP INDEX IF EXISTS idx_registrants_district');
            DB::statement('DROP INDEX IF EXISTS idx_registrants_school_name_lower');
            return;
        }

        Schema::table('registrations', function (Blueprint $table) {
            if (Schema::hasIndex('registrations', 'idx_reg_registration_status')) {
                $table->dropIndex('idx_reg_registration_status');
            }
            if (Schema::hasIndex('registrations', 'idx_reg_package_type')) {
                $table->dropIndex('idx_reg_package_type');
            }
            if (Schema::hasIndex('registrations', 'idx_reg_school_id')) {
                $table->dropIndex('idx_reg_school_id');
            }
        });

        Schema::table('registrants', function (Blueprint $table) {
            if (Schema::hasIndex('registrants', 'idx_registrants_school_name')) {
                $table->dropIndex('idx_registrants_school_name');
            }
            if (Schema::hasIndex('registrants', 'idx_registrants_role_active')) {
                $table->dropIndex('idx_registrants_role_active');
            }
            if (Schema::hasIndex('registrants', 'idx_registrants_district')) {
                $table->dropIndex('idx_registrants_district');
            }
        });
    }
};
