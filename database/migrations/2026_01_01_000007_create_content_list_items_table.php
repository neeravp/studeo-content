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
        Schema::create(Tables::name('list_items'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('list_block_id');
            $table->unsignedBigInteger('parent_id')->nullable()->index(Tables::indexName('list_items', ['parent_id'], 'index'));
            $table->unsignedInteger('position')->default(0);
            $table->string('label', 255)->nullable();
            $table->text('body')->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('icon', 100)->nullable();
            $table->timestamps();

            $table->index(
                ['list_block_id', 'parent_id', 'position'],
                Tables::indexName('list_items', ['list_block_id', 'parent_id', 'position'], 'index'),
            );

            $table->foreign('list_block_id', Tables::indexName('list_items', ['list_block_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('list_blocks'))
                ->cascadeOnDelete();

            $table->foreign('parent_id', Tables::indexName('list_items', ['parent_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('list_items'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('list_items'));
    }
};
