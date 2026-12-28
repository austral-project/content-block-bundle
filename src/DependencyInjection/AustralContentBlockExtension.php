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

namespace Austral\ContentBlockBundle\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;
use Austral\AdminBundle\Twig\BuildExtension;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockPreviewAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormBuilderInterface;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItem;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\DataProvider\DataProviderInterface;
use Austral\ContentBlockBundle\DependencyInjection\Compiler\ValueClassesPass;
use Austral\ContentBlockBundle\Entity\ContentBlockEntities;
use Austral\ContentBlockBundle\Field\FieldTypeInterface;
use Austral\ContentBlockBundle\Html\WysiwygSanitizer;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorProviderInterface;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Target\TargetScopeInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Austral ContentBlock Extension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralContentBlockExtension extends Extension implements PrependExtensionInterface
{
  /**
   * Form theme of the editor of the blocks (admin), added to the form themes of Twig.
   */
  public const string ADMIN_FORM_THEME = '@AustralContentBlock/admin/form/content-block-editor.html.twig';

  /**
   * Id of the reader of the build of the site for the preview of a block (austral_content_block.preview.build).
   */
  public const string PREVIEW_BUILD = 'austral_content_block.preview.build';

  /**
   * {@inheritDoc}
   */
  public function prepend(ContainerBuilder $container): void
  {
    // Bridge: the modules of the content blocks in admin-bundle and the form theme of the editor, when it is enabled
    if (class_exists(AdminModulesPrepender::class) && AdminModulesPrepender::prepend($container, __DIR__.'/../Bridge/Admin/austral_admin.yaml') && $container->hasExtension('twig'))
    {
      $container->prependExtensionConfig('twig', ['form_themes' => [self::ADMIN_FORM_THEME]]);
    }
    // The interfaces of the associations are resolved to the classes of the application before its configuration
    if (!$container->hasExtension('doctrine'))
    {
      return;
    }
    $config = $this->processConfiguration(new Configuration(), $container->getExtensionConfig($this->getAlias()));
    $resolveTargetEntities = [];
    foreach (ContentBlockEntities::INTERFACES as $name => $interface)
    {
      $resolveTargetEntities[$interface] = $config['entities'][$name];
    }
    $container->prependExtensionConfig('doctrine', [
      'orm' => [
        'resolve_target_entities' => $resolveTargetEntities,
      ],
    ]);
  }

  /**
   * load
   *
   * @param array<array-key, mixed> $configs
   * @param ContainerBuilder        $container
   *
   * @return void
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $this->setParameters($container, $config);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');
    // Rule of the uploads of the images of the components, merged by entity-file-bundle (EntityFileCompiler)
    $loader->load('austral_entity_file.yaml');
    $this->loadBridges($container, $loader, true === ($config['mcp']['models'] ?? false));
    $this->previewBuild($container, $config['preview']['build']);

    // The field types, the data providers, the providers of the selector of the internal links and the scopes of the
    // targets of the application are found by their interface
    $container->registerForAutoconfiguration(FieldTypeInterface::class)->addTag(FieldTypeInterface::TAG);
    $container->registerForAutoconfiguration(DataProviderInterface::class)->addTag(DataProviderInterface::TAG);
    $container->registerForAutoconfiguration(LinkSelectorProviderInterface::class)->addTag(LinkSelectorProviderInterface::TAG);
    $container->registerForAutoconfiguration(TargetScopeInterface::class)->addTag(TargetScopeInterface::TAG);

    if (null !== $config['wysiwyg']['sanitizer'])
    {
      $container->getDefinition(WysiwygSanitizer::class)->setArgument('$sanitizer', new Reference($config['wysiwyg']['sanitizer']));
    }
  }

  /**
   * previewBuild
   * The build of the site read by the preview of a block, when it is not the one of the administration: an own reader
   * of entrypoints.json (BuildExtension of admin-bundle, not a Twig extension).
   *
   * @param ContainerBuilder $container
   * @param string|null      $build     entrypoints.json of the build of the site (austral_content_block.preview.build)
   *
   * @return void
   */
  private function previewBuild(ContainerBuilder $container, ?string $build): void
  {
    if (null === $build || !$container->hasDefinition(ContentBlockPreviewAdmin::class))
    {
      return;
    }
    $container->register(self::PREVIEW_BUILD, BuildExtension::class)
      ->setArguments(['$entrypointsPath' => $build, '$requestStack' => new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
      ->addTag('kernel.reset', ['method' => 'reset']);
    $container->getDefinition(ContentBlockPreviewAdmin::class)->setArgument('$build', new Reference(self::PREVIEW_BUILD));
  }

  /**
   * setParameters
   *
   * @param ContainerBuilder     $container
   * @param array<string, mixed> $config    processed configuration
   *
   * @return void
   */
  private function setParameters(ContainerBuilder $container, array $config): void
  {
    foreach ((array) $config['entities'] as $name => $class)
    {
      $container->setParameter("austral.entity.content_block.{$name}.class", $class);
    }
    foreach (['channels', 'template_root', 'template_namespaces', 'breakpoints', 'categories', 'title_tags', 'style_axes', 'layout_max_depth'] as $name)
    {
      $container->setParameter("austral_content_block.{$name}", $config[$name]);
    }
    // The names of the areas, and the limits of those that have some
    $container->setParameter('austral_content_block.areas', array_map(static fn (array $areas): array => array_map('strval', array_keys($areas)), $config['areas']));
    $container->setParameter('austral_content_block.area_limits', array_filter(array_map(
      static fn (array $areas): array => array_filter($areas, static fn (array $limits): bool => [] !== $limits['containers'] || null !== $limits['max'] || null !== $limits['auto']),
      $config['areas'],
    )));
    $container->setParameter('austral_content_block.cache.enabled', $config['cache']['enabled']);
    $container->setParameter('austral_content_block.preview.entries', $config['preview']['entries']);
    $container->setParameter('austral_content_block.preview.scripts', $config['preview']['scripts']);
    $container->setParameter('austral_content_block.embed.allowed_hosts', $config['embed']['allowed_hosts']);
    // Value classes of the cached trees: the ones of the bridges, completed by ValueClassesPass
    $container->setParameter(ValueClassesPass::PARAMETER, []);
  }

  /**
   * loadBridges
   * The services of the bridges of the bundles that are enabled: domain-bundle, graphic-items-bundle, cache-bundle,
   * admin-bundle (the administration of the content blocks, its field form builders found by their interface; with
   * mcp-bundle, the MCP tools of the blocks), seo-bundle (the JSON-LD of the blocks: FAQ, objects listed by the page;
   * the parameter austral_content_block.json_ld offers the role JSON-LD of the fields in the admin). The tools of the
   * component models only with the option austral_content_block.mcp.models.
   *
   * @param ContainerBuilder $container
   * @param YamlFileLoader   $loader
   * @param bool             $mcpModels austral_content_block.mcp.models
   *
   * @return void
   */
  private function loadBridges(ContainerBuilder $container, YamlFileLoader $loader, bool $mcpModels): void
  {
    if ($this->isBundleEnabled($container, 'AustralDomainBundle'))
    {
      $loader->load('bridge/domain.yaml');
    }
    if ($this->isBundleEnabled($container, 'AustralGraphicItemsBundle'))
    {
      $loader->load('bridge/graphic_items.yaml');
      $container->setParameter(ValueClassesPass::PARAMETER, [GraphicItem::class]);
    }
    if ($this->isBundleEnabled($container, 'AustralCacheBundle'))
    {
      // Cache of the trees and renders: the renderer uses it (without cache-bundle, no cache at all)
      $loader->load('cache.yaml');
      $container->getDefinition(ContentBlockRenderer::class)->setArgument('$cache', new Reference(ContentBlockCache::class));
    }
    $jsonLd = $this->isBundleEnabled($container, 'AustralSeoBundle');
    $container->setParameter('austral_content_block.json_ld', $jsonLd);
    if ($jsonLd)
    {
      $loader->load('bridge/seo.yaml');
    }
    if ($this->isBundleEnabled($container, 'AustralAdminBundle'))
    {
      $loader->load('bridge/admin.yaml');
      $container->registerForAutoconfiguration(FieldFormBuilderInterface::class)->addTag(FieldFormBuilderInterface::TAG);
      if ($this->isBundleEnabled($container, 'AustralGraphicItemsBundle'))
      {
        $loader->load('bridge/admin_graphic_items.yaml');
      }
      if ($this->isBundleEnabled($container, 'AustralDomainBundle'))
      {
        $loader->load('bridge/admin_domain.yaml');
      }
      // The tools of the blocks for the AI: they read the blocks through the editor of the admin
      if ($this->isBundleEnabled($container, 'AustralMcpBundle'))
      {
        $loader->load('bridge/admin_mcp.yaml');
        // The tools of the component models, disabled by default
        if ($mcpModels)
        {
          $loader->load('bridge/admin_mcp_models.yaml');
        }
      }
    }
  }

  /**
   * isBundleEnabled
   *
   * @param ContainerBuilder $container
   * @param string           $name      name of the bundle in kernel.bundles
   *
   * @return bool
   */
  private function isBundleEnabled(ContainerBuilder $container, string $name): bool
  {
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

    return \is_array($bundles) && isset($bundles[$name]);
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_content_block';
  }
}
