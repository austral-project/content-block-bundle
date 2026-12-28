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
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral EditorComponent Entity.
 *
 * The JSON columns replace the PHP objects serialised by 3.x (themes, options, layouts, sizes, restrictions): see
 * EditorComponentInterface for their shapes. The slots of a layout block are its group fields that can receive blocks
 * (getSlots() reads them in the tree of the fields; no column). Deleting a component still used by blocks is refused
 * (DoctrineListener, foreign key ON DELETE RESTRICT).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements FileInterface<T>
 *
 * @use EntityFileTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class EditorComponent extends Entity implements EditorComponentInterface, FileInterface
{
  /** @use EntityFileTrait<T> */
  use EntityFileTrait;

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
  #[ORM\Column(name: 'keyname', type: 'string', length: 255, nullable: true)]
  protected ?string $keyname = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: false)]
  protected ?string $name = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'description', type: 'string', length: EditorComponentInterface::DESCRIPTION_MAX_LENGTH, nullable: true)]
  protected ?string $description = null;

  /**
   * @var string
   */
  #[ORM\Column(name: 'category', type: 'string', length: 255, nullable: false, options: ['default' => 'default'])]
  protected string $category = 'default';

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'image', type: 'string', length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'editor_component')]
  protected ?string $image = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'graphicItem', type: 'string', length: 255, nullable: true)]
  protected ?string $graphicItem = null;

  /**
   * @var bool|null
   */
  #[ORM\Column(name: 'is_container', type: 'boolean', nullable: true, options: ['default' => false])]
  protected ?bool $isContainer = false;

  /**
   * @var bool|null
   */
  #[ORM\Column(name: 'is_enabled', type: 'boolean', nullable: true, options: ['default' => true])]
  protected ?bool $isEnabled = true;

  /**
   * @var int|null
   */
  #[ORM\Column(name: 'position', type: 'integer', nullable: true, options: ['default' => 0])]
  protected ?int $position = 0;

  /**
   * @var array<string, string|true>
   */
  #[ORM\Column(name: 'templates', type: 'json', nullable: false)]
  protected array $templates = [];

  /**
   * @var Collection<int, EditorComponentTypeInterface>
   */
  #[ORM\OneToMany(targetEntity: EditorComponentTypeInterface::class, mappedBy: 'editorComponent', cascade: ['persist', 'remove'], orphanRemoval: true)]
  #[ORM\OrderBy(['position' => 'ASC'])]
  protected Collection $fields;

  /**
   * @var array<string, array{label: string, default: bool}>
   */
  #[ORM\Column(name: 'variants', type: 'json', nullable: false)]
  protected array $variants = [];

  /**
   * @var array<string, array{values: array<string, string>, default: string|null}>
   */
  #[ORM\Column(name: 'style_axes', type: 'json', nullable: false)]
  protected array $styleAxes = [];

  /**
   * @var array<string, mixed>
   */
  #[ORM\Column(name: 'accepts', type: 'json', nullable: false)]
  protected array $accepts = [];

  /**
   * @var array<int, array{value: string, condition: string, area: string}>
   */
  #[ORM\Column(name: 'restrictions', type: 'json', nullable: false)]
  protected array $restrictions = [];

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'data_provider', type: 'string', length: 255, nullable: true)]
  protected ?string $dataProvider = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'render_cache', type: 'boolean', nullable: false, options: ['default' => false])]
  protected bool $renderCache = false;

  /**
   * @var array<string, array{name?: string, description?: string, variants?: array<string, string>}>|null null for a row added before the column (no translation)
   */
  #[ORM\Column(name: 'translations', type: 'json', nullable: true)]
  protected ?array $translations = [];

  /**
   * EditorComponent constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->fields = new ArrayCollection();
  }

  /**
   * The copy has no fields: the collection of the original stays its own.
   *
   * @return void
   */
  public function __clone()
  {
    $this->fields = new ArrayCollection();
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
  public function getKeyname(): ?string
  {
    return $this->keyname;
  }

  /**
   * {@inheritDoc}
   */
  public function setKeyname(?string $keyname): static
  {
    $this->keyname = null !== $keyname ? $this->keynameGenerator($keyname) : null;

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
  public function getDescription(): ?string
  {
    return $this->description;
  }

  /**
   * {@inheritDoc}
   */
  public function setDescription(?string $description): static
  {
    $description = null !== $description ? trim($description) : null;
    $this->description = '' !== $description ? $description : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getCategory(): string
  {
    return $this->category;
  }

  /**
   * {@inheritDoc}
   */
  public function setCategory(string $category): static
  {
    $this->category = $category;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getImage(): ?string
  {
    return $this->image;
  }

  /**
   * {@inheritDoc}
   */
  public function setImage(?string $image): static
  {
    $this->image = $image;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getGraphicItem(): ?string
  {
    return $this->graphicItem;
  }

  /**
   * {@inheritDoc}
   */
  public function setGraphicItem(?string $graphicItem): static
  {
    $this->graphicItem = $graphicItem;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsContainer(): bool
  {
    return (bool) $this->isContainer;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsContainer(bool $isContainer): static
  {
    $this->isContainer = $isContainer;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getIsEnabled(): bool
  {
    return (bool) $this->isEnabled;
  }

  /**
   * {@inheritDoc}
   */
  public function setIsEnabled(bool $isEnabled): static
  {
    $this->isEnabled = $isEnabled;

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
  public function getTemplates(): array
  {
    return $this->templates;
  }

  /**
   * {@inheritDoc}
   */
  public function setTemplates(array $templates): static
  {
    $this->templates = [];
    foreach ($templates as $channel => $template)
    {
      $this->setTemplate($channel, $template);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTemplate(string $channel): ?string
  {
    $template = $this->templates[$channel] ?? null;

    return \is_string($template) ? $template : null;
  }

  /**
   * {@inheritDoc}
   */
  public function setTemplate(string $channel, string|bool|null $template): static
  {
    if (true === $template)
    {
      $this->templates[$channel] = true;
    }
    elseif (!\is_string($template) || '' === trim($template))
    {
      unset($this->templates[$channel]);
    }
    else
    {
      $this->templates[$channel] = trim($template);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function hasTemplate(string $channel): bool
  {
    return isset($this->templates[$channel]);
  }

  /**
   * {@inheritDoc}
   */
  public function getFields(): Collection
  {
    return $this->fields;
  }

  /**
   * {@inheritDoc}
   */
  public function getRootFields(): array
  {
    $fields = array_values($this->fields->filter(
      static fn (EditorComponentTypeInterface $field): bool => null === $field->getParent()
    )->toArray());
    usort($fields, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());

    return $fields;
  }

  /**
   * {@inheritDoc}
   */
  public function addField(EditorComponentTypeInterface $field): static
  {
    $field->setEditorComponent($this);
    if (!$this->fields->contains($field))
    {
      $this->fields->add($field);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removeField(EditorComponentTypeInterface $field): static
  {
    $this->fields->removeElement($field);

    return $this;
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
    $this->variants = $variants;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getDefaultVariant(): ?string
  {
    foreach ($this->variants as $keyname => $variant)
    {
      if ($variant['default'])
      {
        return $keyname;
      }
    }

    return array_key_first($this->variants);
  }

  /**
   * {@inheritDoc}
   */
  public function getStyleAxes(): array
  {
    return $this->styleAxes;
  }

  /**
   * {@inheritDoc}
   */
  public function setStyleAxes(array $styleAxes): static
  {
    $this->styleAxes = $styleAxes;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getSlots(): array
  {
    $slots = [];
    $this->collectSlots($this->getRootFields(), $slots);

    return $slots;
  }

  /**
   * {@inheritDoc}
   */
  public function isLayout(): bool
  {
    return [] !== $this->getSlots();
  }

  /**
   * collectSlots
   * The slot groups of a level of the tree of the fields and of the groups below it (not in a list: a list repeats
   * its rows), in the order of the fields; the first group of a keyname wins (the admin refuses two).
   *
   * @param list<EditorComponentTypeInterface>  $fields
   * @param array<string, array<string, mixed>> $slots
   *
   * @return void
   */
  private function collectSlots(array $fields, array &$slots): void
  {
    foreach ($fields as $field)
    {
      if (GroupType::getName() !== $field->getType())
      {
        continue;
      }
      $keyname = (string) $field->getKeyname();
      if ('' !== $keyname && GroupType::isSlot($field) && !isset($slots[$keyname]))
      {
        $slots[$keyname] = ['label' => '' !== (string) $field->getName() ? (string) $field->getName() : $keyname, 'accepts' => GroupType::slotAccepts($field)];
      }
      $children = array_values($field->getChildren()->toArray());
      usort($children, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());
      $this->collectSlots($children, $slots);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function getAccepts(): array
  {
    return $this->accepts;
  }

  /**
   * {@inheritDoc}
   */
  public function setAccepts(array $accepts): static
  {
    $this->accepts = $accepts;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRestrictions(): array
  {
    return $this->restrictions;
  }

  /**
   * {@inheritDoc}
   */
  public function setRestrictions(array $restrictions): static
  {
    $this->restrictions = array_values($restrictions);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getDataProvider(): ?string
  {
    return $this->dataProvider;
  }

  /**
   * {@inheritDoc}
   */
  public function setDataProvider(?string $dataProvider): static
  {
    $this->dataProvider = $dataProvider ?: null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRenderCache(): bool
  {
    return $this->renderCache;
  }

  /**
   * {@inheritDoc}
   */
  public function setRenderCache(bool $renderCache): static
  {
    $this->renderCache = $renderCache;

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
}
