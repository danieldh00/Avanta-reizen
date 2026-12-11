<?php

use App\Domains\Identity\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The role of a user (one of the fixed roles in App\Domains\Identity\Role). Empty means no rights at all, so a new
 * column never grants anything to existing users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('role')->nullable()->index();
        });

        $roles = implode(', ', array_map(fn (Role $role): string => "'{$role->value}'", Role::cases()));
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_known CHECK (role IS NULL OR role IN ({$roles}))");
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
