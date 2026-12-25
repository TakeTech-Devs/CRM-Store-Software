<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HSN code and GST rate of inhouse medicines (MT-MIX included): one code for all of them, chosen
 * on Admin from the HSN list. The GST rate is the rate of that list entry. Prices include the GST.
 */
class InhouseTax
{
    public const DEFAULT_HSN = '30049014';
    public const DEFAULT_GST = 5.0;

    /** @return \Illuminate\Support\Collection the codes Admin has set, oldest first: {applies_from, hsn, gst} */
    private static function history()
    {
        if (!Schema::hasTable('inhouse_hsn')) return collect();

        return DB::table('inhouse_hsn as h')
            ->join('tax_tables as t', 'h.tax_id', '=', 't.id')
            ->orderBy('h.applies_from')
            ->orderBy('h.id')
            ->get(['h.applies_from', 't.hsn', 't.gst']);
    }

    /** Used for bills made now. @return array{hsn: string, gst: float} */
    public static function current(): array
    {
        $row = self::history()->where('applies_from', '<=', now()->toDateString())->last();
        if ($row) return ['hsn' => $row->hsn, 'gst' => (float) $row->gst];

        $entry = DB::table('tax_tables')->where('hsn', self::DEFAULT_HSN)->first();

        return ['hsn' => self::DEFAULT_HSN, 'gst' => $entry ? (float) $entry->gst : self::DEFAULT_GST];
    }

    /** For reports: a function giving the HSN code that applied on a billing date. */
    public static function hsnByDate(): \Closure
    {
        $history = self::history();

        return function (string $date) use ($history): string {
            $date = substr($date, 0, 10);
            $row = $history->where('applies_from', '<=', $date)->last() ?? $history->first();

            return $row->hsn ?? self::DEFAULT_HSN;
        };
    }
}
