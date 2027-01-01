<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A new account waits for approval. Accounts from before the approval step stay usable.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_id', 50)->nullable()->unique()->after('name')->comment('Null: account from before self registration');
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('approval_status', 20)->default('pending')->index()->after('password')->comment('pending, approved or rejected');
            $table->string('account_status', 20)->default('pending')->index()->after('approval_status')->comment('pending, active or inactive');
            $table->foreignId('approved_by')->nullable()->after('account_status')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->foreignId('rejected_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('rejected_by');
        });

        DB::table('users')->update(['approval_status' => 'approved', 'account_status' => 'active', 'updated_at' => DB::raw('updated_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropUnique(['employee_id']);
            $table->dropIndex(['approval_status']);
            $table->dropIndex(['account_status']);
            $table->dropColumn(['employee_id', 'phone', 'approval_status', 'account_status', 'approved_at', 'rejected_at']);
        });
    }
};
