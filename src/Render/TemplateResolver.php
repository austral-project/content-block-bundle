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

namespace Austral\ContentBlockBundle\Render;

use Austral\ContentBlockBundle\Exception\InvalidTemplateException;
use Twig\Environment;

/**
 * Austral Template Resolver.
 *
 * The templates of the blocks, read in the database, and the wrappers of the bundle.
 *
 * - A template "@Namespace/path.html.twig" is used as is when its namespace is in
 *   austral_content_block.template_namespaces (AustralContentBlock by default: never @AustralAdmin, @WebProfiler…);
 *   any other path is relative to austral_content_block.template_root (templates/content-block/ of the project).
 * - Refused (InvalidTemplateException), before Twig looks for it: a namespace not allowed, "..", "\", ":", a null
 *   byte or a control character, an absolute path, an extension other than .twig.
 * - Wrappers of the bundle (area, slot, library, navigation, fallback): "@AustralContentBlock/<name>/<name>.<channel>.html.twig"
 *   when it exists (a table for an email…), "@AustralContentBlock/<name>/<name>.html.twig" otherwise; overridable in
 *   templates/bundles/AustralContentBlockBundle/ of the project.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TemplateResolver
{
  /**
   * Namespace of the templates of the bundle.
   */
  public const string NAMESPACE = '@AustralContentBlock';

  /**
   * Namespace of the templates of the bundle, without "@".
   */
  public const string BUNDLE_NAMESPACE = 'AustralContentBlock';

  /**
   * Wrapper of the blocks of an area.
   */
  public const string AREA = 'area';

  /**
   * Wrapper of the blocks of a slot of a layout block.
   */
  public const string SLOT = 'slot';

  /**
   * Wrapper of a library.
   */
  public const string LIBRARY = 'library';

  /**
   * Wrapper of a navigation.
   */
  public const string NAVIGATION = 'navigation';

  /**
   * Template of a block whose template is missing or not allowed.
   */
  public const string FALLBACK = 'fallback';

  /**
   * TemplateResolver constructor
   *
   * @param Environment   $twig
   * @param string        $templateRoot austral_content_block.template_root (relative, ends with "/")
   * @param array<string> $namespaces   austral_content_block.template_namespaces: Twig namespaces allowed, without "@"
   */
  public function __construct(
    private readonly Environment $twig,
    private readonly string $templateRoot = 'content-block/',
    private readonly array $namespaces = [self::BUNDLE_NAMESPACE],
  ) {
  }

  /**
   * resolve
   * The name of a template read in the database.
   *
   * @param string $template
   *
   * @return string
   *
   * @throws InvalidTemplateException when the path is not allowed
   */
  public function resolve(string $template): string
  {
    $template = trim($template);
    if ('' === $template || str_contains($template, '..') || str_contains($template, '\\') || str_contains($template, ':')
      || 1 === preg_match('/[\x00-\x1F\x7F]/', $template) || !str_ends_with($template, '.twig'))
    {
      throw new InvalidTemplateException($template);
    }
    if (str_starts_with($template, '@'))
    {
      if (1 !== preg_match('#^@([A-Za-z][A-Za-z0-9_]*)/[A-Za-z0-9_./-]+\z#', $template, $match) || !\in_array($match[1], $this->namespaces, true))
      {
        throw new InvalidTemplateException($template);
      }

      return $template;
    }
    if (str_starts_with($template, '/') || 1 !== preg_match('#^[A-Za-z0-9_./-]+\z#', $template))
    {
      throw new InvalidTemplateException($template);
    }

    return $this->templateRoot.$template;
  }

  /**
   * exists
   *
   * @param string $template name resolved by resolve()
   *
   * @return bool
   */
  public function exists(string $template): bool
  {
    return $this->twig->getLoader()->exists($template);
  }

  /**
   * wrapper
   * A wrapper of the bundle for a channel.
   *
   * @param string $name    one of the constants AREA, SLOT, LIBRARY, NAVIGATION, FALLBACK
   * @param string $channel
   *
   * @return string
   */
  public function wrapper(string $name, string $channel): string
  {
    $byChannel = self::NAMESPACE."/{$name}/{$name}.{$channel}.html.twig";

    return $this->exists($byChannel) ? $byChannel : self::NAMESPACE."/{$name}/{$name}.html.twig";
  }
}
