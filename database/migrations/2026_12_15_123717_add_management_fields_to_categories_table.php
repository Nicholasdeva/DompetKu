<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::table('categories')->whereNull('user_id')->orWhereNull('name')->orWhereNull('type')->exists()) {
            throw new RuntimeException('Existing categories need an owner, name, and type before this migration can run.');
        }

        Schema::table('categories', function (Blueprint $table): void {
            $table->string('icon', 40)->nullable();
            $table->string('color', 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('user_id')->nullable(false)->change();
            $table->string('name')->nullable(false)->change();
            $table->string('type', 10)->nullable(false)->change();
            $table->unique(['user_id', 'type', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'type', 'name']);
            $table->dropColumn(['icon', 'color', 'is_active']);
            $table->foreignId('user_id')->nullable()->change();
            $table->string('name')->nullable()->change();
            $table->string('type', 10)->nullable()->change();
        });
    }
};
