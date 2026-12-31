<?php

use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Line Manager becomes a built-in role in every company (approved design).
| A company that already made its own "Line Manager" role keeps it, with its permissions;
| it is only marked as the built-in one. Nobody is moved into the role.
*/
return new class extends Migration
{
    public function up(): void
    {
        $def = config('access.roles.line-manager');
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            if (DB::table('roles')->where('company_id', $companyId)->where('slug', 'line-manager')->exists()) {
                continue;
            }
            $existing = DB::table('roles')->where('company_id', $companyId)->whereNull('slug')
                ->whereRaw('lower(name) = ?', ['line manager'])->first();
            if ($existing) {
                DB::table('roles')->where('id', $existing->id)->update([
                    'slug' => 'line-manager',
                    'scopes' => $existing->scopes ?? json_encode($def['scopes']),
                    'updated_at' => now(),
                ]);

                continue;
            }
            DB::table('roles')->insert([
                'company_id' => $companyId, 'name' => $def['name'], 'slug' => 'line-manager', 'rank' => $def['rank'],
                'is_system' => false, 'permissions' => json_encode(Access::normalize($def['permissions'] ?? [])),
                'scopes' => json_encode($def['scopes']), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Keep the role if anyone holds it; otherwise remove the built-in copy.
        $ids = DB::table('roles')->where('slug', 'line-manager')->pluck('id');
        foreach ($ids as $id) {
            if (DB::table('users')->where('role_id', $id)->exists()) {
                DB::table('roles')->where('id', $id)->update(['slug' => null]);
            } else {
                DB::table('roles')->where('id', $id)->delete();
            }
        }
    }
};
