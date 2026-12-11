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

namespace Austral\ContentBlockBundle\Bridge\Admin\Module;

use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleRegistry;

/**
 * Austral Admin Modules.
 *
 * The modules of the bridge are found by their Admin class, not by their path: the path of a module is built by
 * admin-bundle from its keys and routes (content-block/editor for the components), and the application can change
 * them in its configuration (austral_admin.modules).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AdminModules
{
  /**
   * byAdmin
   * The first module whose Admin is the class, null when none is enabled.
   *
   * @param ModuleRegistry $modules
   * @param class-string   $adminClass
   *
   * @return ModuleDefinition|null
   */
  public static function byAdmin(ModuleRegistry $modules, string $adminClass): ?ModuleDefinition
  {
    foreach ($modules->all() as $definition)
    {
      if ($adminClass === $definition->getAdminId())
      {
        return $definition;
      }
    }

    return null;
  }
}
