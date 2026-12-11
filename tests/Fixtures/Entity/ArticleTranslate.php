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
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Translation of an article: owner of the blocks of its language (owner case 2).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 *
 * @implements TranslateChildInterface<object>
 */
#[ORM\Table(name: 'test_article_translate')]
#[ORM\Entity]
class ArticleTranslate extends Entity implements TranslateChildInterface, ComponentsInterface
{
  /** @use EntityTranslateChildTrait<object> */
  use EntityTranslateChildTrait;

  use EntityComponentsTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<object>
   */
  #[ORM\ManyToOne(targetEntity: Article::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
  protected TranslateMasterInterface $master;

  /**
   * ArticleTranslate constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }
}
