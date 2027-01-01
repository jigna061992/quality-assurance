<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shows the role next to the user. Access is still decided by model_has_roles; the User model
     * keeps this copy up to date.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->nullable()->after('employee_id')->comment('Copy of the assigned role, for display only');
        });

        DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_type', 'App\Models\User')
            ->orderBy('roles.id')
            ->get(['model_id', 'name'])
            ->groupBy('model_id')
            ->each(fn ($roles, $userId) => DB::table('users')->where('id', $userId)->update(['role' => $roles->pluck('name')->join(', '), 'updated_at' => DB::raw('updated_at')]));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
