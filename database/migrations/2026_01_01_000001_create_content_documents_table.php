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
        Schema::create(Tables::name('documents'), function (Blueprint $table): void {
            $table->id();
            $table->string('documentable_type', 100);
            $table->string('documentable_id', 64);
            $table->string('state', 30)->default('published')->index(Tables::indexName('documents', ['state'], 'index'));
            $table->string('blueprint_key', 120)->nullable()->index(Tables::indexName('documents', ['blueprint_key'], 'index'));
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['documentable_type', 'documentable_id', 'state'],
                Tables::indexName('documents', ['documentable_type', 'documentable_id', 'state'], 'unique'),
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('documents'));
    }
};
