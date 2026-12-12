<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('trasys_funnel_intake', static function (Blueprint $table): void {
            $table->uuid('external_id')->primary();
            $table->char('checksum', 64);
            $table->string('campaign_code', 32)->nullable()->index();
            $table->longText('payload');
            $table->unsignedInteger('lead_id')->nullable()->unique();
            $table->dateTime('source_created_at')->index();
            $table->timestamp('received_at');
            $table->foreign('lead_id')->references('id')->on('leads')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trasys_funnel_intake');
    }
};
