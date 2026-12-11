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

namespace Austral\ContentBlockBundle\Tests\Fixtures;

use Austral\Contracts\Link\LinkResolverInterface;
use Austral\Contracts\Link\ResolvedLink;

/**
 * Link resolver of the application (seo-bundle) of the tests: URLs by "<class>:<id>".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FakeLinkResolver implements LinkResolverInterface
{
  /**
   * Keys asked, in their order.
   *
   * @var array<int, string>
   */
  public array $calls = [];

  /**
   * FakeLinkResolver constructor
   *
   * @param array<string, array{0: string|null, 1?: string|null, 2?: object|null}> $links URL, label and object by "<class>:<id>"
   *                                                                                      (public: a test changes an URL)
   */
  public function __construct(public array $links = [])
  {
  }

  /**
   * {@inheritDoc}
   */
  public function resolve(string $entityClass, string $id): ?ResolvedLink
  {
    $this->calls[] = "{$entityClass}:{$id}";
    $link = $this->links["{$entityClass}:{$id}"] ?? null;

    return null !== $link ? new ResolvedLink($link[0], $link[1] ?? null, $link[2] ?? null) : null;
  }
}
