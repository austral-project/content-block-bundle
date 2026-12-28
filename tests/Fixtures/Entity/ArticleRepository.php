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

use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Repository of Article: the module "articles" of the admin of the tests of the MCP tools.
 *
 * @extends EntityRepository<Article>
 */
final class ArticleRepository extends EntityRepository
{
}
