<?php

declare(strict_types=1);

use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;
use Capibr\Ie\Ie;
use Capibr\Ie\InvalidStateRuleException;
use Capibr\Ie\StateEnum;

describe(Ie::class, function () {
    it('validates a valid IE (masked and unmasked)', function () {
        expect((new Ie('343.173.196.450', 'SP'))->isValid())->toBeTrue()
            ->and((new Ie('343173196450', StateEnum::SP))->isValid())->toBeTrue()
            ->and((new Ie('343173196450', 35))->isValid())->toBeTrue()
            ->and((new Ie('P-01100424.3/002', 'SP'))->isValid())->toBeTrue()
            ->and((new Ie('062.307.904/0081', 'MG'))->isValid())->toBeTrue();
    });

    it('rejects every failure with bad_check_digit (length, prefix, digits)', function () {
        foreach ([['34317319645', 'SP'], ['0200000000054', 'AC'], ['000000000', 'CE'], ['343173196451', 'SP'], ['', 'SP']] as [$value, $state]) {
            expect((new Ie($value, $state))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        }
    });

    it('returns normalized digits and the UF as metadata', function () {
        $result = (new Ie('343.173.196.450', 'sp'))->validate();

        expect($result->valid)->toBeTrue()
            ->and($result->reason)->toBeNull()
            ->and($result->normalized)->toBe('343173196450')
            ->and($result->meta?->uf)->toBe('SP')
            ->and($result->meta?->type)->toBeNull();
    });

    it('exposes raw(), strip() and format() (no mask: format() is the stripped value)', function () {
        $ie = new Ie(' 343.173.196-450 ', 'SP');

        expect($ie->raw())->toBe(' 343.173.196-450 ')
            ->and($ie->strip())->toBe('343173196450')
            ->and($ie->format())->toBe('343173196450');
    });

    it('allowList() and denyList() override the result (format-agnostic)', function () {
        expect((new Ie('209644418', 'GO'))->allowList(['209.644.418'])->isValid())->toBeTrue()
            ->and((new Ie('209644419', 'GO'))->denyList(['209-644-419'])->validate()->reason)->toBe(ReasonCode::Denied)
            ->and((new Ie('209644418', 'GO'))->allowList(['209644418'])->validate()->meta)->toBeNull();
    });

    it('validateOrFail() passes, throws with context, and respects the lists', function () {
        expect((new Ie('209644419', 'GO'))->validateOrFail())->toBeNull()
            ->and(fn () => (new Ie('209644418', 'GO'))->validateOrFail())
            ->toThrow(ValidationException::class, 'ie: bad_check_digit')
            ->and((new Ie('209644418', 'GO'))->allowList(['209644418'])->validateOrFail())->toBeNull()
            ->and(fn () => (new Ie('209644419', 'GO'))->denyList(['209644419'])->validateOrFail())
            ->toThrow(ValidationException::class);
    });

    it('answers a 1 MB input in linear time, without backtracking', function () {
        $mb = 1024 * 1024;
        foreach ([str_repeat('1', $mb), str_repeat('P', $mb), str_repeat('1.', $mb / 2)] as $value) {
            $result = (new Ie($value, 'SP'))->denyList(['0'])->allowList(['1'])->validate();
            expect($result->reason)->toBe(ReasonCode::BadCheckDigit)
                ->and($result->normalized)->toBe(Ie::stripValue($value));
        }
    });

    describe('static shortcuts', function () {
        it('validateValue(), isValidValue(), formatValue(), stripValue()', function () {
            expect(Ie::validateValue('062.307.904/0081', 'MG')->meta?->uf)->toBe('MG')
                ->and(Ie::validateValue('0623079040082', 31)->reason)->toBe(ReasonCode::BadCheckDigit)
                ->and(Ie::isValidValue('343.173.196.450', 'SP'))->toBeTrue()
                ->and(Ie::isValidValue('343.173.196.451', 'SP'))->toBeFalse()
                ->and(Ie::formatValue('062.307.904/0081', 'MG'))->toBe('0623079040081')
                ->and(Ie::stripValue('P-01100424.3/002'))->toBe('011004243002');
        });

        it('throw InvalidStateRuleException for an unknown state', function () {
            expect(fn () => Ie::isValidValue('343173196450', 'XX'))->toThrow(InvalidStateRuleException::class)
                ->and(fn () => Ie::validateValue('343173196450', 'XX'))->toThrow(InvalidStateRuleException::class)
                ->and(fn () => Ie::formatValue('343173196450', 'XX'))->toThrow(InvalidStateRuleException::class);
        });
    });

    describe('state', function () {
        foreach (StateEnum::cases() as $case) {
            it("reads {$case->name} as the case, the code or the abbreviation", function () use ($case) {
                $value = Ie::generate($case);
                $forms = [$case, $case->value, $case->name, strtolower($case->name), " {$case->name}\t", (string) $case->value, "0{$case->value}"];
                foreach ($forms as $state) {
                    expect((new Ie($value, $state))->validate()->meta?->uf)->toBe($case->name);
                }
            });
        }

        it('throws InvalidStateRuleException (unknown_uf) with the normalized value', function () {
            try {
                new Ie('343.173.196.450', 'XX');
                $this->fail('no exception');
            } catch (InvalidStateRuleException $e) {
                expect($e)->toBeInstanceOf(ValidationException::class)
                    ->and($e->document)->toBe('ie')
                    ->and($e->reason)->toBe(ReasonCode::UnknownUf)
                    ->and($e->normalized)->toBe('343173196450')
                    ->and($e->getMessage())->toBe('ie: unknown_uf');
            }
        });

        $unknown = [
            'XX' => 'XX',
            'empty' => '',
            'blank' => '  ',
            'inner space' => 'S P',
            'trailing digit' => 'SP1',
            'unused code' => '99',
            'plus sign' => '+35',
            'trailing letter' => '35X',
            'hex digits' => '0x23',
            'exponent' => '5e1',
            'enum method name' => 'cases',
            'zero' => 0,
            'unused int' => 99,
        ];

        foreach ($unknown as $label => $state) {
            it("rejects an unknown state ({$label})", function () use ($state) {
                expect(fn () => new Ie('343173196450', $state))->toThrow(InvalidStateRuleException::class)
                    ->and(fn () => Ie::generate($state))->toThrow(InvalidStateRuleException::class);
            });
        }

        it('defaults the exception arguments to ie and an empty value', function () {
            $e = new InvalidStateRuleException();

            expect($e->document)->toBe('ie')
                ->and($e->normalized)->toBe('');
        });
    });
});
