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

namespace Austral\ContentBlockBundle\Target;

/**
 * Austral Target Provider Interface.
 *
 * Gives the targets of the content blocks to ContentBlockTargets: MappingTargetProvider in the application (the
 * attribute ContentBlockTarget read through the mapping of entity-bundle).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface TargetProviderInterface
{
  /**
   * getTargets
   *
   * @return list<Target>
   */
  public function getTargets(): array;
}
