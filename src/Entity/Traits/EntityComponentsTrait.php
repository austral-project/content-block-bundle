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

namespace Austral\ContentBlockBundle\Entity\Traits;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Entity Components Trait.
 *
 * Implements ComponentsInterface: the blocks of the owner by area, and the date of their last change (column
 * components_updated). The channel is "web": override getContentBlockChannel() for another channel.
 *
 * @phpstan-require-implements ComponentsInterface
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait EntityComponentsTrait
{
  /**
   * @var \DateTimeInterface|null
   */
  #[ORM\Column(name: 'components_updated', type: 'datetime', nullable: true)]
  protected ?\DateTimeInterface $componentsUpdated = null;

  /**
   * @var array<string, array<string, ComponentInterface>>
   */
  protected array $components = [];

  /**
   * @var array<string, ComponentInterface>
   */
  protected array $componentsRemoved = [];

  /**
   * {@inheritDoc}
   */
  public function getContentBlockChannel(): string
  {
    return ComponentsInterface::DEFAULT_CHANNEL;
  }

  /**
   * {@inheritDoc}
   */
  public function getComponents(): array
  {
    return $this->components;
  }

  /**
   * {@inheritDoc}
   */
  public function getComponentsByArea(string $area = ComponentsInterface::DEFAULT_AREA): array
  {
    return $this->components[$area] ?? [];
  }

  /**
   * {@inheritDoc}
   */
  public function getComponentsAreas(): array
  {
    return array_keys($this->components);
  }

  /**
   * {@inheritDoc}
   */
  public function setComponents(array $components, bool $updated = true): static
  {
    $this->components = $components;
    if ($updated)
    {
      $this->componentsUpdated = new \DateTime();
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function addComponent(string $area, ComponentInterface $component): static
  {
    $component->setArea($area);
    $component->setObjectId($this->getId());
    $component->setObjectClassname($this->getClassname());
    $this->components[$area][$component->getId()] = $component;
    unset($this->componentsRemoved[$component->getId()]);
    $this->componentsUpdated = new \DateTime();

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removeComponent(string $area, ComponentInterface $component): static
  {
    if (isset($this->components[$area][$component->getId()]))
    {
      unset($this->components[$area][$component->getId()]);
      $this->componentsRemoved[$component->getId()] = $component;
      $this->componentsUpdated = new \DateTime();
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getComponentsRemoved(): array
  {
    return $this->componentsRemoved;
  }

  /**
   * {@inheritDoc}
   */
  public function getComponentsUpdated(): ?\DateTimeInterface
  {
    return $this->componentsUpdated;
  }

  /**
   * {@inheritDoc}
   */
  public function setComponentsUpdated(\DateTimeInterface $componentsUpdated): static
  {
    $this->componentsUpdated = $componentsUpdated;

    return $this;
  }
}
