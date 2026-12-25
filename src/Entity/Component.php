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

namespace Austral\ContentBlockBundle\Entity;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Component Entity.
 *
 * A block placed in an area of an owner (objectClassname, objectId, area). The values of its fields are the
 * ComponentValue entities, all attached to the block (rows of the lists and groups included), so that the blocks of
 * an owner and their values are loaded in two queries.
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
#[ORM\Index(name: 'austral_content_block_component_owner', columns: ['object_classname', 'object_id', 'area'])]
abstract class Component extends Entity implements ComponentInterface
{
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'object_classname', type: 'string', length: 255, nullable: true)]
  protected ?string $objectClassname = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'object_id', type: 'string', length: 255, nullable: true)]
  protected ?string $objectId = null;

  /**
   * @var string
   */
  #[ORM\Column(name: 'area', type: 'string', length: 255, nullable: false, options: ['default' => ComponentsInterface::DEFAULT_AREA])]
  protected string $area = ComponentsInterface::DEFAULT_AREA;

  /**
   * @var ComponentInterface|null
   */
  #[ORM\ManyToOne(targetEntity: ComponentInterface::class, inversedBy: 'children')]
  #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
  protected ?ComponentInterface $parent = null;

  /**
   * @var Collection<int, ComponentInterface>
   */
  #[ORM\OneToMany(targetEntity: ComponentInterface::class, mappedBy: 'parent', cascade: ['persist', 'remove'])]
  #[ORM\OrderBy(['position' => 'ASC'])]
  protected Collection $children;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'slot', type: 'string', length: 255, nullable: true)]
  protected ?string $slot = null;

  /**
   * @var int|null
   */
  #[ORM\Column(name: 'position', type: 'integer', nullable: true, options: ['default' => 0])]
  protected ?int $position = 0;

  /**
   * @var EditorComponentInterface|null
   */
  #[ORM\ManyToOne(targetEntity: EditorComponentInterface::class)]
  #[ORM\JoinColumn(name: 'editor_component_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
  protected ?EditorComponentInterface $editorComponent = null;

  /**
   * @var LibraryInterface|null
   */
  #[ORM\ManyToOne(targetEntity: LibraryInterface::class)]
  #[ORM\JoinColumn(name: 'library_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
  protected ?LibraryInterface $library = null;

  /**
   * @var Collection<int, ComponentValueInterface>
   */
  #[ORM\OneToMany(targetEntity: ComponentValueInterface::class, mappedBy: 'component', cascade: ['persist', 'remove'], orphanRemoval: true)]
  #[ORM\OrderBy(['position' => 'ASC'])]
  protected Collection $componentValues;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'variant', type: 'string', length: 255, nullable: true)]
  protected ?string $variant = null;

  /**
   * @var array<string, string|array<string, string>>
   */
  #[ORM\Column(name: 'styles', type: 'json', nullable: false)]
  protected array $styles = [];

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'anchor', type: 'string', length: 255, nullable: true)]
  protected ?string $anchor = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'css_class', type: 'string', length: 255, nullable: true)]
  protected ?string $cssClass = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_enabled', type: 'boolean', nullable: false, options: ['default' => true])]
  protected bool $isEnabled = true;

  /**
   * Component constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->children = new ArrayCollection();
    $this->componentValues = new ArrayCollection();
  }

  /**
   * The copy has neither children nor values: the collections of the original stay its own.
   *
   * @return void
   */
  public function __clone()
  {
    $this->children = new ArrayCollection();
    $this->componentValues = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectClassname(): ?string
  {
    return $this->objectClassname;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectClassname(?string $objectClassname): static
  {
    $this->objectClassname = $objectClassname;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectId(): ?string
  {
    return $this->objectId;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectId(?string $objectId): static
  {
    $this->objectId = $objectId;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getArea(): string
  {
    return $this->area;
  }

  /**
   * {@inheritDoc}
   */
  public function setArea(string $area): static
  {
    $this->area = $area;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getParent(): ?ComponentInterface
  {
    return $this->parent;
  }

  /**
   * {@inheritDoc}
   */
  public function setParent(?ComponentInterface $parent): static
  {
    $this->parent = $parent;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getChildren(): Collection
  {
    return $this->children;
  }

  /**
   * {@inheritDoc}
   */
  public function addChild(ComponentInterface $child, ?string $slot = null): static
  {
    $child->setParent($this);
    $child->setSlot($slot);
    $child->setArea($this->area);
    $child->setObjectClassname($this->objectClassname);
    $child->setObjectId($this->objectId);
    if (!$this->children->contains($child))
    {
      $this->children->add($child);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removeChild(ComponentInterface $child): static
  {
    if ($this->children->removeElement($child))
    {
      $child->setParent(null);
      $child->setSlot(null);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSlot(): ?string
  {
    return $this->slot;
  }

  /**
   * {@inheritDoc}
   */
  public function setSlot(?string $slot): static
  {
    $this->slot = $slot;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getPosition(): int
  {
    return (int) $this->position;
  }

  /**
   * {@inheritDoc}
   */
  public function setPosition(int $position): static
  {
    $this->position = $position;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getEditorComponent(): ?EditorComponentInterface
  {
    return $this->editorComponent;
  }

  /**
   * {@inheritDoc}
   */
  public function setEditorComponent(?EditorComponentInterface $editorComponent): static
  {
    $this->editorComponent = $editorComponent;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLibrary(): ?LibraryInterface
  {
    return $this->library;
  }

  /**
   * {@inheritDoc}
   */
  public function setLibrary(?LibraryInterface $library): static
  {
    $this->library = $library;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function isLibraryBlock(): bool
  {
    return null !== $this->library;
  }

  /**
   * {@inheritDoc}
   */
  public function getComponentValues(): Collection
  {
    return $this->componentValues;
  }

  /**
   * {@inheritDoc}
   */
  public function getRootValues(): array
  {
    $values = array_values($this->componentValues->filter(
      static fn (ComponentValueInterface $value): bool => null === $value->getParent()
    )->toArray());
    usort($values, static fn (ComponentValueInterface $a, ComponentValueInterface $b): int => $a->getPosition() <=> $b->getPosition());

    return $values;
  }

  /**
   * {@inheritDoc}
   */
  public function addComponentValue(ComponentValueInterface $componentValue): static
  {
    $componentValue->setComponent($this);
    if (!$this->componentValues->contains($componentValue))
    {
      $this->componentValues->add($componentValue);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removeComponentValue(ComponentValueInterface $componentValue): static
  {
    $this->componentValues->removeElement($componentValue);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getVariant(): ?string
  {
    return $this->variant;
  }

  /**
   * {@inheritDoc}
   */
  public function setVariant(?string $variant): static
  {
    $this->variant = $variant;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getStyles(): array
  {
    return $this->styles;
  }

  /**
   * {@inheritDoc}
   */
  public function setStyles(array $styles): static
  {
    $this->styles = $styles;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getStyle(string $axis, ?string $breakpoint = null, array $breakpoints = []): ?string
  {
    $value = $this->styles[$axis] ?? null;
    if (!\is_array($value))
    {
      return $value;
    }
    if (null !== $breakpoint)
    {
      // Mobile first: the breakpoint, then the lower ones when their order is known
      $position = array_search($breakpoint, $breakpoints, true);
      $candidates = false === $position ? [$breakpoint] : array_reverse(\array_slice($breakpoints, 0, $position + 1));
      foreach ($candidates as $candidate)
      {
        if (isset($value[$candidate]))
        {
          return $value[$candidate];
        }
      }
    }

    return $value[ComponentInterface::BASE_BREAKPOINT] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function setStyle(string $axis, ?string $value, ?string $breakpoint = null): static
  {
    $values = $this->styles[$axis] ?? [];
    $values = \is_array($values) ? $values : [ComponentInterface::BASE_BREAKPOINT => $values];
    $key = $breakpoint ?? ComponentInterface::BASE_BREAKPOINT;
    if (null === $value)
    {
      unset($values[$key]);
    }
    else
    {
      $values[$key] = $value;
    }
    if ([] === $values)
    {
      unset($this->styles[$axis]);
    }
    elseif ([ComponentInterface::BASE_BREAKPOINT] === array_keys($values))
    {
      // A single value is stored as a string: {"color": "primary"}
      $this->styles[$axis] = $values[ComponentInterface::BASE_BREAKPOINT];
    }
    else
    {
      $this->styles[$axis] = $values;
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getAnchor(): ?string
  {
    return $this->anchor;
  }

  /**
   * {@inheritDoc}
   */
  public function setAnchor(?string $anchor): static
  {
    $this->anchor = $anchor;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getCssClass(): ?string
  {
    return $this->cssClass;
  }

  /**
   * {@inheritDoc}
   */
  public function setCssClass(?string $cssClass): static
  {
    $this->cssClass = $cssClass;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsEnabled(): bool
  {
    return $this->isEnabled;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsEnabled(bool $isEnabled): static
  {
    $this->isEnabled = $isEnabled;

    return $this;
  }
}
