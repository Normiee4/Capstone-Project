<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DepartmentAndUserSeeder extends Seeder
{
    private const DEFAULT_PASSWORD = 'Password123!';

    /**
     * Seed the 8 BAM-stage departments, 2 super admins, 8 department heads, and 24 employees.
     */
    public function run(): void
    {
        if (Role::count() === 0) {
            $this->call(RoleSeeder::class);
        }

        $superAdminRoleId = Role::where('role_name', 'super_admin')->value('role_id');
        $deptHeadRoleId = Role::where('role_name', 'dept_head')->value('role_id');
        $employeeRoleId = Role::where('role_name', 'employee')->value('role_id');

        $stages = [
            ['name' => 'Lead CRM',   'slug' => 'lead_crm'],
            ['name' => 'Accounting', 'slug' => 'accounting'],
            ['name' => 'Purchasing', 'slug' => 'purchasing'],
            ['name' => 'Inventory',  'slug' => 'inventory'],
            ['name' => 'Technical',  'slug' => 'technical'],
            ['name' => 'Invoicing',  'slug' => 'invoicing', 'stage' => 'invoice'],
            ['name' => 'Delivery',   'slug' => 'delivery'],
            ['name' => 'Collection', 'slug' => 'collection'],
        ];

        // 2 Super Admin accounts (no department)
        foreach ([1, 2] as $index) {
            User::updateOrCreate(
                ['email' => "superadmin{$index}@example.com"],
                [
                    'name' => "Super Admin {$index}",
                    'email_verified_at' => now(),
                    'password' => self::DEFAULT_PASSWORD,
                    'status' => 'active',
                    'role_id' => $superAdminRoleId,
                    'department_id' => null,
                ]
            );
        }

        // 8 Departments + 1 Dept Head + 3 Employees per department
        foreach ($stages as $stage) {
            $department = Department::firstOrCreate(
                ['department_name' => $stage['name']],
                [
                    'department_description' => "{$stage['name']} stage",
                    'department_head' => "{$stage['name']} Head",
                    'department_status' => 'active',
                ]
            );
            $department->update(['stage' => $stage['stage'] ?? $stage['slug']]);

            User::updateOrCreate(
                ['email' => "{$stage['slug']}.head@example.com"],
                [
                    'name' => "{$stage['name']} Head",
                    'email_verified_at' => now(),
                    'password' => self::DEFAULT_PASSWORD,
                    'status' => 'active',
                    'role_id' => $deptHeadRoleId,
                    'department_id' => $department->department_id,
                ]
            );

            foreach ([1, 2, 3] as $num) {
                User::updateOrCreate(
                    ['email' => "{$stage['slug']}.emp{$num}@example.com"],
                    [
                        'name' => "{$stage['name']} Employee {$num}",
                        'email_verified_at' => now(),
                        'password' => self::DEFAULT_PASSWORD,
                        'status' => 'active',
                        'role_id' => $employeeRoleId,
                        'department_id' => $department->department_id,
                    ]
                );
            }
        }
    }
}
