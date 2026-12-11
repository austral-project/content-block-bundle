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

use Austral\ContentBlockBundle\Entity\NavigationTranslate as BaseNavigationTranslate;
use Austral\ContentBlockBundle\Repository\NavigationTranslateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * NavigationTranslate entity of the tests (copy of the skeleton).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends BaseNavigationTranslate<object>
 */
#[ORM\Table(name: 'austral_content_block_navigation_translate')]
#[ORM\Entity(repositoryClass: NavigationTranslateRepository::class)]
#[ORM\HasLifecycleCallbacks]
class NavigationTranslate extends BaseNavigationTranslate
{
}
