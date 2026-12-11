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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Entity;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Owner case 3 of the tests: the master and its translations are owners of blocks (shared blocks on the master).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 *
 * @implements TranslateMasterInterface<object>
 */
#[ORM\Table(name: 'test_product')]
#[ORM\Entity]
class Product extends Entity implements TranslateMasterInterface, ComponentsInterface
{
  /** @use EntityTranslateMasterTrait<object> */
  use EntityTranslateMasterTrait;

  use EntityComponentsTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: ProductTranslate::class, mappedBy: 'master')]
  protected Collection $translates;

  /**
   * Product constructor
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
  public function getTranslateClassname(): string
  {
    return ProductTranslate::class;
  }

  /**
   * {@inheritDoc}
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $translate = new ProductTranslate();
    $translate->setMaster($this);
    $translate->setIsReferent([] === $this->getTranslatesByLanguage());
    $translate->setLanguage($this->getLanguageCurrent());
    $this->addTranslateByLanguage($translate);
    $this->setTranslateCurrent($translate);

    return $translate;
  }
}
