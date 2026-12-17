<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** States a nursery sells or ships to when it limits them, e.g. "CT MA NJ NY PA VT". */
    public function up(): void
    {
        Schema::table('nurseries', function (Blueprint $table) {
            $table->string('sells_to', 200)->nullable()->after('sells_out_of_state');
        });
    }

    public function down(): void
    {
        Schema::table('nurseries', function (Blueprint $table) {
            $table->dropColumn('sells_to');
        });
    }
};
