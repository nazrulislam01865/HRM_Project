<?php

use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Moves roles from the 12 flat permission keys to the access tree:
| - the existing system role (everything) becomes "Super Admin", so the same people keep full access;
| - a new "Admin" role is added with the default HR matrix (nobody is moved into it);
| - the Employee role and any custom roles get their old keys translated.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('slug', 40)->nullable()->after('name');
            $table->unsignedSmallInteger('rank')->default(30)->after('slug');
            $table->json('scopes')->nullable()->after('permissions');
        });

        $defaults = config('access.roles');
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $roles = DB::table('roles')->where('company_id', $companyId)->get();
            $names = $roles->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();

            foreach ($roles as $role) {
                if ($role->is_system) {
                    $name = in_array('super admin', $names, true) && mb_strtolower($role->name) !== 'super admin' ? $role->name : $defaults['super-admin']['name'];
                    DB::table('roles')->where('id', $role->id)->update([
                        'name' => $name, 'slug' => 'super-admin', 'rank' => 100,
                        'permissions' => json_encode(Access::keys()),
                    ]);

                    continue;
                }
                $isEmployee = mb_strtolower($role->name) === 'employee';
                DB::table('roles')->where('id', $role->id)->update([
                    'slug' => $isEmployee ? 'employee' : null,
                    'rank' => $isEmployee ? 10 : 30,
                    'permissions' => json_encode(Access::fromLegacy(array_merge(
                        json_decode($role->permissions ?? '[]', true) ?: [],
                        $isEmployee ? $defaults['employee']['permissions'] ?? [] : [],
                    ))),
                ]);
            }

            $hasAdmin = DB::table('roles')->where('company_id', $companyId)->where(fn ($q) => $q->where('slug', 'admin')->orWhereRaw('lower(name) = ?', ['admin']))->exists();
            if (! $hasAdmin) {
                DB::table('roles')->insert([
                    'company_id' => $companyId, 'name' => $defaults['admin']['name'], 'slug' => 'admin', 'rank' => 50,
                    'is_system' => false, 'permissions' => json_encode(Access::normalize($defaults['admin']['permissions'] ?? [])),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('roles')->where('company_id', $companyId)->whereNull('slug')->whereRaw('lower(name) = ?', ['admin'])
                    ->update(['slug' => 'admin', 'rank' => 50]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['slug', 'rank', 'scopes']);
        });
    }
};
