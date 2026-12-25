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

namespace Austral\ContentBlockBundle\Bridge\Domain;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Variant\NavigationVariantProviderInterface;
use Austral\DomainBundle\Bridge\Admin\DomainVariantProvider;

/**
 * Austral ContentBlock Variant Provider (bridge of admin-bundle and domain-bundle).
 *
 * The modules of the libraries and the navigations have a list by domain. Their filter by domain is given by
 * DomainFilterListener when the mapping is read, but admin-bundle chooses the providers when the container is compiled,
 * where domain-bundle only sees the attributes of the classes: this provider chooses these modules and uses the
 * variants of domain-bundle. A class of the application with its own attribute DomainFilter is left to domain-bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockVariantProvider implements NavigationVariantProviderInterface
{
  /**
   * ContentBlockVariantProvider constructor
   *
   * @param DomainVariantProvider $domainVariants
   */
  public function __construct(private readonly DomainVariantProvider $domainVariants)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function supports(ModuleDefinition $definition): bool
  {
    $class = $definition->getEntityClass();

    return null !== $class && DomainFilterListener::isFiltered($class) && null === DomainVariantProvider::domainFilter($class);
  }

  /**
   * {@inheritDoc}
   */
  public function variants(Module $module, array $parents): iterable
  {
    return $this->domainVariants->variants($module, $parents);
  }
}
