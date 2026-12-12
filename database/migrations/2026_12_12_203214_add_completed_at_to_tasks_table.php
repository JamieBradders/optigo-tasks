<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Tasks already in Done are taken to have been completed when they were last changed, the closest record there is.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('creator_id');
        });

        DB::table('tasks')->where('status', 'done')->update(['completed_at' => DB::raw('updated_at')]);
    }

    /**
     * Reverse the migrations. Completion times are lost, including any recorded after this migration ran, and cannot be restored by
     * running it again.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }
};
