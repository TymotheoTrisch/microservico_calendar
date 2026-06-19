<?php

namespace App\Application\Admin\Support;

use Illuminate\Support\Facades\Schema;

final class AdminSchemaInspector
{
    /** @var array<string, bool> */
    private array $tables = [];

    /** @var array<string, bool> */
    private array $columns = [];

    public function hasTable(string $table): bool
    {
        if (! array_key_exists($table, $this->tables)) {
            try {
                $this->tables[$table] = Schema::hasTable($table);
            } catch (\Throwable) {
                $this->tables[$table] = false;
            }
        }

        return $this->tables[$table];
    }

    public function hasColumn(string $table, string $column): bool
    {
        $key = "{$table}.{$column}";

        if (! array_key_exists($key, $this->columns)) {
            try {
                $this->columns[$key] = Schema::hasColumn($table, $column);
            } catch (\Throwable) {
                $this->columns[$key] = false;
            }
        }

        return $this->columns[$key];
    }
}
