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

namespace Austral\ContentBlockBundle\Link\Selector;

use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Target\TargetEntities;
use Austral\ContentBlockBundle\Value\Link;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Target Link Selector Provider.
 *
 * The groups of the selector of the internal links given by content-block: one group by target with link: true (id:
 * its short classname, label: the label of the attribute ContentBlockTarget), its enabled entities as a flat list,
 * without URL (TargetEntities). Priority 0: a provider with a higher priority replaces a group with the same id
 * (website-bundle replaces "Page" by the tree of the pages of each site).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TargetLinkSelectorProvider implements LinkSelectorProviderInterface
{
  /**
   * TargetLinkSelectorProvider constructor
   *
   * @param ContentBlockTargets      $targets
   * @param TargetEntities           $entities
   * @param TranslatorInterface|null $translator the label of a target is not translated without translator
   */
  public function __construct(
    private readonly ContentBlockTargets $targets,
    private readonly TargetEntities $entities,
    private readonly ?TranslatorInterface $translator = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function groups(): iterable
  {
    foreach ($this->targets->all() as $target)
    {
      if ($target->link)
      {
        yield new LinkSelectorGroup($target->getShortName(), $this->label($target));
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function items(string $group, ?string $parent = null, ?string $search = null): iterable
  {
    $target = $this->targets->forLink($group);
    if (null === $target || null !== $parent)
    {
      return;
    }
    $search = null !== $search ? mb_strtolower($search) : null;
    foreach ($this->entities->choosable($target) as $id => $label)
    {
      if (null === $search || str_contains(mb_strtolower($label), $search))
      {
        yield $this->item($target, (string) $id, $label);
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function describe(string $key): ?LinkSelectorItem
  {
    if (1 !== preg_match(Link::ENTITY_KEY_PATTERN, $key, $parts) || null === ($target = $this->targets->forLink($parts[1])))
    {
      return null;
    }
    $label = $this->entities->label($target, $parts[2]);

    return null !== $label ? $this->item($target, $parts[2], $label) : null;
  }

  /**
   * label
   * The label of the attribute ContentBlockTarget (translated, domain austral), its short classname without label.
   *
   * @param Target $target
   *
   * @return string
   */
  private function label(Target $target): string
  {
    if (null === $target->label || '' === $target->label)
    {
      return $target->getShortName();
    }

    return null !== $this->translator ? $this->translator->trans($target->label, [], 'austral') : $target->label;
  }

  /**
   * item
   *
   * @param Target $target
   * @param string $id
   * @param string $label
   *
   * @return LinkSelectorItem
   */
  private function item(Target $target, string $id, string $label): LinkSelectorItem
  {
    return new LinkSelectorItem("{$target->getShortName()}:{$id}", $label);
  }
}
