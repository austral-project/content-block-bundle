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

namespace Austral\ContentBlockBundle\Entity\Traits;

use Austral\Contracts\Domain\FilterByDomainInterface;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Entity Domain Trait.
 *
 * Implements FilterByDomainInterface (contracts) without depending on domain-bundle: the column domain_id of 3.x.
 * The filter by domain is enabled by the bridge of domain-bundle (Bridge/Domain/DomainFilterListener).
 *
 * @phpstan-require-implements FilterByDomainInterface
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait EntityDomainTrait
{
  /**
   * @var string|null
   */
  #[ORM\Column(name: 'domain_id', type: 'string', length: 255, nullable: true)]
  protected ?string $domainId = null;

  /**
   * {@inheritDoc}
   */
  public function getDomainId(): ?string
  {
    return $this->domainId;
  }

  /**
   * {@inheritDoc}
   */
  public function setDomainId(?string $domainId = FilterByDomainInterface::DOMAIN_ID_MASTER): static
  {
    $this->domainId = $domainId;

    return $this;
  }
}
