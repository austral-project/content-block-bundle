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

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral EditorComponentType Entity.
 *
 * A field of an EditorComponent. The options replace the column "parameters" of 3.x, the variants its key
 * "layoutChoiceViewKeyname" and isRequired its key "isRequired". The role JSON-LD (column json_ld_role, a value of
 * JsonLdRole) is read by the bridge of seo-bundle.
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
abstract class EditorComponentType extends Entity implements EditorComponentTypeInterface
{
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var EditorComponentInterface|null
   */
  #[ORM\ManyToOne(targetEntity: EditorComponentInterface::class, inversedBy: 'fields')]
  #[ORM\JoinColumn(name: 'editor_component_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
  protected ?EditorComponentInterface $editorComponent = null;

  /**
   * @var EditorComponentTypeInterface|null
   */
  #[ORM\ManyToOne(targetEntity: EditorComponentTypeInterface::class, inversedBy: 'children')]
  #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
  protected ?EditorComponentTypeInterface $parent = null;

  /**
   * @var Collection<int, EditorComponentTypeInterface>
   */
  #[ORM\OneToMany(targetEntity: EditorComponentTypeInterface::class, mappedBy: 'parent', cascade: ['persist', 'remove'])]
  #[ORM\OrderBy(['position' => 'ASC'])]
  protected Collection $children;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'keyname', type: 'string', length: 255, nullable: false)]
  protected ?string $keyname = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: false)]
  protected ?string $name = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'type', type: 'string', length: 255, nullable: false)]
  protected ?string $type = null;

  /**
   * @var array<string, mixed>
   */
  #[ORM\Column(name: 'options', type: 'json', nullable: false)]
  protected array $options = [];

  /**
   * @var array<int, string>
   */
  #[ORM\Column(name: 'variants', type: 'json', nullable: false)]
  protected array $variants = [];

  /**
   * @var int|null
   */
  #[ORM\Column(name: 'position', type: 'integer', nullable: true, options: ['default' => 0])]
  protected ?int $position = 0;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_required', type: 'boolean', nullable: false, options: ['default' => false])]
  protected bool $isRequired = false;

  /**
   * @var array<string, array{name?: string, choices?: array<string, string>}>|null null for a row added before the column (no translation)
   */
  #[ORM\Column(name: 'translations', type: 'json', nullable: true)]
  protected ?array $translations = [];

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'json_ld_role', type: 'string', length: 32, nullable: true)]
  protected ?string $jsonLdRole = null;

  /**
   * EditorComponentType constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->children = new ArrayCollection();
  }

  /**
   * The copy has no children: the collection of the original stays its own.
   *
   * @return void
   */
  public function __clone()
  {
    $this->children = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return (string) $this->name;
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
  public function getParent(): ?EditorComponentTypeInterface
  {
    return $this->parent;
  }

  /**
   * {@inheritDoc}
   */
  public function setParent(?EditorComponentTypeInterface $parent): static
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
  public function addChild(EditorComponentTypeInterface $child): static
  {
    $child->setParent($this);
    $this->editorComponent?->addField($child);
    if (!$this->children->contains($child))
    {
      $this->children->add($child);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removeChild(EditorComponentTypeInterface $child): static
  {
    if ($this->children->removeElement($child))
    {
      $child->setParent(null);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getKeyname(): ?string
  {
    return $this->keyname;
  }

  /**
   * {@inheritDoc}
   */
  public function setKeyname(?string $keyname): static
  {
    $this->keyname = $keyname;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): ?string
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function setName(?string $name): static
  {
    $this->name = $name;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getType(): ?string
  {
    return $this->type;
  }

  /**
   * {@inheritDoc}
   */
  public function setType(?string $type): static
  {
    $this->type = $type;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getOptions(): array
  {
    return $this->options;
  }

  /**
   * {@inheritDoc}
   */
  public function setOptions(array $options): static
  {
    $this->options = $options;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getOption(string $key, mixed $default = null): mixed
  {
    return $this->options[$key] ?? $default;
  }

  /**
   * {@inheritDoc}
   */
  public function getVariants(): array
  {
    return $this->variants;
  }

  /**
   * {@inheritDoc}
   */
  public function setVariants(array $variants): static
  {
    $this->variants = array_values(array_unique($variants));

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function isVisibleInVariant(?string $variant): bool
  {
    return [] === $this->variants || (null !== $variant && \in_array($variant, $this->variants, true));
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
  public function getIsRequired(): bool
  {
    return $this->isRequired;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsRequired(bool $isRequired): static
  {
    $this->isRequired = $isRequired;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslations(): array
  {
    return $this->translations ?? [];
  }

  /**
   * {@inheritDoc}
   */
  public function setTranslations(array $translations): static
  {
    $this->translations = $translations;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getJsonLdRole(): ?string
  {
    return $this->jsonLdRole;
  }

  /**
   * {@inheritDoc}
   */
  public function setJsonLdRole(?string $jsonLdRole): static
  {
    $this->jsonLdRole = null !== $jsonLdRole && '' !== $jsonLdRole ? $jsonLdRole : null;

    return $this;
  }
}
