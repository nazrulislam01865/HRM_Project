<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * HRMS speaks English (the source) and Simplified Chinese. Chinese is added here
 * so it works right after deploying; each user picks their language in the header.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 10)->nullable()->after('email');
        });

        if (! DB::table('languages')->where('code', 'zh-CN')->exists()) {
            $columns = Schema::getColumnListing('languages');
            $row = [
                'code' => 'zh-CN', 'name' => 'Chinese (Simplified)', 'native_name' => '简体中文', 'direction' => 'ltr',
                'is_default' => false, 'is_active' => true, 'auto_translate' => true, 'is_public' => true, 'sort_order' => 20,
                'slug' => 'zh-cn', 'script' => 'Hans', 'html_lang' => 'zh-Hans', 'digits' => 'latn', 'short_label' => '中文',
                'prompt_name' => 'Simplified Chinese (Mainland China)',
                'created_at' => now(), 'updated_at' => now(),
            ];
            DB::table('languages')->insert(array_intersect_key($row, array_flip($columns)));
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('locale'));
    }
};
