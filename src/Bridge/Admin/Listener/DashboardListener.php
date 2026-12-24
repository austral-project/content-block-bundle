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

namespace Austral\ContentBlockBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Event\DashboardEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\NavigationAdmin;

/**
 * Austral Dashboard Listener.
 *
 * Action "navigation" of the dashboard: the button "Add a navigation" of 3.1, for the users who can create a
 * navigation. The module is found by its Admin (the application can change its route); on a site with several
 * domains, the button opens the choice of the domain of the module.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DashboardListener
{
  /**
   * Key of the action of the dashboard.
   */
  public const string ACTION = 'navigation';

  /**
   * DashboardListener constructor
   *
   * @param ModuleRegistry    $moduleRegistry
   * @param ModuleAccess      $moduleAccess
   * @param AdminUrlGenerator $adminUrls
   */
  public function __construct(
    private readonly ModuleRegistry $moduleRegistry,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $adminUrls,
  ) {
  }

  /**
   * dashboard
   * Listener of austral.admin.dashboard.
   *
   * @param DashboardEvent $event
   *
   * @return void
   */
  public function dashboard(DashboardEvent $event): void
  {
    foreach ($this->moduleRegistry->all() as $definition)
    {
      if (NavigationAdmin::class !== $definition->getAdminId() || !$this->moduleAccess->isGranted($definition, ModuleAction::CREATE))
      {
        continue;
      }
      $url = $definition->hasVariants() ? $this->adminUrls->definition($definition) : $this->adminUrls->definition($definition, ModuleAction::CREATE);
      $event->addAction(new Action(self::ACTION, 'dashboard.actions.navigation.entitled', $url, $definition->getPicto(), [], 20));

      return;
    }
  }
}
