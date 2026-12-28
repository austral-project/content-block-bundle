<?php

/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp\Write;

use Austral\ContentBlockBundle\Bridge\Mcp\Write\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The international number of a phone number changed by the AI, found again without library of phone numbers.
 */
final class PhoneNumberTest extends TestCase
{
  /**
   * cases
   *
   * @return iterable<string, array{0: string|null, 1: string|null, 2: string|null, 3: string|null, 4: array{full: string|null, country: string|null}}>
   */
  public static function cases(): iterable
  {
    yield 'national, the country code of the former number' => ['07 98 76 54 32', '06 12 34 56 78', '+33612345678', 'fr', ['full' => '+33798765432', 'country' => 'fr']];
    yield 'with its country code' => ['+44 20 7946 0958', '06 12 34 56 78', '+33612345678', 'fr', ['full' => '+442079460958', 'country' => null]];
    yield 'with its country code, the same country' => ['+33 7 98 76 54 32', '06 12 34 56 78', '+33612345678', 'fr', ['full' => '+33798765432', 'country' => 'fr']];
    yield 'with 00' => ['0044 20 7946 0958', null, null, null, ['full' => '+442079460958', 'country' => null]];
    yield 'national, without former number' => ['07 98 76 54 32', null, null, null, ['full' => null, 'country' => null]];
    yield 'national, an old international number' => ['07 98 76 54 32', '06 12 34 56 79', '+33612345678', 'fr', ['full' => null, 'country' => null]];
    yield 'national, the former number international' => ['07 98 76 54 32', '+33 6 12 34 56 78', '+33612345678', 'fr', ['full' => null, 'country' => null]];
    yield 'no digit' => ['', '06 12 34 56 78', '+33612345678', 'fr', ['full' => null, 'country' => null]];
    yield 'too long' => ['+1234567890123456', null, null, null, ['full' => null, 'country' => null]];
  }

  /**
   * testTheInternationalNumber
   *
   * @param string|null                                    $typed
   * @param string|null                                    $formerTyped
   * @param string|null                                    $formerFull
   * @param string|null                                    $formerCountry
   * @param array{full: string|null, country: string|null} $expected
   *
   * @return void
   */
  #[DataProvider('cases')]
  public function testTheInternationalNumber(?string $typed, ?string $formerTyped, ?string $formerFull, ?string $formerCountry, array $expected): void
  {
    self::assertSame($expected, PhoneNumber::full($typed, $formerTyped, $formerFull, $formerCountry));
  }
}
