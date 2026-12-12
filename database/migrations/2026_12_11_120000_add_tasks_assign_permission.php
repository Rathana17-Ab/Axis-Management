<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Add the "Assign tasks" permission and give it to every role that could already manage all records,
     * so no existing role loses what it could do.
     */
    public function up(): void
    {
        $now = now();
        $permissionId = DB::table('permissions')->where('key', 'tasks.assign')->value('id')
            ?? DB::table('permissions')->insertGetId([
                'key' => 'tasks.assign',
                'label' => 'Assign tasks and manage planning',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        $manageAllId = DB::table('permissions')->where('key', 'records.manage_all')->value('id');

        if ($manageAllId === null) {
            return;
        }

        $roleIds = DB::table('permission_role')->where('permission_id', $manageAllId)->pluck('role_id');

        foreach ($roleIds as $roleId) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'tasks.assign')->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
