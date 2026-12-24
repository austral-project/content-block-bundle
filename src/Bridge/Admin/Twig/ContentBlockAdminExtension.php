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

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockPreviewAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\LibraryAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\LinkSelectorAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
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
 * - austral_content_block_name(model): the name of an EditorComponent or of a field in the language of the interface;
 * - austral_content_block_preview_sandbox(): the sandbox of the frame of the preview (its scripts or not);
 * - austral_content_block_library_url(library): the URL of the form of a library when the user can edit it in the
 *   module content-block/library (in the variant that holds it, e.g. its domain), null otherwise (no button).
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
   * @param ModuleFactory     $moduleFactory
   * @param bool              $previewScripts the scripts of the site run in the preview (austral_content_block.preview.scripts)
   */
  public function __construct(
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $urls,
    private readonly LinkSelector $linkSelector,
    private readonly EditorTexts $texts,
    private readonly ModuleFactory $moduleFactory,
    private readonly bool $previewScripts = false,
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
      new TwigFunction('austral_content_block_library_url', $this->libraryUrl(...)),
      new TwigFunction('austral_content_block_preview_sandbox', $this->previewSandbox(...)),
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
   * previewSandbox
   * The sandbox of the frame of the preview: the scripts of the site run in an origin of their own (never the one of the
   * administration); without scripts, the frame keeps the origin of the site, for its fonts.
   *
   * @return string
   */
  public function previewSandbox(): string
  {
    return $this->previewScripts ? 'allow-scripts' : 'allow-same-origin';
  }

  /**
   * libraryUrl
   * The URL of the form of a library in its module, in the variant that holds it when the module has one level of
   * variants (the domains); null when the user cannot edit it there.
   *
   * @param LibraryInterface $library
   *
   * @return string|null
   */
  public function libraryUrl(LibraryInterface $library): ?string
  {
    $definition = AdminModules::byAdmin($this->modules, LibraryAdmin::class);
    if (null === $definition)
    {
      return null;
    }
    $module = $this->moduleFactory->create($definition);
    if ($definition->hasVariants())
    {
      $module = 1 === $definition->getVariantLevels() ? $this->variantOf($module, $library) : null;
    }

    return null !== $module && $module->isGranted(ModuleAction::EDIT) ? $this->urls->object($module, ModuleAction::EDIT, $library) : null;
  }

  /**
   * variantOf
   * The module in the variant whose restrictions find the library (one query by variant), null when none finds it.
   *
   * @param Module           $module
   * @param LibraryInterface $library
   *
   * @return Module|null
   */
  private function variantOf(Module $module, LibraryInterface $library): ?Module
  {
    foreach ($this->moduleFactory->variants($module, 0) as $variant)
    {
      $queryBuilder = $module->getEntityManager()->createQueryBuilder('root');
      if (null === $queryBuilder)
      {
        return null;
      }
      $queryBuilder->select('COUNT(root.id)')->andWhere('root.id = :austral_library_id')->setParameter('austral_library_id', $library->getId());
      if (null !== $variant->query)
      {
        ($variant->query)($queryBuilder, 'root');
      }
      if ((int) $queryBuilder->getQuery()->getSingleScalarResult() > 0)
      {
        return $module->withVariants([$variant]);
      }
    }

    return null;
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
