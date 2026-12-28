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

namespace Austral\ContentBlockBundle\Bridge\Mcp;

use Austral\ContentBlockBundle\Bridge\Mcp\Action\BlocksGetAction;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\McpBundle\Module\Action\McpModuleActionProviderInterface;
use Austral\McpBundle\Module\McpModuleDefinition;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Mcp Blocks Action Provider.
 *
 * The tools of the blocks on the MCP modules whose entities carry blocks (ComponentsInterface), or whose translations
 * carry them: <module>_blocks_get (BlocksGetAction). The class of the entities is read from the mapping of Doctrine,
 * without query; the tool is then given only to the modules whose form has an editor of blocks that they do not exclude
 * (BlocksGetAction::forModule()). "extra_actions": {blocks_get: false} of an MCP module removes it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpBlocksActionProvider implements McpModuleActionProviderInterface
{
  /**
   * Action that reads the blocks of an area of an entity: the tool <module>_blocks_get.
   */
  public const string ACTION_GET = 'blocks_get';

  /**
   * Association of a translated entity (TranslateMasterInterface) to its translations.
   */
  private const string TRANSLATES = 'translates';

  /**
   * McpBlocksActionProvider constructor
   *
   * @param BlocksGetAction        $getAction
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(
    private readonly BlocksGetAction $getAction,
    private readonly EntityManagerInterface $entityManager,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getActions(McpModuleDefinition $definition, string $entityClass): array
  {
    return $this->carriesBlocks($entityClass) ? [self::ACTION_GET => $this->getAction] : [];
  }

  /**
   * carriesBlocks
   * The entities, or their translations, carry blocks.
   *
   * @param class-string $entityClass
   *
   * @return bool
   */
  private function carriesBlocks(string $entityClass): bool
  {
    if (is_a($entityClass, ComponentsInterface::class, true))
    {
      return true;
    }
    if (!is_a($entityClass, TranslateMasterInterface::class, true) || $this->entityManager->getMetadataFactory()->isTransient($entityClass))
    {
      return false;
    }
    $metadata = $this->entityManager->getClassMetadata($entityClass);

    return $metadata->hasAssociation(self::TRANSLATES) && is_a($metadata->getAssociationTargetClass(self::TRANSLATES), ComponentsInterface::class, true);
  }
}
