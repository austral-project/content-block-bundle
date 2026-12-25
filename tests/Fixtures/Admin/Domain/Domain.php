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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Admin\Domain;

use Austral\DomainBundle\Entity\Domain as BaseDomain;
use Austral\DomainBundle\Repository\DomainRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Domain of the functional tests with domain-bundle.
 *
 * @extends BaseDomain<object>
 */
#[ORM\Table(name: 'austral_http_domain')]
#[ORM\Entity(repositoryClass: DomainRepository::class)]
class Domain extends BaseDomain
{
}
