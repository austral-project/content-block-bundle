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
 * digits, "_" and "-" (used in the JSON keys, the CSS classes and the templates); the keyname of an EditorComponent
 * made from its name (slug(), unique()).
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
   * Most characters of the keyname of an EditorComponent (its column).
   */
  public const int COMPONENT_MAX_LENGTH = 255;

  /**
   * Keyname made from a name without letter nor digit.
   */
  public const string COMPONENT_FALLBACK = 'component';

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

  /**
   * slug
   * The keyname of an EditorComponent made from its name: lowercase, the accents removed, every other character than
   * a-z, 0-9, "_" and "-" replaced by "-" (no "-" repeated, nor at the start and the end), COMPONENT_FALLBACK when
   * nothing is left; cut to leave room for a suffix of unique().
   *
   * @param string $name
   *
   * @return string
   */
  public static function slug(string $name): string
  {
    // The accented letters (é, ç, œ, ß…) by their letters: the entities of their HTML names
    $text = htmlentities(trim($name), \ENT_QUOTES, 'UTF-8');
    $text = str_replace('&szlig;', 'ss', $text);
    $text = (string) preg_replace('/&([A-Za-z]{1,2})(?:acute|grave|circ|uml|tilde|ring|cedil|slash|caron|lig);/', '$1', $text);
    $text = html_entity_decode($text, \ENT_QUOTES, 'UTF-8');
    $text = (string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower($text));
    $text = (string) preg_replace('/-{2,}/', '-', $text);
    $text = trim(substr(trim($text, '-'), 0, self::COMPONENT_MAX_LENGTH - 10), '-');

    return '' !== $text ? $text : self::COMPONENT_FALLBACK;
  }

  /**
   * unique
   * $keyname, or $keyname-2, $keyname-3… the first one that is not in $existing.
   *
   * @param string       $keyname
   * @param list<string> $existing keynames already used
   *
   * @return string
   */
  public static function unique(string $keyname, array $existing): string
  {
    $used = array_flip($existing);
    $candidate = $keyname;
    for ($suffix = 2; isset($used[$candidate]); ++$suffix)
    {
      $candidate = "{$keyname}-{$suffix}";
    }

    return $candidate;
  }
}
