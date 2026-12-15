<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_documents', function (Blueprint $table) {
            // draft templates cannot be assigned until published
            $table->string('status')->default('active')->after('version');
            // true once the text was written in the rich editor (stored as cleaned HTML)
            $table->boolean('is_html')->default(false)->after('content');
            $table->string('attachment_path')->nullable()->after('file_name');
            $table->string('attachment_name')->nullable()->after('attachment_path');
        });

        Schema::table('employee_documents', function (Blueprint $table) {
            $table->string('status')->default('sent')->after('version'); // draft | sent | revoked
            $table->boolean('is_html')->default(false)->after('content');
            $table->json('values')->nullable()->after('is_html');
            $table->boolean('requires_signature')->default(true)->after('values');
            $table->date('due_at')->nullable()->after('assigned_at');
            $table->boolean('remind_before_due')->default(false)->after('due_at');
            $table->timestamp('reminded_at')->nullable()->after('remind_before_due');
            $table->foreignId('assigned_by')->nullable()->after('reminded_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropColumn(['status', 'is_html', 'values', 'requires_signature', 'due_at', 'remind_before_due', 'reminded_at']);
        });
        Schema::table('hr_documents', function (Blueprint $table) {
            $table->dropColumn(['status', 'is_html', 'attachment_path', 'attachment_name']);
        });
    }
};
