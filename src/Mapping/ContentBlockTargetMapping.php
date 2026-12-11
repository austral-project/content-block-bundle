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

namespace Austral\ContentBlockBundle\Mapping;

use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\EntityBundle\Mapping\EntityClassMapping;

/**
 * Austral ContentBlockTarget Mapping.
 *
 * The attribute ContentBlockTarget of an entity, kept in its mapping of entity-bundle (EntityMappingListener).
 *
 * @template T of object
 *
 * @extends EntityClassMapping<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockTargetMapping extends EntityClassMapping
{
  /**
   * ContentBlockTargetMapping constructor
   *
   * @param ContentBlockTarget $target
   */
  public function __construct(public readonly ContentBlockTarget $target)
  {
  }
}
