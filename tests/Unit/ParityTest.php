<?php

declare(strict_types=1);

use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Ie\Ie;
use Capibr\Ie\InvalidStateRuleException;

/*
 * Paridade entre linguagens: spec/ie.json, na raiz do repositório, é lido por este
 * arquivo, por packages/js/ie/tests/parity.test.ts e pelos testes de paridade de Python
 * e Java. Inclua ou altere casos só nesse JSON.
 */

/**
 * Sobe a partir de $start até o spec/$file mais próximo, para o teste funcionar em
 * qualquer cópia do pacote (o Infection o roda a partir de um diretório temporário).
 */
function ieSpecPath(string $start, string $file): string
{
    $dir = $start;
    while (!is_file($dir . '/spec/' . $file)) {
        $parent = dirname($dir);
        if ($parent === $dir) {
            throw new RuntimeException("spec/{$file} not found above {$start}");
        }
        $dir = $parent;
    }

    return $dir . '/spec/' . $file;
}

/**
 * validate() como o spec o lê: um estado desconhecido lança InvalidStateRuleException no
 * construtor, e o motivo e o valor normalizado dela fazem as vezes do resultado.
 */
function ieOutcome(string $input, string $state): ValidationResult
{
    try {
        return Ie::validateValue($input, $state);
    } catch (InvalidStateRuleException $e) {
        return ValidationResult::invalid($e->reason, $e->normalized);
    }
}

/**
 * @var array{
 *     document: string,
 *     cases: list<array{
 *         input: string,
 *         state: string,
 *         valid: bool,
 *         reason?: string,
 *         normalized?: string,
 *         formatted?: string,
 *         meta?: array<string, string|bool|null>|null,
 *     }>,
 *     stateCases: list<array{input: string, state: string|int, uf: string|null}>,
 * } $spec
 */
$spec = json_decode((string) file_get_contents(ieSpecPath(__DIR__, 'ie.json')), true, 512, JSON_THROW_ON_ERROR);

describe('Parity: spec/ie.json, same answers in PHP and TypeScript', function () use ($spec) {
    it('is the IE spec', function () use ($spec) {
        expect($spec['document'])->toBe('ie')
            ->and($spec['cases'])->not->toBeEmpty()
            ->and($spec['stateCases'])->not->toBeEmpty();
    });

    foreach ($spec['cases'] as $i => $case) {
        $verb = $case['valid'] ? 'accepts' : 'rejects';
        // O número do caso mantém os nomes únicos: o Pest descarta a pontuação, então duas
        // entradas que só diferem nos separadores colidiriam.
        $name = sprintf('case %d %s %s for %s', $i, $verb, json_encode($case['input'], JSON_THROW_ON_ERROR), $case['state']);

        it($name, function () use ($case) {
            $result = ieOutcome($case['input'], $case['state']);

            expect($result->valid)->toBe($case['valid'])
                ->and($result->reason?->value)->toBe($case['reason'] ?? null);
            if (array_key_exists('normalized', $case)) {
                expect($result->normalized)->toBe($case['normalized'])
                    ->and(Ie::stripValue($case['input']))->toBe($case['normalized']);
            }
            if (array_key_exists('formatted', $case)) {
                expect(Ie::formatValue($case['input'], $case['state']))->toBe($case['formatted']);
            }
            if (!$case['valid']) {
                expect($result->meta)->toBeNull();
            } elseif (array_key_exists('meta', $case)) {
                // Um campo que o spec omite deve ser null.
                $expected = $case['meta'] === null ? null : new DocumentMeta(...$case['meta']);
                expect($result->meta)->toEqual($expected);
            }
        });
    }

    foreach ($spec['stateCases'] as $i => $case) {
        $name = sprintf('state case %d reads %s as %s', $i, json_encode($case['state'], JSON_THROW_ON_ERROR), $case['uf'] ?? 'null');

        it($name, function () use ($case) {
            if ($case['uf'] === null) {
                expect(fn () => new Ie($case['input'], $case['state']))->toThrow(InvalidStateRuleException::class);
            } else {
                expect((new Ie($case['input'], $case['state']))->validate()->meta?->uf)->toBe($case['uf']);
            }
        });
    }
});
