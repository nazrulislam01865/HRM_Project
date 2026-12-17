<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Page footer of a document: what is printed on the left, in the centre and on the right
 * (text with {{variables}}, plus {{page}} / {{pages}}). The template keeps the design; each
 * assignment keeps the footer as filled in for that employee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_documents', fn (Blueprint $table) => $table->json('footer')->nullable());
        Schema::table('employee_documents', fn (Blueprint $table) => $table->json('footer')->nullable());
    }

    public function down(): void
    {
        Schema::table('hr_documents', fn (Blueprint $table) => $table->dropColumn('footer'));
        Schema::table('employee_documents', fn (Blueprint $table) => $table->dropColumn('footer'));
    }
};
