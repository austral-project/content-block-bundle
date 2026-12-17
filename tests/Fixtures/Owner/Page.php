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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Owner;

use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page as EntityPage;

/**
 * A second owner of blocks with the short name "Page", in another namespace (not mapped by Doctrine: its metadata is
 * given by the test).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Page extends EntityPage
{
}
