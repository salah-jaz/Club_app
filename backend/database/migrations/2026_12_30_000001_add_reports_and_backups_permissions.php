<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ACTIONS = [
        'view' => 'View',
        'create' => 'Add',
        'edit' => 'Edit',
        'delete' => 'Delete',
    ];

    private const MODULES = [
        'reports',
        'backups',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $addedIds = [];

        foreach (self::MODULES as $module) {
            foreach (self::ACTIONS as $action => $verb) {
                $id = $module . '.' . $action;
                $addedIds[] = $id;
                $label = $verb . ' ' . str_replace('_', ' ', $module);

                DB::table('permissions')->updateOrInsert(
                    ['id' => $id],
                    [
                        'module' => $module,
                        'action' => $action,
                        'label' => $label,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }

        if (Schema::hasTable('admin_roles') && Schema::hasTable('admin_role_permissions')) {
            $roleIds = DB::table('admin_roles')
                ->whereIn('id', ['ar_super', 'ar_manager'])
                ->pluck('id');

            foreach ($roleIds as $roleId) {
                foreach ($addedIds as $permissionId) {
                    DB::table('admin_role_permissions')->insertOrIgnore([
                        'admin_role_id' => $roleId,
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $ids = [];
        foreach (self::MODULES as $module) {
            foreach (array_keys(self::ACTIONS) as $action) {
                $ids[] = $module . '.' . $action;
            }
        }

        if (Schema::hasTable('admin_role_permissions')) {
            DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
