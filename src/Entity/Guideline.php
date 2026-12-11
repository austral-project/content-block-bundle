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
use Austral\ContentBlockBundle\Entity\Interfaces\GuidelineInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
use Austral\ContentBlockBundle\Entity\Traits\EntityDomainTrait;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Guideline Entity.
 *
 * Demonstration page of a component, owner of blocks without container.
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements FilterByDomainInterface<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class Guideline extends Entity implements GuidelineInterface, FilterByDomainInterface
{
  use EntityComponentsTrait;
  use EntityDomainTrait;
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
  #[ORM\ManyToOne(targetEntity: EditorComponentInterface::class)]
  #[ORM\JoinColumn(name: 'editor_component_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
  protected ?EditorComponentInterface $editorComponent = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: true)]
  protected ?string $name = null;

  /**
   * @var string
   */
  #[ORM\Column(name: 'category', type: 'string', length: 255, nullable: false, options: ['default' => 'default'])]
  protected string $category = 'default';

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'keyname', type: 'string', length: 255, nullable: true)]
  protected ?string $keyname = null;

  /**
   * @var int|null
   */
  #[ORM\Column(name: 'position', type: 'integer', nullable: true, options: ['default' => 0])]
  protected ?int $position = 0;

  /**
   * Guideline constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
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
}
