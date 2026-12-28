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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Admin;

use Austral\ContentBlockBundle\Target\TargetScopeInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;

/**
 * Scope of the targets of the tests of the MCP tools: the pages whose title starts with "Private" and the articles whose
 * id starts with "private" cannot be chosen.
 */
final class PrivateTargetScope implements TargetScopeInterface
{
  public const string PRIVATE = 'Private';

  /**
   * {@inheritDoc}
   */
  public function isAllowed(object $entity): bool
  {
    return match (true)
    {
      $entity instanceof WebPage => !str_starts_with((string) $entity->getTitle(), self::PRIVATE),
      $entity instanceof Article => !str_starts_with((string) $entity->getId(), strtolower(self::PRIVATE)),
      default => true,
    };
  }
}
