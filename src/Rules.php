<?php

declare(strict_types=1);

namespace Capibr\Ie;

/**
 * How each state writes its IE: the accepted digit counts, the fixed leading digits
 * (empty when there are none) and the check-digit test.
 *
 * {@see Ie} checks the length, the prefix and that the digits are not all the same
 * before it calls {@see check()}, so the tests here receive only digits of an
 * accepted length. They also receive the raw input, which São Paulo needs to tell a
 * rural producer (`P` in front) from a commercial IE.
 *
 * @internal
 */
final class Rules
{
    /** @var array<int, array{list<int>, string}> */
    private const SHAPES = [
        StateEnum::RO->value => [[9, 14], ''],
        StateEnum::AC->value => [[13], '01'],
        StateEnum::AM->value => [[9], '04'],
        StateEnum::RR->value => [[9], ''],
        StateEnum::PA->value => [[9], '15'],
        StateEnum::AP->value => [[9], '03'],
        StateEnum::TO->value => [[9, 11], ''],
        StateEnum::MA->value => [[9], '12'],
        StateEnum::PI->value => [[9], ''],
        StateEnum::CE->value => [[9], ''],
        StateEnum::RN->value => [[9, 10], '20'],
        StateEnum::PB->value => [[9], ''],
        StateEnum::PE->value => [[9, 14], ''],
        StateEnum::AL->value => [[9], '24'],
        StateEnum::SE->value => [[9], ''],
        StateEnum::BA->value => [[8, 9], ''],
        StateEnum::MG->value => [[13], ''],
        StateEnum::ES->value => [[9], ''],
        StateEnum::RJ->value => [[8], ''],
        StateEnum::SP->value => [[12], ''],
        StateEnum::PR->value => [[10], ''],
        StateEnum::SC->value => [[9], ''],
        StateEnum::RS->value => [[10], ''],
        StateEnum::MS->value => [[9], '28'],
        StateEnum::MT->value => [[11], ''],
        StateEnum::GO->value => [[9], ''],
        StateEnum::DF->value => [[13], '07'],
    ];

    /**
     * MG, first check digit: weights 1 and 2 alternating over the first 11 digits after a
     * 0 is inserted after the third, so they fall 1, 2, 1, then 1, 2, 1, 2, ...
     *
     * @var list<int>
     */
    private const MG_WEIGHTS = [1, 2, 1, 1, 2, 1, 2, 1, 2, 1, 2];

    /** @var list<int> PE, 14-digit format (old CACEPE): weights 1 to 9 from the right, starting at 2. */
    private const PE_OLD_WEIGHTS = [5, 4, 3, 2, 1, 9, 8, 7, 6, 5, 4, 3, 2];

    /** @var list<int> RR: the weighted sum module 9. */
    private const RR_WEIGHTS = [1, 2, 3, 4, 5, 6, 7, 8];

    /** @var list<int> SP, first check digit. */
    private const SP_WEIGHTS = [1, 3, 4, 5, 6, 7, 8, 10];

    /**
     * The digit counts the state accepts.
     *
     * @return list<int>
     */
    public static function lengths(StateEnum $uf): array
    {
        return self::SHAPES[$uf->value][0];
    }

    /** The fixed leading digits of the state's IE, or '' when there are none. */
    public static function prefix(StateEnum $uf): string
    {
        return self::SHAPES[$uf->value][1];
    }

    /** True when the check digits of $digits are right for the state. */
    public static function check(StateEnum $uf, string $digits, string $raw): bool
    {
        return match ($uf) {
            StateEnum::AC, StateEnum::DF => self::acDf($digits),
            StateEnum::AL => self::al($digits),
            StateEnum::AP => self::ap($digits),
            StateEnum::BA => self::ba($digits),
            StateEnum::GO => self::go($digits),
            StateEnum::MG => self::mg($digits),
            StateEnum::MT => self::lastMod11($digits, self::cyclic(10, 9)),
            StateEnum::PE => self::pe($digits),
            StateEnum::PR => self::pr($digits),
            StateEnum::RJ => self::lastMod11($digits, self::cyclic(7, 7)),
            StateEnum::RO => self::ro($digits),
            StateEnum::RR => self::endsWith($digits, self::weightedSum($digits, self::RR_WEIGHTS) % 9),
            // RS: module 11 over the first 9 digits, weights 2, 9, 8, 7, 6, 5, 4, 3, 2.
            StateEnum::RS => self::lastMod11($digits, self::cyclic(9, 9)),
            StateEnum::SP => self::sp($digits, $raw),
            StateEnum::TO => self::to($digits),
            default => self::singleMod11($digits),
        };
    }

