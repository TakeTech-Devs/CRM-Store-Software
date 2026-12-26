<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * The next number for a stock transfer, write-off or credit note.
 *
 * A count of this PC's records starts again from 001 when its database is reset or replaced, and
 * Admin refuses a number it already holds for another record. So the next number is one above the
 * highest that either this PC or Admin has. Without a connection to Admin only this PC can be asked.
 */
class DocumentNumber
{
    public static function next(string $table, string $column, string $prefix): string
    {
        $highest = max(
            self::highest(DB::connection(), $table, $column, $prefix),
            self::highestOnAdmin($table, $column, $prefix),
        );

        return $prefix . str_pad($highest + 1, 3, '0', STR_PAD_LEFT);
    }

    private static function highest(Connection $db, string $table, string $column, string $prefix): int
    {
        return (int) $db->table($table)
            ->where($column, 'like', $prefix . '%')
            ->pluck($column)
            ->map(fn ($number) => (int) substr($number, strlen($prefix)))
            ->max();
    }

    private static function highestOnAdmin(string $table, string $column, string $prefix): int
    {
        try {
            // Staff are waiting to save, so give up quickly when there is no connection. A database
            // timeout alone doesn't do that: Laravel tries to connect several times over.
            $admin = config('database.connections.remote_mysql');
            $socket = @fsockopen($admin['host'], (int) $admin['port'], $errorCode, $errorText, 3);
            if (!$socket) {
                throw new \RuntimeException($errorText);
            }
            fclose($socket);

            return self::highest(DB::connection('remote_mysql'), $table, $column, $prefix);
        } catch (\Throwable $e) {
            \Log::warning("Next {$column}: Admin not reached, using this PC's records only. " . $e->getMessage());

            return 0;
        }
    }
}
