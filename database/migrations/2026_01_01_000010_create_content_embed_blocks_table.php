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
        Schema::create(Tables::name('embed_blocks'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('block_id')->unique(Tables::indexName('embed_blocks', ['block_id'], 'unique'));
            $table->string('provider', 100)->index(Tables::indexName('embed_blocks', ['provider'], 'index'));
            $table->string('reference', 500)->nullable();
            $table->json('params')->nullable();
            $table->timestamps();

            $table->foreign('block_id', Tables::indexName('embed_blocks', ['block_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('blocks'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('embed_blocks'));
    }
};
