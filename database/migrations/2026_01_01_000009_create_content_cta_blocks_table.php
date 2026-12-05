<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Studeo\Content\Support\Tables;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Tables::name('cta_blocks'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('block_id')->unique(Tables::indexName('cta_blocks', ['block_id'], 'unique'));
            $table->string('label', 255);
            $table->string('url', 2048);
            $table->string('target', 30)->nullable();
            $table->string('variant', 100)->nullable();
            $table->string('icon', 100)->nullable();
            $table->timestamps();

            $table->foreign('block_id', Tables::indexName('cta_blocks', ['block_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('blocks'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('cta_blocks'));
    }
};
