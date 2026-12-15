<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_documents', function (Blueprint $table) {
            $table->timestamp('viewed_at')->nullable()->after('assigned_at'); // first opened by the employee ("NEW" until then)
            $table->string('signature_method')->nullable()->after('signature_name'); // typed | upload | acknowledged
            $table->string('signature_path')->nullable()->after('signature_method');
            $table->text('employee_comment')->nullable()->after('signature_path');
            $table->timestamp('declined_at')->nullable()->after('employee_comment'); // employee asked for clarification
        });

        Schema::table('document_categories', function (Blueprint $table) {
            // onboarding | career: groups the employee's HR Documents tab filters
            $table->string('stage')->default('onboarding')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('employee_documents', function (Blueprint $table) {
            $table->dropColumn(['viewed_at', 'signature_method', 'signature_path', 'employee_comment', 'declined_at']);
        });
        Schema::table('document_categories', function (Blueprint $table) {
            $table->dropColumn('stage');
        });
    }
};
