<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Archiving hides an employee from everyday lists and blocks their login, without losing anything. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->index();
            // Whether archiving switched the login off, so restoring only switches back on what it switched off.
            $table->boolean('archived_login')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['archived_at', 'archived_login']);
        });
    }
};
