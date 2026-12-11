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

use Austral\ContentBlockBundle\Entity\LibraryTranslate as BaseLibraryTranslate;
use Austral\ContentBlockBundle\Repository\LibraryTranslateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * LibraryTranslate entity of the tests (copy of the skeleton).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends BaseLibraryTranslate<object>
 */
#[ORM\Table(name: 'austral_content_block_library_translate')]
#[ORM\Entity(repositoryClass: LibraryTranslateRepository::class)]
#[ORM\HasLifecycleCallbacks]
class LibraryTranslate extends BaseLibraryTranslate
{
}
