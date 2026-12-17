<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daily totals only: no visitor, IP address or cookie is ever stored.
     * kind: page (path), referrer (other site's host), search (normalized
     * term), search_empty (a term that found nothing).
     */
    public function up(): void
    {
        Schema::create('visit_counts', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('kind', 20);
            $table->string('value', 191);
            $table->unsignedInteger('count')->default(0);
            $table->unique(['day', 'kind', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_counts');
    }
};
