<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/* Registers the fixed wording of every screen (database/translations/screens.php) and loads its starter Chinese. */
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
