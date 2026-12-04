<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Minimal existence checks for migrations and their shared helpers; never cache changing schemas. */
class MigrationSchema
{
    public static function hasTable(string $table): bool
    {
        $connection = DB::connection();
        if (!self::isMySql()) {
            return Schema::getFacadeRoot()->hasTable($table);
        }

        return DB::selectOne(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1',
            [$connection->getTablePrefix().$table]
        ) !== null;
    }

    public static function hasColumn(string $table, string $column): bool
    {
        $connection = DB::connection();
        if (!self::isMySql()) {
            return Schema::getFacadeRoot()->hasColumn($table, $column);
        }

        return DB::selectOne(
            'SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1',
            [$connection->getTablePrefix().$table, $column]
        ) !== null;
    }

    public static function hasIndex(string $table, string $index): bool
    {
        if (!self::isMySql()) {
            return Schema::getFacadeRoot()->hasIndex($table, $index);
        }

        return DB::selectOne(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1',
            [DB::connection()->getTablePrefix().$table, $index]
        ) !== null;
    }

    /**
     * Rollback helper: drops the columns with their foreign keys, then the named indexes.
     * Anything already gone is skipped, so an interrupted rollback can be rerun.
     *
     * @param list<string> $columns
     * @param list<string> $indexes
     */
    public static function dropColumns(string $table, array $columns, array $indexes = []): void
    {
        if (!self::hasTable($table)) {
            return;
        }
        $columns = array_values(array_filter($columns, fn (string $column) => self::hasColumn($table, $column)));
        foreach (self::foreignKeys($table, $columns) as $foreignKey) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign($foreignKey));
        }
        foreach ($indexes as $index) {
            self::dropIndex($table, $index);
        }
        if ($columns !== []) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($columns));
        }
    }

    /** MySQL refuses to drop the only index a foreign key uses, so that key first gets its own index. */
    public static function dropIndex(string $table, string $index): void
    {
        if (!self::hasIndex($table, $index)) {
            return;
        }
        if (self::isMySql()) {
            $prefixed = DB::connection()->getTablePrefix().$table;
            $first = DB::selectOne(
                'SELECT column_name AS leading_column FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? AND seq_in_index = 1',
                [$prefixed, $index]
            );
            // Metadata labels can be upper case depending on the server and PDO settings.
            $column = (string) array_change_key_case((array) $first, CASE_LOWER)['leading_column'];
            $usedByForeignKey = DB::selectOne(
                'SELECT 1 FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND referenced_table_name IS NOT NULL LIMIT 1',
                [$prefixed, $column]
            ) !== null;
            $hasOtherIndex = DB::selectOne(
                'SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND seq_in_index = 1 AND index_name <> ? LIMIT 1',
                [$prefixed, $column, $index]
            ) !== null;
            if ($usedByForeignKey && !$hasOtherIndex) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($column));
            }
        }
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($index));
    }

    /** @return list<string|list<string>> What dropForeign needs: the name on MySQL/MariaDB, the columns on SQLite. */
    private static function foreignKeys(string $table, array $columns): array
    {
        if ($columns === []) {
            return [];
        }
        if (self::isMySql()) {
            $rows = DB::select(
                'SELECT DISTINCT constraint_name AS fk_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = ? AND referenced_table_name IS NOT NULL AND column_name IN ('.implode(', ', array_fill(0, count($columns), '?')).')',
                [DB::connection()->getTablePrefix().$table, ...$columns]
            );

            return array_map(fn (object $row): string => (string) array_change_key_case((array) $row, CASE_LOWER)['fk_name'], $rows);
        }

        $keys = [];
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (array_intersect($foreignKey['columns'], $columns) !== []) {
                $keys[] = DB::connection()->getDriverName() === 'sqlite' ? $foreignKey['columns'] : $foreignKey['name'];
            }
        }

        return $keys;
    }

    private static function isMySql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
}
