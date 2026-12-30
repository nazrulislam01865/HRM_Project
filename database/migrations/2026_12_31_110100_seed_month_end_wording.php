<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/* Registers the wording of the month-end and terminal screens and loads its starter Chinese. */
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
