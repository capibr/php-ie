<p align="center">
  <a href="https://capibr.github.io/bibliotecas/ie"><img src="https://raw.githubusercontent.com/capibr/.github/main/assets/brand/logo.svg" width="96" alt="Capi, a capivara da Capibr"></a>
</p>

<h1 align="center">capibr/ie</h1>

<p align="center">
  <strong>Validação e geração de Inscrição Estadual dos 27 estados para PHP.</strong><br>
  Offline, sem dependências de terceiros e com a mesma API em TypeScript, Python e Java.
</p>

<p align="center">
  <a href="https://packagist.org/packages/capibr/ie"><img src="https://img.shields.io/packagist/v/capibr/ie?style=flat-square&color=1F9D55&label=packagist" alt="Versão no Packagist"></a>
  <a href="https://github.com/capibr/br/actions/workflows/ci.yml"><img src="https://img.shields.io/github/actions/workflow/status/capibr/br/ci.yml?branch=main&style=flat-square&label=CI" alt="CI"></a>
  <a href="https://github.com/capibr/br/actions/workflows/ci.yml"><img src="https://img.shields.io/badge/cobertura-100%25-1F9D55?style=flat-square" alt="Cobertura 100%"></a>
  <a href="https://www.php.net"><img src="https://img.shields.io/packagist/dependency-v/capibr/ie/php?style=flat-square&color=15402A&label=php" alt="PHP"></a>
  <a href="https://github.com/capibr/br/blob/main/packages/php/ie/LICENSE"><img src="https://img.shields.io/badge/licen%C3%A7a-MIT-0E2A1B?style=flat-square" alt="Licença MIT"></a>
</p>

<p align="center">
  <a href="https://capibr.github.io/bibliotecas/ie"><b>Documentação</b></a> ·
  <a href="https://capibr.github.io/ferramentas/#validador-de-ie">Testar no navegador</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/js/ie">TypeScript</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/python/ie">Python</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/java/ie">Java</a>
</p>

<br>

Cada estado tem a sua regra (quantidade de dígitos, dígitos iniciais fixos e cálculo dos dígitos
verificadores), escolhida pela UF que você informa.

## Instalação

```sh
composer require capibr/ie
```

