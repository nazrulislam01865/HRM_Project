<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->string('code', 30)->nullable()->after('company_id');
            $table->foreignId('grade_id')->nullable()->after('department_id')->constrained()->nullOnDelete();
        });

        // Existing positions get POS-001, POS-002, ... per company, in creation order.
        $counters = [];
        DB::table('positions')->orderBy('id')->get(['id', 'company_id'])->each(function ($row) use (&$counters) {
            $counters[$row->company_id] = ($counters[$row->company_id] ?? 0) + 1;
            DB::table('positions')->where('id', $row->id)
                ->update(['code' => 'POS-'.str_pad((string) $counters[$row->company_id], 3, '0', STR_PAD_LEFT)]);
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->unique(['company_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'code']);
            $table->dropConstrainedForeignId('grade_id');
            $table->dropColumn('code');
        });
    }
};
