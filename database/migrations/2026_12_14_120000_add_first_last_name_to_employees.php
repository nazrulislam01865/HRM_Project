<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
        });

        // Split existing display names: everything before the last space is the first name.
        foreach (DB::table('employees')->get(['id', 'display_name']) as $e) {
            $parts = preg_split('/\s+/', trim($e->display_name), 2);
            DB::table('employees')->where('id', $e->id)->update(['first_name' => $parts[0], 'last_name' => $parts[1] ?? '']);
        }
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['first_name', 'last_name']));
    }
};
