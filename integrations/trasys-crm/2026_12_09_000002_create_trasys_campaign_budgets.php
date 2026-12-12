<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('trasys_campaign_budgets', static function (Blueprint $table): void {
            $table->string('campaign_code', 32)->primary();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('budget_cents');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trasys_campaign_budgets');
    }
};
