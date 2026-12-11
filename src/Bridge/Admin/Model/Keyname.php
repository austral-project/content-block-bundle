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

namespace Austral\ContentBlockBundle\Bridge\Admin\Model;

/**
 * Austral Keyname.
 *
 * The keynames written in the admin forms of the EditorComponents (variants, slots, fields): lowercase letters,
 * digits, "_" and "-" (used in the JSON keys, the CSS classes and the templates).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class Keyname
{
  /**
   * Pattern of a keyname.
   */
  public const string PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}\z/';

  /**
   * normalize
   * A keyname trimmed and lowercase, null when it is not valid.
   *
   * @param mixed $keyname
   *
   * @return string|null
   */
  public static function normalize(mixed $keyname): ?string
  {
    $keyname = \is_scalar($keyname) ? strtolower(trim((string) $keyname)) : '';

    return 1 === preg_match(self::PATTERN, $keyname) ? $keyname : null;
  }

  /**
   * list
   * A list of keynames written separated by commas (or spaces), the invalid ones left out.
   *
   * @param mixed $text
   *
   * @return list<string>
   */
  public static function list(mixed $text): array
  {
    $keynames = [];
    foreach (preg_split('/[\s,;]+/', \is_scalar($text) ? (string) $text : '') ?: [] as $keyname)
    {
      if (null !== ($keyname = self::normalize($keyname)))
      {
        $keynames[$keyname] = $keyname;
      }
    }

    return array_values($keynames);
  }
}
