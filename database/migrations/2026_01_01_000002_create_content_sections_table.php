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
        Schema::create(Tables::name('sections'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->string('key', 100)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('eyebrow', 255)->nullable();
            $table->string('heading', 255)->nullable();
            $table->text('subheading')->nullable();
            $table->string('icon', 100)->nullable();
            $table->string('variant', 100)->nullable();
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->unique(
                ['document_id', 'key'],
                Tables::indexName('sections', ['document_id', 'key'], 'unique'),
            );
            $table->index(
                ['document_id', 'position'],
                Tables::indexName('sections', ['document_id', 'position'], 'index'),
            );

            $table->foreign('document_id', Tables::indexName('sections', ['document_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('documents'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('sections'));
    }
};
