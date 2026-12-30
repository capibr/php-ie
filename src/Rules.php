<?php

declare(strict_types=1);

namespace Capibr\Ie;

/**
 * Como cada estado escreve sua IE: as quantidades de dígitos aceitas, os dígitos iniciais
 * fixos (vazio quando não há) e o teste dos dígitos verificadores.
 *
 * {@see Ie} verifica o tamanho, o prefixo e que os dígitos não são todos iguais antes de
 * chamar {@see check()}, então os testes daqui só recebem dígitos de um tamanho aceito.
 * Eles também recebem a entrada bruta, que São Paulo usa para distinguir um produtor rural
 * (`P` na frente) de uma IE comercial.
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
     * MG, primeiro dígito verificador: pesos 1 e 2 alternados sobre os 11 primeiros dígitos
     * depois de inserido um 0 após o terceiro, então ficam 1, 2, 1, depois 1, 2, 1, 2, ...
     *
     * @var list<int>
     */
    private const MG_WEIGHTS = [1, 2, 1, 1, 2, 1, 2, 1, 2, 1, 2];

    /** @var list<int> PE, 14 dígitos (antigo CACEPE): pesos 2 a 9 e depois 1, da direita, em ciclo. */
    private const PE_OLD_WEIGHTS = [5, 4, 3, 2, 1, 9, 8, 7, 6, 5, 4, 3, 2];

    /** @var list<int> RR: a soma ponderada módulo 9. */
    private const RR_WEIGHTS = [1, 2, 3, 4, 5, 6, 7, 8];

    /** @var list<int> SP, primeiro dígito verificador. */
    private const SP_WEIGHTS = [1, 3, 4, 5, 6, 7, 8, 10];

    /**
     * As quantidades de dígitos que o estado aceita.
     *
     * @return list<int>
     */
    public static function lengths(StateEnum $uf): array
    {
        return self::SHAPES[$uf->value][0];
    }

    /** Os dígitos iniciais fixos da IE do estado, ou '' quando não há. */
    public static function prefix(StateEnum $uf): string
    {
        return self::SHAPES[$uf->value][1];
    }

    /** True quando os dígitos verificadores de $digits estão certos para o estado. */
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
            // RS: módulo 11 sobre os 9 primeiros dígitos, pesos 2, 9, 8, 7, 6, 5, 4, 3, 2.
            StateEnum::RS => self::lastMod11($digits, self::cyclic(9, 9)),
            StateEnum::SP => self::sp($digits, $raw),
            StateEnum::TO => self::to($digits),
            default => self::singleMod11($digits),
        };
    }

    /**
     * Soma de cada dígito inicial de $digits vezes seu peso (um peso por dígito).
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
     * Como {@see weightedSum()}, mas soma os algarismos de cada produto (12 conta como 1 + 2): MG.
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
     * Pesos de $count + 1 até 2, um por dígito (8 dígitos: 9, 8, 7, 6, 5, 4, 3, 2).
     *
     * @return list<int>
     */
    private static function descending(int $count): array
    {
        return range($count + 1, 2);
    }

    /**
     * Pesos de 2 até $max lidos da direita, recomeçando em 2, um por dígito
     * (11 dígitos até 9: 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2).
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

    /** Módulo 11: resto 0 ou 1 dá 0; qualquer outro dá 11 menos o resto. */
    private static function mod11(int $sum): int
    {
        $rest = $sum % 11;

        return $rest < 2 ? 0 : 11 - $rest;
    }

    /** 11 menos o resto por 11, descartando a dezena (10 dá 0, 11 dá 1). */
    private static function mod11DropTen(int $sum): int
    {
        return (11 - $sum % 11) % 10;
    }

    /** Módulo 10: 10 menos o resto, e 0 quando o resto é 0. */
    private static function mod10(int $sum): int
    {
        return (10 - $sum % 10) % 10;
    }

    /** True quando $digits termina com os dígitos verificadores informados, na ordem. */
    private static function endsWith(string $digits, int ...$checkDigits): bool
    {
        return str_ends_with($digits, implode('', $checkDigits));
    }

    /**
     * Um dígito verificador de módulo 11 no fim, sobre os dígitos anteriores com os pesos informados.
     *
     * @param list<int> $weights
     */
    private static function lastMod11(string $digits, array $weights): bool
    {
        return self::endsWith($digits, self::mod11(self::weightedSum($digits, $weights)));
    }

    /** Um dígito verificador de módulo 11 no fim, com pesos decrescentes até 2. */
    private static function singleMod11(string $digits): bool
    {
        return self::lastMod11($digits, self::descending(strlen($digits) - 1));
    }

    /** AC e DF: dois dígitos verificadores de módulo 11, pesos 2 a 9 da direita. */
    private static function acDf(string $digits): bool
    {
        return self::endsWith(
            $digits,
            self::mod11(self::weightedSum($digits, self::cyclic(11, 9))),
            self::mod11(self::weightedSum($digits, self::cyclic(12, 9))),
        );
    }

    /** AL: a soma ponderada vezes 10, módulo 11, em que 10 dá 0. */
    private static function al(string $digits): bool
    {
        return self::endsWith($digits, self::weightedSum($digits, self::descending(8)) * 10 % 11 % 10);
    }

    /**
     * AP: módulo 11 com duas constantes que dependem da faixa dos 8 primeiros dígitos.
     * De 03000001 a 03017000 soma 5 à soma; de 03017001 a 03019022 soma 9 e transforma um
     * resultado 11 em 1. Fora disso nada é somado e 11 dá 0.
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
     * BA: 8 ou 9 dígitos, dois dígitos verificadores; o segundo é calculado primeiro e o
     * primeiro sobre o corpo mais o segundo. O primeiro dígito (IE de 8 dígitos) ou o segundo
     * (IE de 9 dígitos) escolhe o módulo: 6, 7 ou 9 é módulo 11; qualquer outro, módulo 10.
     * Fonte: SINTEGRA, roteiro de crítica da IE da Bahia.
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
     * GO: módulo 11, exceto que resto 1 dá 1 quando os 8 primeiros dígitos estão entre
     * 10103105 e 10119997.
     */
    private static function go(string $digits): bool
    {
        $sum = self::weightedSum($digits, self::descending(8));
        $base = substr($digits, 0, 8);
        $special = $sum % 11 === 1 && $base >= '10103105' && $base <= '10119997';

        return self::endsWith($digits, $special ? 1 : self::mod11($sum));
    }

    /**
     * MG: o primeiro dígito verificador é módulo 10 sobre os algarismos dos produtos (veja
     * {@see self::MG_WEIGHTS}); o segundo é módulo 11 sobre os 12 primeiros dígitos, pesos
     * 2 a 11 da direita.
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
     * PE: 9 dígitos (eFisco) com dois dígitos verificadores de módulo 11, ou os antigos 14
     * dígitos com um, em que um resultado acima de 9 descarta a dezena. Fonte: SINTEGRA,
     * roteiro de crítica da IE de Pernambuco.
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

    /** PR: dois dígitos verificadores de módulo 11, pesos 2 a 7 da direita. */
    private static function pr(string $digits): bool
    {
        return self::endsWith(
            $digits,
            self::mod11(self::weightedSum($digits, self::cyclic(8, 7))),
            self::mod11(self::weightedSum($digits, self::cyclic(9, 7))),
        );
    }

    /**
     * RO: 14 dígitos ou os antigos 9, com um dígito verificador de 11 menos o resto por 11, e um
     * resultado 10 ou 11 descarta a dezena; nos 9 dígitos, o verificador cobre só os dígitos 4 a 8.
     */
    private static function ro(string $digits): bool
    {
        if (strlen($digits) === 14) {
            return self::endsWith($digits, self::mod11DropTen(self::weightedSum($digits, self::cyclic(13, 9))));
        }

        return self::endsWith($digits, self::mod11DropTen(self::weightedSum(substr($digits, 3), self::descending(5))));
    }

    /** SP: o resto da soma por 11 é o dígito verificador, e 10 dá 0. */
    private static function spDigit(int $sum): int
    {
        return $sum % 11 % 10;
    }

    /**
     * SP: 12 dígitos. O nono é um dígito verificador sobre os 8 primeiros; a IE comercial tem
     * um segundo no fim, sobre os 11 primeiros. A IE de produtor rural começa com `P` e só
     * tem o primeiro.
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
     * TO: 9 dígitos com um dígito verificador de módulo 11, ou 11 dígitos cujos terceiro e
     * quarto são um código de tipo (01, 02, 03 ou 99) deixado de fora do cálculo.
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
