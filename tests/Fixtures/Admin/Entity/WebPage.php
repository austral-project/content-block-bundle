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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity;

use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
use Austral\EntityBundle\Entity\Entity;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Owner of blocks of the functional tests of the admin (module "pages").
 *
 * @extends Entity<object>
 */
#[ContentBlockTarget(label: 'Pages', object: false)]
#[ORM\Table(name: 'test_web_page')]
#[ORM\Entity(repositoryClass: WebPageRepository::class)]
class WebPage extends Entity implements ComponentsInterface
{
  use EntityComponentsTrait;

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'title', type: 'string', length: 255, nullable: true)]
  protected ?string $title = null;

  /**
   * WebPage constructor
   *
   * @param string|null $title
   */
  public function __construct(?string $title = null)
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->title = $title;
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return (string) $this->title;
  }

  /**
   * getTitle
   *
   * @return string|null
   */
  public function getTitle(): ?string
  {
    return $this->title;
  }
}
