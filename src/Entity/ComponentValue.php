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
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\Contracts\File\CropperInterface;
use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileCropperTrait;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral ComponentValue Entity.
 *
 * Value of a field in a block. The image and the file are uploaded by entity-file-bundle: the image with the public
 * rule default_image (as in 3.x), the file (documents) with the private rule content_block_file of the bundle
 * (config/austral_entity_file.yaml), sent after a vote on AUSTRAL_FILE_ACCESS (owner: Listener\FileOwnerListener).
 * Their names shown to the visitor and the alt of the image are in data (keys imageReelname, imageAlt… see
 * ComponentValueInterface).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements FileInterface<T>
 * @implements CropperInterface<T>
 *
 * @use EntityFileTrait<T>
 * @use EntityFileCropperTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class ComponentValue extends Entity implements ComponentValueInterface, FileInterface, CropperInterface
{
  /** @use EntityFileTrait<T> */
  use EntityFileTrait;

  /** @use EntityFileCropperTrait<T> */
  use EntityFileCropperTrait;

  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * Null only before the value is attached to a block (the column is NOT NULL).
   *
   * @var ComponentInterface|null
   */
  #[ORM\ManyToOne(targetEntity: ComponentInterface::class, inversedBy: 'componentValues')]
  #[ORM\JoinColumn(name: 'component_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected ?ComponentInterface $component = null;

  /**
   * @var ComponentValueInterface|null
   */
  #[ORM\ManyToOne(targetEntity: ComponentValueInterface::class, inversedBy: 'children')]
  #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
  protected ?ComponentValueInterface $parent = null;

  /**
   * @var Collection<int, ComponentValueInterface>
   */
  #[ORM\OneToMany(targetEntity: ComponentValueInterface::class, mappedBy: 'parent', cascade: ['persist', 'remove'], orphanRemoval: true)]
  #[ORM\OrderBy(['row' => 'ASC', 'position' => 'ASC'])]
  protected Collection $children;

  /**
   * Column row_index: "row" is a reserved word of MySQL 8.
   *
   * @var int
   */
  #[ORM\Column(name: 'row_index', type: 'integer', nullable: false, options: ['default' => 0])]
  protected int $row = 0;

  /**
   * @var int|null
   */
  #[ORM\Column(name: 'position', type: 'integer', nullable: true, options: ['default' => 0])]
  protected ?int $position = 0;

  /**
   * @var EditorComponentTypeInterface|null
   */
  #[ORM\ManyToOne(targetEntity: EditorComponentTypeInterface::class)]
  #[ORM\JoinColumn(name: 'editor_component_type_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
  protected ?EditorComponentTypeInterface $editorComponentType = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'content', type: 'text', nullable: true)]
  protected ?string $content = null;

  /**
   * @var \DateTimeInterface|null
   */
  #[ORM\Column(name: 'date', type: 'datetime', nullable: true)]
  protected ?\DateTimeInterface $date = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'image', type: 'string', length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'default_image', virtualNameField: 'imageReelname', altField: 'imageAlt')]
  #[AustralFile\ImageSize]
  #[AustralFile\Croppers([new AustralFile\Cropper('desktop'), new AustralFile\Cropper('tablet'), new AustralFile\Cropper('mobile')])]
  protected ?string $image = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'file', type: 'string', length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'content_block_file', virtualNameField: 'fileReelname')]
  protected ?string $file = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'link_type', type: 'string', length: 255, nullable: true)]
  protected ?string $linkType = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'link_url', type: 'string', length: 255, nullable: true)]
  protected ?string $linkUrl = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'link_email', type: 'string', length: 255, nullable: true)]
  protected ?string $linkEmail = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'link_phone', type: 'string', length: 255, nullable: true)]
  protected ?string $linkPhone = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'link_picto', type: 'string', length: 255, nullable: true)]
  protected ?string $linkPicto = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'link_entity_key', type: 'string', length: 255, nullable: true)]
  protected ?string $linkEntityKey = null;

  /**
   * @var array<string, mixed>
   */
  #[ORM\Column(name: 'data', type: 'json', nullable: false)]
  protected array $data = [];

  /**
   * ComponentValue constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->children = new ArrayCollection();
  }

  /**
   * The copy has no rows: the collection of the original stays its own.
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
  public function getComponent(): ComponentInterface
  {
    return $this->component ?? throw new \LogicException(\sprintf('The value "%s" is not attached to a block.', $this->id));
  }

  /**
   * {@inheritDoc}
   */
  public function setComponent(ComponentInterface $component): static
  {
    $this->component = $component;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getParent(): ?ComponentValueInterface
  {
    return $this->parent;
  }

  /**
   * {@inheritDoc}
   */
  public function setParent(?ComponentValueInterface $parent): static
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
  public function addChild(ComponentValueInterface $child, int $row = 0): static
  {
    $child->setParent($this);
    $child->setRow($row);
    $this->component?->addComponentValue($child);
    if (!$this->children->contains($child))
    {
      $this->children->add($child);
    }

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function removeChild(ComponentValueInterface $child): static
  {
    $this->children->removeElement($child);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRows(): array
  {
    $rows = [];
    foreach ($this->children as $child)
    {
      $rows[$child->getRow()][$child->getEditorComponentType()?->getId() ?? $child->getId()] = $child;
    }
    ksort($rows);

    return $rows;
  }

  /**
   * {@inheritDoc}
   */
  public function getRow(): int
  {
    return $this->row;
  }

  /**
   * {@inheritDoc}
   */
  public function setRow(int $row): static
  {
    $this->row = $row;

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
  public function getEditorComponentType(): ?EditorComponentTypeInterface
  {
    return $this->editorComponentType;
  }

  /**
   * {@inheritDoc}
   */
  public function setEditorComponentType(?EditorComponentTypeInterface $editorComponentType): static
  {
    $this->editorComponentType = $editorComponentType;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getContent(): ?string
  {
    return $this->content;
  }

  /**
   * {@inheritDoc}
   */
  public function setContent(?string $content): static
  {
    $this->content = $content;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getDate(): ?\DateTimeInterface
  {
    return $this->date;
  }

  /**
   * {@inheritDoc}
   */
  public function setDate(?\DateTimeInterface $date): static
  {
    // The column type "datetime" stores a mutable date
    $this->date = null !== $date ? \DateTime::createFromInterface($date) : null;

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
  public function getImageReelname(): ?string
  {
    return $this->stringData('imageReelname');
  }

  /**
   * {@inheritDoc}
   */
  public function setImageReelname(?string $imageReelname): static
  {
    return $this->setDataValue('imageReelname', $imageReelname);
  }

  /**
   * {@inheritDoc}
   */
  public function getImageAlt(): ?string
  {
    return $this->stringData('imageAlt');
  }

  /**
   * {@inheritDoc}
   */
  public function setImageAlt(?string $imageAlt): static
  {
    return $this->setDataValue('imageAlt', $imageAlt);
  }

  /**
   * {@inheritDoc}
   */
  public function getFile(): ?string
  {
    return $this->file;
  }

  /**
   * {@inheritDoc}
   */
  public function setFile(?string $file): static
  {
    $this->file = $file;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getFileReelname(): ?string
  {
    return $this->stringData('fileReelname');
  }

  /**
   * {@inheritDoc}
   */
  public function setFileReelname(?string $fileReelname): static
  {
    return $this->setDataValue('fileReelname', $fileReelname);
  }

  /**
   * {@inheritDoc}
   */
  public function getLinkType(): ?string
  {
    return $this->linkType;
  }

  /**
   * {@inheritDoc}
   */
  public function setLinkType(?string $linkType): static
  {
    $this->linkType = $linkType;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLinkUrl(): ?string
  {
    return $this->linkUrl;
  }

  /**
   * {@inheritDoc}
   */
  public function setLinkUrl(?string $linkUrl): static
  {
    $this->linkUrl = $linkUrl;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLinkEmail(): ?string
  {
    return $this->linkEmail;
  }

  /**
   * {@inheritDoc}
   */
  public function setLinkEmail(?string $linkEmail): static
  {
    $this->linkEmail = $linkEmail;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLinkPhone(): ?string
  {
    return $this->linkPhone;
  }

  /**
   * {@inheritDoc}
   */
  public function setLinkPhone(?string $linkPhone): static
  {
    $this->linkPhone = $linkPhone;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLinkPicto(): ?string
  {
    return $this->linkPicto;
  }

  /**
   * {@inheritDoc}
   */
  public function setLinkPicto(?string $linkPicto): static
  {
    $this->linkPicto = $linkPicto;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLinkEntityKey(): ?string
  {
    return $this->linkEntityKey;
  }

  /**
   * {@inheritDoc}
   */
  public function setLinkEntityKey(?string $linkEntityKey): static
  {
    $this->linkEntityKey = $linkEntityKey;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getData(): array
  {
    return $this->data;
  }

  /**
   * {@inheritDoc}
   */
  public function setData(array $data): static
  {
    $this->data = $data;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getDataValue(string $key, mixed $default = null): mixed
  {
    return $this->data[$key] ?? $default;
  }

  /**
   * {@inheritDoc}
   */
  public function setDataValue(string $key, mixed $value): static
  {
    if (null === $value)
    {
      unset($this->data[$key]);
    }
    else
    {
      $this->data[$key] = $value;
    }

    return $this;
  }

  /**
   * stringData
   * A structured value read as a string, null when it is not a scalar.
   *
   * @param string $key
   *
   * @return string|null
   */
  private function stringData(string $key): ?string
  {
    $value = $this->data[$key] ?? null;

    return \is_scalar($value) ? (string) $value : null;
  }
}
