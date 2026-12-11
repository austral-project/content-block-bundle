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

use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryTranslateInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral LibraryTranslate Entity.
 *
 * Translation of a Library, owner of its blocks (objectClassname "LibraryTranslate").
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements TranslateChildInterface<T>
 * @implements FileInterface<T>
 *
 * @use EntityTranslateChildTrait<T>
 * @use EntityFileTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class LibraryTranslate extends Entity implements LibraryTranslateInterface, TranslateChildInterface, FileInterface
{
  /** @use EntityTranslateChildTrait<T> */
  use EntityTranslateChildTrait;

  /** @use EntityFileTrait<T> */
  use EntityFileTrait;

  use EntityComponentsTrait;
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<T>
   */
  #[ORM\ManyToOne(targetEntity: LibraryInterface::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id')]
  protected TranslateMasterInterface $master;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: false)]
  protected ?string $name = null;

  /**
   * @var bool|null
   */
  #[ORM\Column(name: 'is_enabled', type: 'boolean', nullable: true, options: ['default' => true])]
  protected ?bool $isEnabled = true;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'image', type: 'string', length: 255, nullable: true)]
  #[AustralFile\UploadParameters(configName: 'editor_component')]
  protected ?string $image = null;

  /**
   * LibraryTranslate constructor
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
}
