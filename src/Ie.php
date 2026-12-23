<?php

declare(strict_types=1);

namespace Capibr\Ie;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;

/**
 * Validates Brazilian IE (Inscrição Estadual) numbers, with the rule of each of the
 * 27 states.
 *
 * The state picks the rule: the number of digits, the fixed leading digits some states
 * require, and the check digits. A number that fails any of them is
 * {@see ReasonCode::BadCheckDigit}; a state that is not a Brazilian UF throws
 * {@see InvalidStateRuleException} (reason {@see ReasonCode::UnknownUf}).
 *
 * Use it as an object (`(new Ie($value, 'SP'))->validate()`, with allow and deny lists)
 * or through the static shortcuts, which mirror the TypeScript helpers:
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
     * @param string                $value The IE as typed, masked or not (São Paulo's rural
     *                                     producer IE keeps its leading `P`).
     * @param StateEnum|int|string  $state The IBGE code (`35`, `StateEnum::SP`, `'35'`) or the
     *                                     UF abbreviation in any case (`'SP'`, `'sp'`).
     *
     * @throws InvalidStateRuleException When the state is not a Brazilian UF.
     */
    public function __construct(string $value, StateEnum|int|string $state)
    {
        parent::__construct($value);

        $this->uf = self::resolve($state) ?? throw new InvalidStateRuleException('ie', $this->sanitize($value));
    }

    /**
     * Validates $value as an IE of $state and returns the rich result.
     *
     * @throws InvalidStateRuleException When the state is not a Brazilian UF.
     */
    public static function validateValue(string $value, StateEnum|int|string $state): ValidationResult
    {
        return (new self($value, $state))->validate();
    }

    /**
     * True when $value is a valid IE of $state, masked or not.
     *
     * @throws InvalidStateRuleException When the state is not a Brazilian UF.
     */
    public static function isValidValue(string $value, StateEnum|int|string $state): bool
    {
        return (new self($value, $state))->isValid();
    }

    /**
     * Returns the IE without separators. There is no IE mask yet, so this is the same as
     * {@see stripValue()}; the state is checked all the same.
     *
     * @throws InvalidStateRuleException When the state is not a Brazilian UF.
     */
    public static function formatValue(string $value, StateEnum|int|string $state): string
    {
        return (new self($value, $state))->format();
    }

    /** Removes every character that is not a digit (the state plays no part). */
    public static function stripValue(string $value): string
    {
        return preg_replace('/\D/', '', $value) ?? '';
    }

    /**
     * Generates a valid IE for the given state, unmasked.
     *
     * Draws numbers of one of the state's lengths, with its fixed leading digits, until one
     * passes {@see validate()}. Meant for test data, not a hot path.
     *
     * @throws InvalidStateRuleException When the state is not a Brazilian UF.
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

    /** The UF is known upfront (it picks the rule), so it is echoed back as metadata. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        return new DocumentMeta(uf: $this->uf->name);
    }

    /**
     * Resolves a state to its case, or null when it names no Brazilian state.
     *
     * An int is read as the IBGE code. A string is trimmed; a string of digits is read as
     * the IBGE code (`'031'` is MG), anything else as a UF abbreviation in any case.
     */
    private static function resolve(StateEnum|int|string $state): ?StateEnum
    {
        if (is_string($state)) {
            $value = trim($state);
            if (preg_match('/^[0-9]+$/', $value) !== 1) {
                return self::byName(strtoupper($value));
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
