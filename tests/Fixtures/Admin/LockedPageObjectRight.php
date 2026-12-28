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

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Doctrine\ORM\QueryBuilder;

/**
 * Rule of the rights by object of the tests of the MCP tools (module "locked-pages"): the pages whose title starts with
 * "Locked" are only seen.
 */
final class LockedPageObjectRight implements ObjectRightRuleInterface
{
  public const string LOCKED = 'Locked';

  /**
   * {@inheritDoc}
   */
  public function restrict(Module $module, QueryBuilder $queryBuilder, string $rootAlias, string $context): void
  {
  }

  /**
   * {@inheritDoc}
   */
  public function isGranted(Module $module, string $action, object $object): bool
  {
    return ModuleAction::LIST === $action || !$object instanceof WebPage || !str_starts_with((string) $object->getTitle(), self::LOCKED);
  }
}
