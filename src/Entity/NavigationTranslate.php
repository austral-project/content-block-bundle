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

use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationTranslateInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral NavigationTranslate Entity.
 *
 * Translation of a Navigation, owner of its blocks (objectClassname "NavigationTranslate").
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements TranslateChildInterface<T>
 *
 * @use EntityTranslateChildTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
abstract class NavigationTranslate extends Entity implements NavigationTranslateInterface, TranslateChildInterface
{
  /** @use EntityTranslateChildTrait<T> */
  use EntityTranslateChildTrait;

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
  #[ORM\ManyToOne(targetEntity: NavigationInterface::class, inversedBy: 'translates')]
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
   * NavigationTranslate constructor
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
}
