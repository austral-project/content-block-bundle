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

use Austral\ContentBlockBundle\Entity\EditorComponent as BaseEditorComponent;
use Austral\ContentBlockBundle\Repository\EditorComponentRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * EditorComponent entity of the tests (copy of the skeleton).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends BaseEditorComponent<object>
 */
#[ORM\Table(name: 'austral_content_block_editor_component')]
#[ORM\Entity(repositoryClass: EditorComponentRepository::class)]
#[ORM\HasLifecycleCallbacks]
class EditorComponent extends BaseEditorComponent
{
}
