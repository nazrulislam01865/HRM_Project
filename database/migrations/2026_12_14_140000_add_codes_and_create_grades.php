<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->after('company_id');
        });

        // Give existing departments a code in creation order: DEP-001, DEP-002, ...
        $counters = [];
        DB::table('departments')->orderBy('id')->get(['id', 'company_id'])->each(function ($row) use (&$counters) {
            $counters[$row->company_id] = ($counters[$row->company_id] ?? 0) + 1;
            DB::table('departments')->where('id', $row->id)
                ->update(['code' => 'DEP-'.str_pad((string) $counters[$row->company_id], 3, '0', STR_PAD_LEFT)]);
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->unique(['company_id', 'code']);
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->unsignedSmallInteger('level');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->unique(['company_id', 'name']);
            $table->unique(['company_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grades');

        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'code']);
            $table->dropColumn('code');
        });
    }
};
