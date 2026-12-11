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

use Austral\ContentBlockBundle\Entity\Library as BaseLibrary;
use Austral\ContentBlockBundle\Repository\LibraryRepository;
use Austral\Contracts\Translate\TranslateChildInterface;
use Doctrine\ORM\Mapping as ORM;

/**
 * Library entity of the tests (copy of the skeleton).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends BaseLibrary<object>
 */
#[ORM\Table(name: 'austral_content_block_library')]
#[ORM\Entity(repositoryClass: LibraryRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Library extends BaseLibrary
{
  /**
   * {@inheritDoc}
   */
  public function getTranslateClassname(): string
  {
    return LibraryTranslate::class;
  }

  /**
   * {@inheritDoc}
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $translate = new LibraryTranslate();
    $translate->setMaster($this);
    $translate->setIsReferent([] === $this->getTranslatesByLanguage());
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }
}
