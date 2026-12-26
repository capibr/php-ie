<?php

declare(strict_types=1);

use Capibr\Core\Support\Random;
use Capibr\Ie\Ie;
use Capibr\Ie\InvalidStateRuleException;
use Capibr\Ie\StateEnum;

/**
 * Faz Random::randomInt() devolver $draws em ordem e depois voltar a random_int().
 * Devolve o [min, max] de cada chamada, em ordem.
 *
 * @param list<int> $draws
 * @return ArrayObject<int, array{int, int}>
 */
function ieDraws(array $draws): ArrayObject
{
    /** @var ArrayObject<int, array{int, int}> $calls */
    $calls = new ArrayObject();
    Random::useSource(function (int $min, int $max) use ($draws, $calls): int {
        $i = count($calls);
        $calls[] = [$min, $max];

        return $draws[$i] ?? random_int($min, $max);
    });

    return $calls;
}

/**
 * Os sorteios que generate() faz para $ie: a posição do tamanho, depois cada dígito após o prefixo.
 *
 * @return list<int>
 */
function ieDrawsFor(string $ie, string $prefix, int $lengthIndex): array
{
    return [$lengthIndex, ...array_map('intval', str_split(substr($ie, strlen($prefix))))];
}

afterEach(function () {
    Random::useSource(null);
});

describe('Ie::generate()', function () {
    it('generates valid, unmasked numbers for every state', function () {
        foreach (StateEnum::cases() as $case) {
            for ($i = 0; $i < 20; $i++) {
                $value = Ie::generate($case);
                expect($value)->toMatch('/^\d+$/')
                    ->and(Ie::isValidValue($value, $case))->toBeTrue();
            }
        }
    });

    it('draws every length a state accepts and keeps its fixed leading digits', function () {
        $lengths = [];
        for ($i = 0; $i < 60; $i++) {
            $lengths[strlen(Ie::generate('RO'))] = true;
            expect(Ie::generate('RN'))->toStartWith('20')
                ->and(Ie::generate('AC'))->toStartWith('01');
        }
        ksort($lengths);

        expect(array_keys($lengths))->toBe([9, 14]);
    });

    it('builds the number from the drawn length and digits', function () {
        // RO aceita 9 e 14 dígitos: a segunda posição é 14.
        $calls = ieDraws(ieDrawsFor('00000000625213', '', 1));

        expect(Ie::generate('RO'))->toBe('00000000625213')
            ->and(count($calls))->toBe(15)
            ->and($calls[0])->toBe([0, 1])
            ->and($calls[1])->toBe([0, 9]);
    });

    it('starts from the prefix and draws only the digits after it', function () {
        $calls = ieDraws(ieDrawsFor('2000400400', '20', 1));

        expect(Ie::generate('rn'))->toBe('2000400400')
            ->and(count($calls))->toBe(9);
    });

    it('draws again until the number is valid', function () {
        // Primeiro sorteio: 343173196451 (dígito verificador errado); segundo: 343173196450.
        $calls = ieDraws([...ieDrawsFor('343173196451', '', 0), ...ieDrawsFor('343173196450', '', 0)]);

        expect(Ie::generate(StateEnum::SP))->toBe('343173196450')
            ->and(count($calls))->toBe(26)
            ->and($calls[0])->toBe([0, 0]);
    });

    it('throws InvalidStateRuleException with an empty value for an unknown state', function () {
        try {
            Ie::generate('XX');
            $this->fail('no exception');
        } catch (InvalidStateRuleException $e) {
            expect($e->document)->toBe('ie')
                ->and($e->normalized)->toBe('');
        }
    });
});
