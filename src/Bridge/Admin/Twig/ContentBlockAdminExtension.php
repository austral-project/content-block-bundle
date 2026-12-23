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
use Austral\ContentBlockBundle\Bridge\Admin\Admin\LinkSelectorAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Link\Selector\LinkSelector;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Austral ContentBlock Admin Extension.
 *
 * Twig functions of the editor of the blocks:
 * - austral_content_block_preview_url(id): the URL of the preview of a saved block when the user has the role of the
 *   module content-block-preview (the right to edit the owner is checked by the preview itself), null otherwise (no
 *   button);
 * - austral_content_block_link_selector_url(): the URL of the selector of the internal links when the user has the
 *   role of the module content-block-link-selector, null otherwise (no selector);
 * - austral_content_block_link_label(key): the label of the target of an internal link ("<short classname>:<id>"),
 *   null when no provider of the selector knows it;
 * - austral_content_block_name(model): the name of an EditorComponent or of a field in the language of the interface.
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
   * @param LinkSelector      $linkSelector
   * @param EditorTexts       $texts
   */
  public function __construct(
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $urls,
    private readonly LinkSelector $linkSelector,
    private readonly EditorTexts $texts,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getFunctions(): array
  {
    return [
      new TwigFunction('austral_content_block_preview_url', $this->previewUrl(...)),
      new TwigFunction('austral_content_block_link_selector_url', $this->linkSelectorUrl(...)),
      new TwigFunction('austral_content_block_link_label', $this->linkLabel(...)),
      new TwigFunction('austral_content_block_name', $this->name(...)),
    ];
  }

  /**
   * name
   * The name of an EditorComponent or of a field in the language of the interface (EditorTexts).
   *
   * @param EditorComponentInterface|EditorComponentTypeInterface $model
   *
   * @return string
   */
  public function name(EditorComponentInterface|EditorComponentTypeInterface $model): string
  {
    return $this->texts->name($model);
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

  /**
   * linkSelectorUrl
   *
   * @return string|null
   */
  public function linkSelectorUrl(): ?string
  {
    $definition = AdminModules::byAdmin($this->modules, LinkSelectorAdmin::class);

    return null !== $definition && $this->moduleAccess->isGranted($definition, ModuleAction::LIST) ? $this->urls->definition($definition, ModuleAction::LIST) : null;
  }

  /**
   * linkLabel
   *
   * @param string|null $key "<short classname>:<id>"
   *
   * @return string|null
   */
  public function linkLabel(?string $key): ?string
  {
    return $this->linkSelector->describe($key)?->label;
  }
}
