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
        Schema::create(Tables::name('blocks'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('article_id');
            $table->string('type', 60)->index(Tables::indexName('blocks', ['type'], 'index'));
            $table->string('slot', 60)->default('default');
            $table->string('key', 100)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->unique(
                ['article_id', 'key'],
                Tables::indexName('blocks', ['article_id', 'key'], 'unique'),
            );
            $table->index(
                ['article_id', 'slot', 'position'],
                Tables::indexName('blocks', ['article_id', 'slot', 'position'], 'index'),
            );

            $table->foreign('article_id', Tables::indexName('blocks', ['article_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('articles'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('blocks'));
    }
};
