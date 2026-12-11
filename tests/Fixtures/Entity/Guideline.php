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

use Austral\ContentBlockBundle\Entity\Guideline as BaseGuideline;
use Austral\ContentBlockBundle\Repository\GuidelineRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Guideline entity of the tests (copy of the skeleton).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends BaseGuideline<object>
 */
#[ORM\Table(name: 'austral_content_block_guideline')]
#[ORM\Entity(repositoryClass: GuidelineRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Guideline extends BaseGuideline
{
}
