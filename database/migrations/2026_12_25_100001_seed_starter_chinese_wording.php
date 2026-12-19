<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/* The hand-written Chinese for the menus, top bar and progress strip, so Chinese works right after deploying. */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('hrm:translations-seed');
    }

    public function down(): void
    {
        // Translations stay; they are managed in Translations.
    }
};