    /**
     * Sum of each leading digit of $digits times its weight (one weight per digit).
     *
     * @param list<int> $weights
     */
    private static function weightedSum(string $digits, array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $weight) {
            $sum += intval($digits[$i]) * $weight;
        }

        return $sum;
    }

    /**
     * Like {@see weightedSum()}, but adds the digits of each product (12 counts as 1 + 2): MG.
     *
     * @param list<int> $weights
     */
    private static function weightedDigitSum(string $digits, array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $weight) {
            $product = intval($digits[$i]) * $weight;
            $sum += intdiv($product, 10) + $product % 10;
        }

        return $sum;
    }

    /**
     * Weights $count + 1 down to 2, one per digit (8 digits: 9, 8, 7, 6, 5, 4, 3, 2).
     *
     * @return list<int>
     */
    private static function descending(int $count): array
    {
        return range($count + 1, 2);
    }

    /**
     * Weights 2 up to $max read from the right and starting over at 2, one per digit
     * (11 digits up to 9: 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2).
     *
     * @return list<int>
     */
    private static function cyclic(int $count, int $max): array
    {
        $weights = [];
        for ($i = $count - 1; $i >= 0; $i--) {
            $weights[] = 2 + $i % ($max - 1);
        }

        return $weights;
    }

    /** Module 11: a remainder of 0 or 1 gives 0, any other gives 11 minus the remainder. */
    private static function mod11(int $sum): int
    {
        $rest = $sum % 11;

        return $rest < 2 ? 0 : 11 - $rest;
    }

    /** 11 minus the remainder by 11, dropping the ten (10 gives 0, 11 gives 1). */
    private static function mod11DropTen(int $sum): int
    {
        return (11 - $sum % 11) % 10;
    }

    /** Module 10: 10 minus the remainder, and 0 when the remainder is 0. */
    private static function mod10(int $sum): int
    {
        return (10 - $sum % 10) % 10;
    }

    /** True when $digits ends with the given check digits, in order. */
    private static function endsWith(string $digits, int ...$checkDigits): bool
    {
        return str_ends_with($digits, implode('', $checkDigits));
    }

    /**
     * One module 11 check digit at the end, over the digits before it with the given weights.
     *
     * @param list<int> $weights
     */
    private static function lastMod11(string $digits, array $weights): bool
    {
        return self::endsWith($digits, self::mod11(self::weightedSum($digits, $weights)));
    }

    /** One module 11 check digit at the end, weights descending to 2. */
    private static function singleMod11(string $digits): bool
    {
        return self::lastMod11($digits, self::descending(strlen($digits) - 1));
    }

    /** AC and DF: two module 11 check digits, weights 2 to 9 from the right. */
    private static function acDf(string $digits): bool
    {
        return self::endsWith(
            $digits,
            self::mod11(self::weightedSum($digits, self::cyclic(11, 9))),
            self::mod11(self::weightedSum($digits, self::cyclic(12, 9))),
        );
    }

    /** AL: the weighted sum times 10, module 11, where 10 gives 0. */
    private static function al(string $digits): bool
    {
        return self::endsWith($digits, self::weightedSum($digits, self::descending(8)) * 10 % 11 % 10);
    }

    /**
     * AP: module 11 with two constants that depend on the range of the first 8 digits.
     * 03000001 to 03017000 adds 5 to the sum; 03017001 to 03019022 adds 9 and turns a
     * result of 11 into 1. Elsewhere nothing is added and 11 gives 0.
     */
    private static function ap(string $digits): bool
    {
        $base = substr($digits, 0, 8);
        $first = $base >= '03000001' && $base <= '03017000';
        $second = $base >= '03017001' && $base <= '03019022';
        $dv = 11 - (self::weightedSum($digits, self::descending(8)) + ($first ? 5 : ($second ? 9 : 0))) % 11;

        return self::endsWith($digits, $dv === 11 ? intval($second) : $dv % 10);
    }

    /**
     * BA: 8 or 9 digits, two check digits; the second one is computed first and the first
     * one over the body plus the second. The first digit (8-digit IE) or the second (9-digit
     * IE) picks the module: 6, 7 or 9 is module 11, anything else module 10. Source:
     * SINTEGRA, roteiro de crítica da IE da Bahia.
     */
    private static function ba(string $digits): bool
    {
        $length = strlen($digits);
        $useMod11 = str_contains('679', $digits[$length - 8]);
        $check = static fn (string $value, array $weights): int => $useMod11
            ? self::mod11(self::weightedSum($value, $weights))
            : self::mod10(self::weightedSum($value, $weights));
        $dv2 = $check($digits, self::descending($length - 2));
        $dv1 = $check(substr($digits, 0, $length - 2) . $dv2, self::descending($length - 1));

        return self::endsWith($digits, $dv1, $dv2);
    }

    /**
     * GO: module 11, except that a remainder of 1 gives 1 when the first 8 digits fall in
     * 10103105 to 10119997.
     */
    private static function go(string $digits): bool
    {
        $sum = self::weightedSum($digits, self::descending(8));
        $base = substr($digits, 0, 8);
        $special = $sum % 11 === 1 && $base >= '10103105' && $base <= '10119997';

        return self::endsWith($digits, $special ? 1 : self::mod11($sum));
    }

    /**
     * MG: the first check digit is module 10 over the digits of the products (see
     * {@see self::MG_WEIGHTS}); the second is module 11 over the first 12 digits, weights
     * 2 to 11 from the right.
     */
    private static function mg(string $digits): bool
    {
        return self::endsWith(
            $digits,
            self::mod10(self::weightedDigitSum($digits, self::MG_WEIGHTS)),
            self::mod11(self::weightedSum($digits, self::cyclic(12, 11))),
        );
    }

    /**
     * PE: 9 digits (eFisco) with two module 11 check digits, or the old 14 digits with one,
     * where a result above 9 drops the ten. Source: SINTEGRA, roteiro de crítica da IE de
     * Pernambuco.
     */
    private static function pe(string $digits): bool
    {
        if (strlen($digits) === 14) {
            return self::endsWith($digits, self::mod11DropTen(self::weightedSum($digits, self::PE_OLD_WEIGHTS)));
        }

        return self::endsWith(
            $digits,
            self::mod11(self::weightedSum($digits, self::descending(7))),
            self::mod11(self::weightedSum($digits, self::descending(8))),
        );
    }

    /** PR: two module 11 check digits, weights 2 to 7 from the right. */
    private static function pr(string $digits): bool
    {
        return self::endsWith(
            $digits,
            self::mod11(self::weightedSum($digits, self::cyclic(8, 7))),
            self::mod11(self::weightedSum($digits, self::cyclic(9, 7))),
        );
    }

    /**
     * RO: 14 digits with one module 11 check digit, or the old 9 digits, where the check
     * digit covers only digits 4 to 8 and a result of 10 or 11 drops the ten.
     */
    private static function ro(string $digits): bool
    {
        if (strlen($digits) === 14) {
            return self::lastMod11($digits, self::cyclic(13, 9));
        }

        return self::endsWith($digits, self::mod11DropTen(self::weightedSum(substr($digits, 3), self::descending(5))));
    }

    /** SP: the remainder of the sum by 11 is the check digit, and 10 gives 0. */
    private static function spDigit(int $sum): int
    {
        return $sum % 11 % 10;
    }

    /**
     * SP: 12 digits. The ninth is a check digit over the first 8; a commercial IE has a
     * second one at the end, over the first 11. A rural producer's IE starts with `P` and
     * has only the first.
     */
    private static function sp(string $digits, string $raw): bool
    {
        $first = $digits[8] === (string) self::spDigit(self::weightedSum($digits, self::SP_WEIGHTS));
        if (str_starts_with(strtoupper(trim($raw)), 'P')) {
            return $first;
        }

        return $first && self::endsWith($digits, self::spDigit(self::weightedSum($digits, self::cyclic(11, 10))));
    }

    /**
     * TO: 9 digits with one module 11 check digit, or 11 digits whose third and fourth are
     * a type code (01, 02, 03 or 99) left out of the calculation.
     */
    private static function to(string $digits): bool
    {
        if (strlen($digits) === 9) {
            return self::singleMod11($digits);
        }

        return in_array(substr($digits, 2, 2), ['01', '02', '03', '99'], true)
            && self::lastMod11(substr($digits, 0, 2) . substr($digits, 4), self::descending(8));
    }
}
