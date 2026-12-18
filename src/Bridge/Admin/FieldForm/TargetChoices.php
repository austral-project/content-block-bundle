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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm;

use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Target\TargetEntities;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Target Choices.
 *
 * The entities offered by the pickers of the admin: the targets with object: true (fields "object" and "objects") and
 * the targets with link: true (internal links of the wysiwyg texts), only the enabled ones (TargetEntities: one query
 * by class of target and by request, shared by the many pickers of a page).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TargetChoices
{
  /**
   * TargetChoices constructor
   *
   * @param ContentBlockTargets $targets
   * @param TargetEntities      $entities
   * @param TranslatorInterface $translator
   */
  public function __construct(
    private readonly ContentBlockTargets $targets,
    private readonly TargetEntities $entities,
    private readonly TranslatorInterface $translator,
  ) {
  }

  /**
   * objectTargets
   * The targets with object: true, by class: the label of their entity in the admin.
   *
   * @return array<class-string, string>
   */
  public function objectTargets(): array
  {
    $targets = [];
    foreach ($this->targets->all() as $target)
    {
      if ($target->object)
      {
        $targets[$target->class] = $this->label($target);
      }
    }

    return $targets;
  }

  /**
   * objectChoices
   * The entities of the fields "object" / "objects": label => id when the field has an entityClass, else
   * label of the target => [label => "<short classname>:<id>"].
   *
   * @param string|null $entityClass option entityClass of the field (class, short name or slugger)
   *
   * @return array<string, string|array<string, string>>
   */
  public function objectChoices(?string $entityClass): array
  {
    if (null !== $entityClass && '' !== $entityClass)
    {
      $target = $this->targets->forObject($entityClass);

      return null !== $target ? array_flip($this->entities->labels($target)) : [];
    }
    $choices = [];
    foreach ($this->targets->all() as $target)
    {
      if ($target->object)
      {
        $choices[$this->label($target)] = $this->keyedChoices($target);
      }
    }

    return $choices;
  }

  /**
   * linkChoices
   * The entities that can be the target of an internal link: label of the target => [label => "<short classname>:<id>"]
   * (the key stored unsigned in ComponentValue::linkEntityKey).
   *
   * @return array<string, array<string, string>>
   */
  public function linkChoices(): array
  {
    $choices = [];
    foreach ($this->targets->all() as $target)
    {
      if ($target->link)
      {
        $choices[$this->label($target)] = $this->keyedChoices($target);
      }
    }

    return $choices;
  }

  /**
   * keyedChoices
   *
   * @param Target $target
   *
   * @return array<string, string> label => "<short classname>:<id>"
   */
  private function keyedChoices(Target $target): array
  {
    $choices = [];
    foreach ($this->entities->labels($target) as $id => $label)
    {
      // Two entities with the same label stay two choices
      $choices[isset($choices[$label]) ? "{$label} ({$id})" : $label] = "{$target->getShortName()}:{$id}";
    }

    return $choices;
  }

  /**
   * label
   *
   * @param Target $target
   *
   * @return string
   */
  private function label(Target $target): string
  {
    return null !== $target->label && '' !== $target->label ? $this->translator->trans($target->label, [], 'austral') : $target->getShortName();
  }
}