PHP 8.3 ou mais recente. Sem dependências além de
[`capibr/core`](https://github.com/capibr/br/tree/main/packages/php/core).

## Uso

Atalhos estáticos, os mesmos helpers do pacote TypeScript com o sufixo `Value`:

```php
use Capibr\Ie\Ie;
use Capibr\Ie\StateEnum;

Ie::isValidValue('343.173.196.450', 'SP');      // true
Ie::isValidValue('343.173.196.451', 'SP');      // false
Ie::isValidValue('P-01100424.3/002', 'sp');     // true (produtor rural de SP)
Ie::isValidValue('062.307.904/0081', 31);       // true (MG pelo código do IBGE)
Ie::stripValue('062.307.904/0081');             // '0623079040081'
Ie::formatValue('062.307.904/0081', 'MG');      // '0623079040081' (a IE ainda não tem máscara)
Ie::generate(StateEnum::BA);                    // uma IE válida da Bahia, sem máscara

$result = Ie::validateValue('343.173.196.451', 'SP');
$result->valid;          // false
$result->reason?->value; // 'bad_check_digit'
$result->normalized;     // '343173196451'

Ie::validateValue('343.173.196.450', 'SP')->meta?->uf; // 'SP'
```

O estado pode vir como sigla (`'SP'`, `'sp'`, `' Sp '`, pela regra de UF abaixo), como o
código do IBGE em `int` ou em texto (`35`, `'35'`, `'035'`) ou como `StateEnum::SP`. Qualquer
outra coisa lança `InvalidStateRuleException`, com o motivo `unknown_uf`.

A UF segue a regra de todos os pacotes Capibr (`Uf::normalize()` do `capibr/core`): das pontas saem
só espaço, tabulação, quebra de linha, retorno de carro, NUL e tabulação vertical (o que o `trim()`
do PHP tira), só as letras ASCII mudam de caixa e o resultado precisa ser uma das 27 UFs. Assim
`' sp '` vale `'SP'`, mas `'S P'`, uma sigla com espaço sem quebra (U+00A0) e `'ＳＰ'` (letras de
largura total) não valem.

Com o objeto você tem listas de permissão e de bloqueio e a versão que lança exceção:

```php
use Capibr\Core\Exceptions\ValidationException;
use Capibr\Ie\Ie;
use Capibr\Ie\InvalidStateRuleException;

(new Ie('343.173.196.450', 'SP'))->denyList(['343173196450'])->validate()->reason; // ReasonCode::Denied
(new Ie('000.000.000', 'CE'))->allowList(['000000000'])->isValid();                // true

try {
    (new Ie('343.173.196.451', 'SP'))->validateOrFail();
} catch (ValidationException $e) {
    $e->reason; // ReasonCode::BadCheckDigit
}

try {
    new Ie('343.173.196.450', 'XX');
} catch (InvalidStateRuleException $e) {
    $e->reason; // ReasonCode::UnknownUf
}
```

As listas comparam sem máscara: `'343.173.196.450'` e `'343173196450'` são o mesmo valor. A
lista de permissão vence tudo, inclusive o dígito verificador, e um valor aceito por ela não
traz `meta`.

## API

| PHP                          | TypeScript        | O que faz                                                                              |
| ---------------------------- | ----------------- | -------------------------------------------------------------------------------------- |
| `Ie::isValidValue($v, $uf)`  | `isValid(v, uf)`  | `true` quando é uma IE válida do estado, com ou sem máscara                            |
| `Ie::validateValue($v, $uf)` | `validate(v, uf)` | `ValidationResult` com `valid`, `reason`, `normalized` e `meta`                        |
| `Ie::formatValue($v, $uf)`   | `format(v, uf)`   | Tira os separadores (a IE ainda não tem máscara); confere o estado                     |
| `Ie::stripValue($v)`         | `strip(v)`        | Tira tudo o que não é dígito (o `P` do produtor rural também)                          |
| `Ie::generate($uf)`          | `generate(uf)`    | Uma IE válida e aleatória do estado, sem máscara, para dados de teste                  |
| `new Ie($v, $uf)`            | `new Ie(v, uf)`   | Mesmo comportamento, com `allowList()`, `denyList()`, `validateOrFail()` e `raw()`     |
| `StateEnum`                  | `StateEnum`       | As 27 UFs com o código do IBGE (`StateEnum::SP->value === 35`)                         |
| `InvalidStateRuleException`  | idem              | Lançada pelo construtor e por `generate()` quando o estado não é uma UF (`unknown_uf`) |

### Motivos de rejeição

Os valores de `Capibr\Core\Contracts\ReasonCode`, na ordem em que são verificados (as listas vêm
antes do cálculo):

| `reason`          | Quando                                                                                     |
| ----------------- | ------------------------------------------------------------------------------------------ |
| `unknown_uf`      | O estado não é uma UF; vem na exceção `InvalidStateRuleException`, não no resultado        |
| `denied`          | O valor está na lista de bloqueio                                                          |
| `bad_check_digit` | Quantidade de dígitos, dígitos iniciais, dígitos todos iguais ou dígito verificador errado |

`meta->uf` traz a sigla do estado usado na validação.

## Regra de cada estado

| UF  | Dígitos | Começa com | Observação                                                                        |
| --- | ------- | ---------- | --------------------------------------------------------------------------------- |
| AC  | 13      | `01`       | Dois dígitos verificadores, módulo 11                                             |
| AL  | 9       | `24`       | Soma vezes 10, módulo 11                                                          |
| AM  | 9       | `04`       | Módulo 11                                                                         |
| AP  | 9       | `03`       | Módulo 11 com constantes por faixa (03000001 a 03017000 e 03017001 a 03019022)    |
| BA  | 8 ou 9  |            | Dois dígitos; o 1º dígito (8 dígitos) ou o 2º (9 dígitos) escolhe módulo 10 ou 11 |
| CE  | 9       |            | Módulo 11                                                                         |
| DF  | 13      | `07`       | Dois dígitos verificadores, módulo 11                                             |
| ES  | 9       |            | Módulo 11                                                                         |
| GO  | 9       |            | Módulo 11; resto 1 vale 1 na faixa 10103105 a 10119997                            |
| MA  | 9       | `12`       | Módulo 11                                                                         |
| MG  | 13      |            | Primeiro dígito módulo 10, segundo módulo 11                                      |
| MS  | 9       | `28`       | Módulo 11                                                                         |
| MT  | 11      |            | Módulo 11                                                                         |
| PA  | 9       | `15`       | Módulo 11                                                                         |
| PB  | 9       |            | Módulo 11                                                                         |
| PE  | 9 ou 14 |            | 9 dígitos (eFisco) com dois verificadores; 14 dígitos (formato antigo) com um     |
| PI  | 9       |            | Módulo 11                                                                         |
| PR  | 10      |            | Dois dígitos verificadores, módulo 11                                             |
| RJ  | 8       |            | Módulo 11                                                                         |
| RN  | 9 ou 10 | `20`       | Módulo 11                                                                         |
| RO  | 9 ou 14 |            | 14 dígitos (atual) ou 9 (formato antigo, só os dígitos 4 a 8 entram no cálculo)   |
| RR  | 9       |            | Soma módulo 9                                                                     |
| RS  | 10      |            | Módulo 11                                                                         |
| SC  | 9       |            | Módulo 11                                                                         |
| SE  | 9       |            | Módulo 11                                                                         |
| SP  | 12      |            | Dois verificadores; o produtor rural (`P` na frente) tem só o primeiro            |
| TO  | 9 ou 11 |            | Com 11 dígitos, o 3º e o 4º são o tipo (`01`, `02`, `03` ou `99`)                 |

A validação confere a forma do número, não se a inscrição existe ou está ativa: para isso, só a
consulta na SEFAZ do estado ou no Sintegra.

`generate()` serve para dados de teste: os números passam na validação, mas são aleatórios (sem
fonte criptográfica) e podem coincidir com a inscrição de uma empresa real.

## Licença

[MIT](https://github.com/capibr/br/blob/main/packages/php/ie/LICENSE) · Parte da
[Capibr](https://github.com/capibr), ferramentas abertas para o que só existe no Brasil.
