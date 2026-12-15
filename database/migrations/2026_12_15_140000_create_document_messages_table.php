<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The conversation between an employee and HR about one assigned document.
        Schema::create('document_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author'); // employee | hr
            $table->string('kind');   // clarification | decline | reply | revised | withdrawn
            $table->text('body');
            $table->timestamps();
        });

        Schema::table('employee_documents', function (Blueprint $table) {
            $table->string('response_type')->nullable()->after('declined_at'); // clarification | decline
        });
    }

    public function down(): void
    {
        Schema::table('employee_documents', fn (Blueprint $table) => $table->dropColumn('response_type'));
        Schema::dropIfExists('document_messages');
    }
};
