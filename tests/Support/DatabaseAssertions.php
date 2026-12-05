<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * @param  array<string, mixed>  $data
 */
function contentDatabaseHas(string $table, array $data): void
{
    expect(DB::table($table)->where($data)->exists())->toBeTrue();
}

/**
 * @param  array<string, mixed>  $data
 */
function contentDatabaseMissing(string $table, array $data): void
{
    expect(DB::table($table)->where($data)->exists())->toBeFalse();
}
