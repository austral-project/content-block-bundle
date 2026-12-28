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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Write;

use Austral\ContentBlockBundle\Link\LinkFactory;

/**
 * Austral Phone Number.
 *
 * The international number (E.164, data "phoneFull") and its country (data "phoneCountry") of a phone number changed
 * by the AI, found again on the server as the phone script of the editor finds them in the browser, without library of
 * phone numbers: a number typed with its country code ("+33 6 12…", "0033 6 12…") gives it; a national number keeps
 * the country code of the former number when the former international number was the one of the former number typed;
 * otherwise no international number (the link uses the number typed, LinkFactory::phoneLinkUrl()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class PhoneNumber
{
  /**
   * full
   * The international number and its country of a number typed.
   *
   * @param string|null $typed         number typed
   * @param string|null $formerTyped   former number typed
   * @param string|null $formerFull    former international number
   * @param string|null $formerCountry former country
   *
   * @return array{full: string|null, country: string|null}
   */
  public static function full(?string $typed, ?string $formerTyped, ?string $formerFull, ?string $formerCountry): array
  {
    $typed = trim((string) $typed);
    $digits = preg_replace('/\D+/', '', $typed) ?? '';
    if ('' === $digits)
    {
      return ['full' => null, 'country' => null];
    }
    $prefix = self::countryCode($formerTyped, $formerFull);
    if (str_starts_with($typed, '+') || str_starts_with($digits, '00'))
    {
      $full = self::valid('+'.(str_starts_with($typed, '+') ? $digits : substr($digits, 2)));

      return ['full' => $full, 'country' => null !== $full && null !== $prefix && str_starts_with($full, $prefix) ? $formerCountry : null];
    }
    if (null === $prefix)
    {
      return ['full' => null, 'country' => null];
    }
    $full = self::valid($prefix.ltrim($digits, '0'));

    return ['full' => $full, 'country' => null !== $full ? $formerCountry : null];
  }

  /**
   * countryCode
   * "+" and the country code of the former international number, when it was the one of the former number typed.
   *
   * @param string|null $formerTyped
   * @param string|null $formerFull
   *
   * @return string|null
   */
  private static function countryCode(?string $formerTyped, ?string $formerFull): ?string
  {
    $formerFull = trim((string) $formerFull);
    $national = ltrim(preg_replace('/\D+/', '', (string) $formerTyped) ?? '', '0');
    if (str_starts_with(trim((string) $formerTyped), '+') || 1 !== preg_match(LinkFactory::PHONE_FULL_PATTERN, $formerFull) || '' === $national
      || !str_ends_with($formerFull, $national) || \strlen($formerFull) <= \strlen($national) + 1)
    {
      return null;
    }

    return substr($formerFull, 0, \strlen($formerFull) - \strlen($national));
  }

  /**
   * valid
   *
   * @param string $full
   *
   * @return string|null the number when it is an international number (E.164)
   */
  private static function valid(string $full): ?string
  {
    return 1 === preg_match(LinkFactory::PHONE_FULL_PATTERN, $full) ? $full : null;
  }
}
