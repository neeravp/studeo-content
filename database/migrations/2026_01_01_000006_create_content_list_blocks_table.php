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
        Schema::create(Tables::name('list_blocks'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('block_id')->unique(Tables::indexName('list_blocks', ['block_id'], 'unique'));
            $table->string('title', 255)->nullable();
            $table->text('intro')->nullable();
            $table->text('outro')->nullable();
            $table->string('variant', 60)->default('bullet');
            $table->timestamps();

            $table->foreign('block_id', Tables::indexName('list_blocks', ['block_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('blocks'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('list_blocks'));
    }
};
