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

use Austral\ContentBlockBundle\Mapping\ContentBlockTargetMapping;
use Austral\EntityBundle\Mapping\Mapping;

/**
 * Austral Mapping Target Provider.
 *
 * The entities with the attribute ContentBlockTarget, read in the mapping of entity-bundle (EntityMappingListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class MappingTargetProvider implements TargetProviderInterface
{
  /**
   * MappingTargetProvider constructor
   *
   * @param Mapping<object> $mapping
   */
  public function __construct(private readonly Mapping $mapping)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getTargets(): array
  {
    $targets = [];
    foreach ($this->mapping->getEntitiesMapping() as $entityMapping)
    {
      $classMapping = $entityMapping->getEntityClassMapping(ContentBlockTargetMapping::class);
      if ($classMapping instanceof ContentBlockTargetMapping && class_exists($entityMapping->entityClass))
      {
        $targets[] = Target::fromAttribute($entityMapping->entityClass, $entityMapping->slugger, $classMapping->target);
      }
    }

    return $targets;
  }
}
