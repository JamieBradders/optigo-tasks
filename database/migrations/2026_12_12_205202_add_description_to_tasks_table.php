<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The description is Markdown (ADR 0002). A medium text column holds the longest description allowed, even when
     * every character takes four bytes.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->mediumText('description')->nullable()->after('title');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
