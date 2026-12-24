<?php

namespace App\Support;

/**
 * MT-MIX is billed without a medicine behind it, so its bill lines link to neither a product nor
 * an inhouse product. They are named by their order on the bill: MT-MIX 1 (VE), MT-MIX 2 (D) ...
 */
class MtMix
{
    public const BRAND = 'Inhouse MT-MIX';
    public const CATEGORY = 'Mother Tincture';

    public static function isLine($line): bool
    {
        return empty($line->productId) && empty($line->inhouse_product_id);
    }

    /** Names the MT-MIX lines among the lines of ONE bill. Returns the lines in entry order. */
    public static function nameLines($lines)
    {
        $number = 0;

        return collect($lines)->sortBy('id')->values()->map(function ($line) use (&$number) {
            if (self::isLine($line)) {
                $number++;
                $line->product_name = "MT-MIX {$number}" . ($line->subCategory ? " ({$line->subCategory})" : '');
                $line->brand_name = self::BRAND;
            }

            return $line;
        });
    }
}
