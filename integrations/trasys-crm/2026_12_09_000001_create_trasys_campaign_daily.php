<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('trasys_campaign_daily', static function (Blueprint $table): void {
            $table->string('campaign_code', 32);
            $table->date('day');
            $table->unsignedBigInteger('impressions');
            $table->unsignedBigInteger('clicks');
            $table->unsignedBigInteger('spend_cents');
            $table->timestamp('imported_at');
            $table->primary(['campaign_code', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trasys_campaign_daily');
    }
};
