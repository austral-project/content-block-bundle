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

use Austral\ContentBlockBundle\Entity\Navigation as BaseNavigation;
use Austral\ContentBlockBundle\Repository\NavigationRepository;
use Austral\Contracts\Translate\TranslateChildInterface;
use Doctrine\ORM\Mapping as ORM;

/**
 * Navigation entity of the tests (copy of the skeleton).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends BaseNavigation<object>
 */
#[ORM\Table(name: 'austral_content_block_navigation')]
#[ORM\Entity(repositoryClass: NavigationRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Navigation extends BaseNavigation
{
  /**
   * {@inheritDoc}
   */
  public function getTranslateClassname(): string
  {
    return NavigationTranslate::class;
  }

  /**
   * {@inheritDoc}
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $translate = new NavigationTranslate();
    $translate->setMaster($this);
    $translate->setIsReferent([] === $this->getTranslatesByLanguage());
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }
}
