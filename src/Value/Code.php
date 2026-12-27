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

namespace Austral\ContentBlockBundle\Value;

/**
 * Austral Code Value.
 *
 * An extract of code as it was typed (its indentation is kept) and its language, one of LANGUAGES. The template escapes
 * it and adds the tags:
 *
 *   <pre><code class="language-{{ values.code.language }}">{{ values.code.code }}</code></pre>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Code implements \JsonSerializable, \Stringable
{
  /**
   * The languages a code can have: text (no colors), then the ones of the code editor of design-bundle.
   */
  public const array LANGUAGES = [
    'text', 'bash', 'css', 'diff', 'dockerfile', 'dotenv', 'html', 'ini', 'js', 'json', 'markdown', 'nginx', 'php', 'scss', 'sql',
    'twig', 'xml', 'yaml',
  ];

  /**
   * Code constructor
   *
   * @param string $code
   * @param string $language one of LANGUAGES
   */
  public function __construct(
    public string $code,
    public string $language = 'text',
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->code;
  }

  /**
   * {@inheritDoc}
   *
   * @return array{code: string, language: string}
   */
  public function jsonSerialize(): array
  {
    return ['code' => $this->code, 'language' => $this->language];
  }
}
