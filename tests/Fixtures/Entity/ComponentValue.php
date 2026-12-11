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

use Austral\ContentBlockBundle\Entity\ComponentValue as BaseComponentValue;
use Austral\ContentBlockBundle\Repository\ComponentValueRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * ComponentValue entity of the tests (copy of the skeleton).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends BaseComponentValue<object>
 */
#[ORM\Table(name: 'austral_content_block_component_value')]
#[ORM\Entity(repositoryClass: ComponentValueRepository::class)]
#[ORM\HasLifecycleCallbacks]
class ComponentValue extends BaseComponentValue
{
}
