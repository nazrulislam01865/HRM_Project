<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            // The ID document is a National ID card (NID) or a passport.
            $table->string('id_document_type', 20)->nullable()->after('id_document_name');
            $table->string('id_document_number', 50)->nullable()->after('id_document_type');
            // Other files: résumé, proof of address, additional documents. slot => [[path, name, uploaded_at]]
            $table->json('attachments')->nullable()->after('id_document_number');
        });
    }

    public function down(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropColumn(['id_document_type', 'id_document_number', 'attachments']);
        });
    }
};
