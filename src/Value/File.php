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
 * Austral File Value.
 *
 * A file uploaded by entity-file-bundle on a value of a block: its download URL and the name shown to the visitor.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class File implements \JsonSerializable
{
  /**
   * File constructor
   *
   * @param string      $url       download URL
   * @param string|null $name      name of the file shown to the visitor (reelname)
   * @param string|null $extension
   */
  public function __construct(
    public string $url,
    public ?string $name = null,
    public ?string $extension = null,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, string|null>
   */
  public function jsonSerialize(): array
  {
    return ['url' => $this->url, 'name' => $this->name, 'extension' => $this->extension];
  }
}
