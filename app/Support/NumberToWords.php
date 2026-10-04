<?php

namespace App\Support;

/**
 * Standalone English number-to-words conversion for amounts shown on
 * printed documents (e.g. "SIX MILLION, SEVEN HUNDRED THOUSAND NAIRA").
 * No package pulled in for this - it's a small, well-bounded, solved
 * problem not worth an external dependency for.
 */
class NumberToWords
{
    private const ONES = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
        'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const TENS = [
        '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety',
    ];

    private const GROUPS = ['', 'Thousand', 'Million', 'Billion', 'Trillion'];

    /**
     * Convert a plain integer (no currency) into words, e.g. 6700000 -> "Six Million, Seven Hundred Thousand".
     */
    public static function convert(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        $negative = $number < 0;
        $number = abs($number);

        $groups = [];
        while ($number > 0) {
            $groups[] = $number % 1000;
            $number = intdiv($number, 1000);
        }

        $parts = [];
        foreach (array_reverse($groups, true) as $index => $group) {
            if ($group === 0) {
                continue;
            }
            $label = self::GROUPS[$index] ?? '';
            $parts[] = trim(self::convertHundreds($group).($label ? ' '.$label : ''));
        }

        return ($negative ? 'Negative ' : '').implode(', ', $parts);
    }

    /**
     * Convert a monetary amount into words with a currency name, e.g.
     * 6700000.00, 'NGN' -> "Six Million, Seven Hundred Thousand Naira".
     * Falls back to a generic "<code> <amount>" phrasing for currencies
     * other than NGN (major/minor unit names aren't known for them here).
     */
    public static function currency(float $amount, string $currencyCode = 'NGN'): string
    {
        $currencyCode = strtoupper($currencyCode);
        $whole = (int) floor(round($amount, 2));
        $cents = (int) round((round($amount, 2) - $whole) * 100);

        if ($currencyCode !== 'NGN') {
            $words = self::convert($whole);

            return $cents > 0
                ? strtoupper("{$words} {$currencyCode} AND ".self::convert($cents).' CENTS')
                : strtoupper("{$words} {$currencyCode}");
        }

        $words = self::convert($whole).' Naira';
        if ($cents > 0) {
            $words .= ' and '.self::convert($cents).' Kobo';
        }

        return strtoupper($words);
    }

    private static function convertHundreds(int $number): string
    {
        $words = '';

        if ($number >= 100) {
            $words .= self::ONES[intdiv($number, 100)].' Hundred';
            $number %= 100;
            if ($number > 0) {
                $words .= ' and ';
            }
        }

        if ($number >= 20) {
            $words .= self::TENS[intdiv($number, 10)];
            $remainder = $number % 10;
            if ($remainder > 0) {
                $words .= '-'.self::ONES[$remainder];
            }
        } elseif ($number > 0) {
            $words .= self::ONES[$number];
        }

        return $words;
    }
}
