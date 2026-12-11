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

namespace Austral\ContentBlockBundle\Bridge\Admin\Twig;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockPreviewAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Austral ContentBlock Admin Extension.
 *
 * Twig function of the editor of the blocks: austral_content_block_preview_url(id) gives the URL of the preview of a
 * saved block when the user has the role of the module content-block-preview (the right to edit the owner is checked
 * by the preview itself), null otherwise (no button).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockAdminExtension extends AbstractExtension
{
  /**
   * ContentBlockAdminExtension constructor
   *
   * @param ModuleRegistry    $modules
   * @param ModuleAccess      $moduleAccess
   * @param AdminUrlGenerator $urls
   */
  public function __construct(
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $urls,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getFunctions(): array
  {
    return [
      new TwigFunction('austral_content_block_preview_url', $this->previewUrl(...)),
    ];
  }

  /**
   * previewUrl
   *
   * @param string $id id of the Component
   *
   * @return string|null
   */
  public function previewUrl(string $id): ?string
  {
    $definition = AdminModules::byAdmin($this->modules, ContentBlockPreviewAdmin::class);

    return null !== $definition && $this->moduleAccess->isGranted($definition, ModuleAction::LIST) ? $this->urls->definition($definition, ModuleAction::LIST, ['block' => $id]) : null;
  }
}
