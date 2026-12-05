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
        Schema::create(Tables::name('image_blocks'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('block_id')->unique(Tables::indexName('image_blocks', ['block_id'], 'unique'));
            $table->string('media_ref', 255)->nullable()->index(Tables::indexName('image_blocks', ['media_ref'], 'index'));
            $table->string('media_preset', 100)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('alt_text', 500)->default('');
            $table->text('caption')->nullable();
            $table->string('link_url', 2048)->nullable();
            $table->decimal('focal_x', 5, 2)->nullable();
            $table->decimal('focal_y', 5, 2)->nullable();
            $table->string('frame', 100)->nullable();
            $table->boolean('lightbox')->default(false);
            $table->timestamps();

            $table->foreign('block_id', Tables::indexName('image_blocks', ['block_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('blocks'))
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('image_blocks'));
    }
};
