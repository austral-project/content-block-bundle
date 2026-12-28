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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Write;

use Austral\ContentBlockBundle\Bridge\Mcp\Schema\ValueSchemaFactory;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Target\TargetEntities;
use Austral\McpBundle\Exception\McpToolException;

/**
 * Austral Target References.
 *
 * The references sent by the AI to the entities of the targets ("<Class>:<id>", the short classname of the target, as
 * the MCP tools read them): an object of the fields "object" / "objects" (targets with object: true) and an internal
 * link (targets with link: true: a button, a link of a wysiwyg). A reference already stored in the value is kept as it
 * is, as the admin keeps an entity already chosen (even disabled since, or out of the scopes of the user); a new
 * reference must be an enabled entity that the user may choose in the admin (TargetEntities::choosable(), the scopes
 * of the targets). An entity that does not exist and one that the user may not choose give the same error.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class TargetReferences
{
  /**
   * TargetReferences constructor
   *
   * @param ContentBlockTargets $targets
   * @param TargetEntities      $entities
   */
  public function __construct(
    private readonly ContentBlockTargets $targets,
    private readonly TargetEntities $entities,
  ) {
  }

  /**
   * object
   * The value of an object in the form of a field "object" / "objects": its id when the field has a class of objects
   * (option entityClass), "<Class>:<id>" otherwise.
   *
   * @param mixed        $reference   "<Class>:<id>"
   * @param string|null  $entityClass class of the objects of the field (ObjectType::entityClass())
   * @param list<string> $kept        references stored in the field, "<Class>:<id>"
   *
   * @return string
   *
   * @throws McpToolException when the class of the reference is not the class of the objects of the field
   */
  public function object(mixed $reference, ?string $entityClass, array $kept): string
  {
    if (\is_string($reference) && \in_array($reference, $kept, true))
    {
      return null !== $entityClass ? substr($reference, (int) strpos($reference, ':') + 1) : $reference;
    }
    [$target, $id] = $this->parse($reference, false);
    if (null !== $entityClass && $target->class !== $this->targets->forObject($entityClass)?->class)
    {
      throw new McpToolException('content_block.mcp.errors.reference_class', ['%reference%' => (string) $reference, '%class%' => $this->shortName($entityClass)]);
    }
    $this->check($target, $id);

    return null !== $entityClass ? $id : "{$target->getShortName()}:{$id}";
  }

  /**
   * link
   * The key of an internal link as stored: "<Class>:<id>".
   *
   * @param mixed        $reference "<Class>:<id>"
   * @param list<string> $kept      links stored in the value, "<Class>:<id>"
   *
   * @return string
   */
  public function link(mixed $reference, array $kept): string
  {
    if (\is_string($reference) && \in_array($reference, $kept, true))
    {
      return $reference;
    }
    [$target, $id] = $this->parse($reference, true);
    $this->check($target, $id);

    return "{$target->getShortName()}:{$id}";
  }

  /**
   * parse
   *
   * @param mixed $reference
   * @param bool  $link      a target of the links, of the objects otherwise
   *
   * @return array{0: Target, 1: string}
   *
   * @throws McpToolException when the reference is not valid or its class is not a target
   */
  private function parse(mixed $reference, bool $link): array
  {
    if (!\is_string($reference) || 1 !== preg_match('/'.ValueSchemaFactory::REFERENCE_PATTERN.'/', $reference))
    {
      throw new McpToolException('content_block.mcp.errors.reference_invalid', ['%reference%' => \is_scalar($reference) ? (string) $reference : '']);
    }
    [$class, $id] = explode(':', $reference, 2);
    $target = $link ? $this->targets->forLink($class) : $this->targets->forObject($class);
    if (null === $target)
    {
      throw new McpToolException($link ? 'content_block.mcp.errors.reference_not_link' : 'content_block.mcp.errors.reference_not_object', ['%reference%' => $reference]);
    }

    return [$target, $id];
  }

  /**
   * check
   * The entity is enabled, and the user may choose it.
   *
   * @param Target $target
   * @param string $id
   *
   * @return void
   *
   * @throws McpToolException when the entity does not exist, is not enabled, or the user may not choose it: the same
   *                          error
   */
  private function check(Target $target, string $id): void
  {
    if (!\array_key_exists($id, $this->entities->choosable($target)))
    {
      throw new McpToolException('content_block.mcp.errors.reference_unavailable', ['%reference%' => "{$target->getShortName()}:{$id}"]);
    }
  }

  /**
   * shortName
   *
   * @param string $class
   *
   * @return string
   */
  private function shortName(string $class): string
  {
    return $this->targets->forObject($class)?->getShortName() ?? substr((string) strrchr('\\'.$class, '\\'), 1);
  }
}
