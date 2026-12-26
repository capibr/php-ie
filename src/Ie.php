<?php

declare(strict_types=1);

namespace Capibr\Ie;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;
use Capibr\Core\Support\Uf;

/**
 * Valida números de IE (Inscrição Estadual), com a regra de cada um dos 27 estados.
 *
 * O estado escolhe a regra: a quantidade de dígitos, os dígitos iniciais fixos que alguns
 * estados exigem e os dígitos verificadores. Um número que falha em qualquer um deles é
 * {@see ReasonCode::BadCheckDigit}; um estado que não é UF brasileira lança
 * {@see InvalidStateRuleException} (motivo {@see ReasonCode::UnknownUf}).
 *
 * Use como objeto (`(new Ie($value, 'SP'))->validate()`, com listas de permissão e de bloqueio)
 * ou pelos atalhos estáticos, que espelham os auxiliares do TypeScript:
 *
 * | PHP                            | TypeScript           |
 * | ------------------------------ | -------------------- |
 * | `Ie::validateValue($v, $uf)`   | `validate(v, uf)`    |
 * | `Ie::isValidValue($v, $uf)`    | `isValid(v, uf)`     |
 * | `Ie::formatValue($v, $uf)`     | `format(v, uf)`      |
 * | `Ie::stripValue($v)`           | `strip(v)`           |
 * | `Ie::generate($uf)`            | `generate(uf)`       |
 *
 * @api
 */
final class Ie extends AbstractValidatableDocument
{
    private readonly StateEnum $uf;

    /**
     * @param string                $value A IE como foi digitada, com ou sem máscara (a IE de
     *                                     produtor rural de São Paulo mantém o `P` inicial).
     * @param StateEnum|int|string  $state O código IBGE (`35`, `StateEnum::SP`, `'35'`) ou a
     *                                     sigla da UF em qualquer caixa (`'SP'`, `'sp'`).
     *
     * @throws InvalidStateRuleException Quando o estado não é uma UF brasileira.
     */
    public function __construct(string $value, StateEnum|int|string $state)
    {
        parent::__construct($value);

        $this->uf = self::resolve($state) ?? throw new InvalidStateRuleException('ie', $this->sanitize($value));
    }

    /**
     * Valida $value como IE de $state e devolve o resultado completo.
     *
     * @throws InvalidStateRuleException Quando o estado não é uma UF brasileira.
     */
    public static function validateValue(string $value, StateEnum|int|string $state): ValidationResult
    {
        return (new self($value, $state))->validate();
    }

    /**
     * True quando $value é uma IE válida de $state, com ou sem máscara.
     *
     * @throws InvalidStateRuleException Quando o estado não é uma UF brasileira.
     */
    public static function isValidValue(string $value, StateEnum|int|string $state): bool
    {
        return (new self($value, $state))->isValid();
    }

    /**
     * Devolve a IE sem separadores. Ainda não há máscara de IE, então é o mesmo que
     * {@see stripValue()}; o estado é verificado assim mesmo.
     *
     * @throws InvalidStateRuleException Quando o estado não é uma UF brasileira.
     */
    public static function formatValue(string $value, StateEnum|int|string $state): string
    {
        return (new self($value, $state))->format();
    }

    /** Remove todo caractere que não é dígito (o estado não participa). */
    public static function stripValue(string $value): string
    {
        return preg_replace('/\D/', '', $value) ?? '';
    }

    /**
     * Gera uma IE válida para o estado informado, sem máscara.
     *
     * Sorteia números com um dos tamanhos do estado, com os dígitos iniciais fixos dele, até
     * um passar em {@see validate()}. Feito para dados de teste, não para um caminho crítico.
     *
     * @throws InvalidStateRuleException Quando o estado não é uma UF brasileira.
     */
    public static function generate(StateEnum|int|string $state): string
    {
        $uf = self::resolve($state) ?? throw new InvalidStateRuleException('ie', '');
        $lengths = Rules::lengths($uf);

        do {
            $candidate = Random::randomDigits(
                $lengths[Random::randomInt(0, count($lengths) - 1)],
                Rules::prefix($uf),
            );
        } while (!(new self($candidate, $uf))->isValid());

        return $candidate;
    }

    protected function documentName(): string
    {
        return 'ie';
    }

    protected function doValidate(): ?ReasonCode
    {
        $digits = $this->sanitize($this->raw);
        $valid = in_array(strlen($digits), Rules::lengths($this->uf), true)
            && str_starts_with($digits, Rules::prefix($this->uf))
            && count(array_unique(str_split($digits))) > 1
            && Rules::check($this->uf, $digits, $this->raw);

        return $valid ? null : ReasonCode::BadCheckDigit;
    }

    /** A UF é conhecida de antemão (é ela que escolhe a regra), então volta como metadado. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        return new DocumentMeta(uf: $this->uf->name);
    }

    /**
     * Resolve um estado para o seu caso do enum, ou null quando não nomeia nenhum estado brasileiro.
     *
     * Um int é lido como código IBGE. Uma string passa por trim(); uma string só de dígitos é
     * lida como código IBGE (`'031'` é MG) e qualquer outra como sigla de UF, por
     * {@see Uf::normalize()} (a regra de UF de todos os pacotes).
     */
    private static function resolve(StateEnum|int|string $state): ?StateEnum
    {
        if (is_string($state)) {
            $value = trim($state);
            if (preg_match('/^[0-9]+$/', $value) !== 1) {
                // Uma sigla desconhecida vira '', que não é o nome de nenhum caso do enum.
                return self::byName(Uf::normalize($state) ?? '');
            }
            $state = intval($value);
        }

        return $state instanceof StateEnum ? $state : StateEnum::tryFrom($state);
    }

    private static function byName(string $name): ?StateEnum
    {
        foreach (StateEnum::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }

        return null;
    }
}
