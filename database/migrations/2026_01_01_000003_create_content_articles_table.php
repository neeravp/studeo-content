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
        Schema::create(Tables::name('articles'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('section_id');
            $table->string('key', 100)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('layout', 100)->default('default');
            $table->string('variant', 100)->nullable();
            $table->string('eyebrow', 255)->nullable();
            $table->string('heading', 255)->nullable();
            $table->text('subheading')->nullable();
            $table->string('icon', 100)->nullable();
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->unique(
                ['section_id', 'key'],
                Tables::indexName('articles', ['section_id', 'key'], 'unique'),
            );
            $table->index(
                ['section_id', 'position'],
                Tables::indexName('articles', ['section_id', 'position'], 'index'),
            );

            $table->foreign('section_id', Tables::indexName('articles', ['section_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('sections'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('articles'));
    }
};
