<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paymenter keeps no history of its services. One line a day, no names.
        Schema::create('ext_bloxent_insights_days', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('currency_code', 3);
            $table->unsignedInteger('services');
            $table->unsignedInteger('people');
            $table->decimal('monthly', 17, 2);
            $table->unique(['day', 'currency_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_bloxent_insights_days');
    }
};
