<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The same plant in two pack sizes ("$25 for 10" and "$60 for 100") is two
 * listings, so bundle_size joins the natural key. The new index is added
 * before the old one is dropped: both start with nursery_id, which the
 * foreign key needs an index on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->unique(['nursery_id', 'season', 'raw_name', 'stock_type', 'size_or_age', 'bundle_size'], 'offerings_natural_key_v2');
        });
        Schema::table('offerings', function (Blueprint $table) {
            $table->dropUnique('offerings_natural_key');
        });
    }

    public function down(): void
    {
        // The old key can't hold two pack sizes of one plant. Offerings are
        // rebuilt from data/offerings by import:offerings, so clear them.
        DB::table('offerings')->delete();
        Schema::table('offerings', function (Blueprint $table) {
            $table->unique(['nursery_id', 'season', 'raw_name', 'stock_type', 'size_or_age'], 'offerings_natural_key');
        });
        Schema::table('offerings', function (Blueprint $table) {
            $table->dropUnique('offerings_natural_key_v2');
        });
    }
};
