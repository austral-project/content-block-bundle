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

use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Owner case 2 of the tests: the master is not an owner of blocks, its translations are. A target of the objects
 * (fields "object" / "objects"), not of the internal links.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 *
 * @implements TranslateMasterInterface<object>
 */
#[ORM\Table(name: 'test_article')]
#[ORM\Entity(repositoryClass: ArticleRepository::class)]
#[ContentBlockTarget(label: 'Articles', link: false)]
class Article extends Entity implements TranslateMasterInterface
{
  /** @use EntityTranslateMasterTrait<object> */
  use EntityTranslateMasterTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: ArticleTranslate::class, mappedBy: 'master')]
  protected Collection $translates;

  /**
   * Article constructor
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
    return ArticleTranslate::class;
  }

  /**
   * {@inheritDoc}
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $translate = new ArticleTranslate();
    $translate->setMaster($this);
    $translate->setIsReferent([] === $this->getTranslatesByLanguage());
    $translate->setLanguage($this->getLanguageCurrent());
    $this->addTranslateByLanguage($translate);
    $this->setTranslateCurrent($translate);

    return $translate;
  }
}
