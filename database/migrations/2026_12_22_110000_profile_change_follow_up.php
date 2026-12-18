<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profile_change_requests', function (Blueprint $table) {
            // After a rejection: open (the employee must act), appealed (second review asked), then
            // fixed (sent again), kept (employee accepted it), overturned or upheld (second review decided).
            $table->string('follow_up', 20)->nullable()->index();
            $table->text('appeal_note')->nullable();
            $table->timestamp('appealed_at')->nullable();
            $table->text('appeal_reply')->nullable();
            $table->foreignId('appeal_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('appeal_decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('profile_change_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('appeal_decided_by');
            $table->dropColumn(['follow_up', 'appeal_note', 'appealed_at', 'appeal_reply', 'appeal_decided_at']);
        });
    }
};
