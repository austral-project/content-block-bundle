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
use Austral\ContentBlockBundle\Entity\Traits\EntityDomainTrait;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Austral\EntityTranslateBundle\Attribute\Translate;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Austral Navigation Entity.
 *
 * The application implements createNewTranslateByLanguage() and getTranslateClassname() (see the skeleton).
 *
 * @template T of object
 *
 * @extends Entity<T>
 *
 * @implements TranslateMasterInterface<T>
 * @implements FilterByDomainInterface<T>
 *
 * @use EntityTranslateMasterTrait<T>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @abstract
 */
#[ORM\MappedSuperclass]
#[ORM\UniqueConstraint(name: 'austral_content_block_navigation_keyname', columns: ['keyname', 'domain_id'])]
#[Translate(relationClass: NavigationTranslateInterface::class)]
abstract class Navigation extends Entity implements NavigationInterface, TranslateMasterInterface, FilterByDomainInterface
{
  /** @use EntityTranslateMasterTrait<T> */
  use EntityTranslateMasterTrait;

  use EntityDomainTrait;
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<T>>
   */
  #[ORM\OneToMany(targetEntity: NavigationTranslateInterface::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'keyname', type: 'string', length: 255, nullable: false)]
  protected ?string $keyname = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'template_path', type: 'string', length: 255, nullable: true)]
  protected ?string $templatePath = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'css_class', type: 'string', length: 255, nullable: true)]
  protected ?string $cssClass = null;

  /**
   * Navigation constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->translates = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return (string) $this->keyname;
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
  public function getTemplatePath(): ?string
  {
    return $this->templatePath;
  }

  /**
   * {@inheritDoc}
   */
  public function setTemplatePath(?string $templatePath): static
  {
    $this->templatePath = $templatePath;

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
}
