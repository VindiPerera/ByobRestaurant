<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Cashiers need to start and close their own shift to use the POS.
     */
    public function up(): void
    {
        $roleId = DB::table('roles')->where('name', 'Cashier')->value('id');
        $moduleId = DB::table('modules')->where('route', 'shifts.index')->value('id');

        // On a fresh install the roles are seeded later, by ModuleSeeder.
        if ($roleId && $moduleId) {
            DB::table('role_module')->insertOrIgnore([
                'role_id' => $roleId,
                'module_id' => $moduleId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Left in place: the assignment may have existed before this migration.
    }
};
