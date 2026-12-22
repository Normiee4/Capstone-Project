<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Action;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = Role::pluck('role_id', 'role_name');

        $matrix = [
            'super_admin' => [
                Action::USERS_VIEW => 'all',
                Action::USERS_INVITE => 'all',
                Action::USERS_CREATE => 'all',
                Action::USERS_UPDATE => 'all',
                Action::USERS_RESET_PASSWORD => 'all',
                Action::USERS_DISABLE => 'all',
                Action::USERS_ARCHIVE => 'all',
                Action::USERS_DELETE => 'all',
                Action::ROLES_ASSIGN => 'all',
                Action::PERMISSIONS_MANAGE => 'all',
                Action::AUDIT_VIEW => 'all',
                Action::MODULES_MANAGE => 'all',
                Action::PIPELINE_RUN => 'all',
                Action::BACKUPS_MANAGE => 'all',
                Action::MONITORING_VIEW => 'all',
                Action::RECORDS_VIEW => 'all',
                Action::RECORDS_CREATE => 'all',
                Action::RECORDS_UPDATE => 'all',
                Action::RECORDS_ARCHIVE => 'all',
                Action::RECORDS_APPROVE => 'all',
                // No stage work, approval or move in Order Tracking (v7.2). Importing
                // deals stays, since uploading registry data is module management.
                Action::TRACKING_VIEW => 'all',
                Action::TRACKING_IMPORT_RETRY => 'all',
                Action::TRACKING_ASSIGN => 'all',
            ],
            'dept_head' => [
                Action::USERS_VIEW => 'department',
                Action::USERS_INVITE => 'department',
                Action::USERS_UPDATE => 'department',
                Action::USERS_DISABLE => 'department',
                Action::PIPELINE_RUN => 'department',
                Action::BACKUPS_MANAGE => 'department',
                Action::MONITORING_VIEW => 'department',
                Action::RECORDS_VIEW => 'department',
                Action::RECORDS_CREATE => 'department',
                Action::RECORDS_UPDATE => 'department',
                Action::RECORDS_ARCHIVE => 'department',
                Action::RECORDS_APPROVE => 'department',
                Action::TRACKING_VIEW => 'all',
                // Their own department's stage only (v7.2), resolved by DealStage::resolveScope().
                Action::TRACKING_ACT => 'department',
                Action::TRACKING_STAGE_APPROVE => 'department',
                Action::TRACKING_STAGE_MOVE => 'department',
                Action::TRACKING_APPROVE_PROCESS => 'all',
                Action::TRACKING_IMPORT_RETRY => 'all',
                Action::TRACKING_ASSIGN => 'department',
            ],
            'employee' => [
                Action::MONITORING_VIEW => 'department',
                Action::RECORDS_VIEW => 'department',
                Action::RECORDS_CREATE => 'own',
                Action::RECORDS_UPDATE => 'own',
                Action::RECORDS_ARCHIVE => 'own',
                Action::RECORDS_APPROVE => 'own',
                Action::TRACKING_VIEW => 'own',
                Action::TRACKING_ACT => 'own',
            ],
        ];

        foreach ($matrix as $roleName => $actions) {
            $roleId = $roles[$roleName] ?? null;

            if ($roleId === null) {
                continue;
            }

            Permission::where('role_id', $roleId)
                ->whereNotIn('action', array_keys($actions))
                ->delete();

            foreach ($actions as $action => $scope) {
                Permission::updateOrCreate(
                    ['role_id' => $roleId, 'action' => $action],
                    ['scope' => $scope],
                );
            }
        }
    }
}
