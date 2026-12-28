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

use Austral\ContentBlockBundle\Entity\ContentBlockEntities;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Value\Title;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * Austral ContentBlock Configuration.
 *
 * austral_content_block:
 *   entities:          classes of the application (component, component_value, editor_component…)
 *   channels:          render channels, by name: format html (Twig templates) or json (serialised value objects)
 *     email: { format: html, label: Email }
 *   template_root:     folder of the templates of the components, relative to templates/ (default content-block/)
 *   template_namespaces: Twig namespaces allowed in the templates of the components (AustralContentBlock always)
 *   breakpoints:       responsive breakpoints, mobile first, by name used by the CSS classes (default lg "Desktop")
 *   style_axes:        catalogue of the style axes, by name: responsive or not, allowed values
 *   categories:        categories of the EditorComponents, by name (container, text, media, layout, other by default)
 *   title_tags:        HTML tags offered in the admin for the option "tags" of a field "title" (h1 to h6, p, span by
 *                      default), in this order; each one is a tag of Title::TAGS
 *     slider: { label: Sliders }
 *   areas:             areas of the owners, by short classname of the owner (the area "master" is always declared):
 *     Page: [sidebar]  the editors of the admin, the restrictions of the components and the configuration page use
 *                      them (an area of an editor not declared: an exception in debug, a warning otherwise);
 *     Page: { hero: { containers: [hero-banner], max: 1 } }: the containers accepted by an area and their maximum
 *                      number
 *   layout_max_depth:  maximum depth of the layout blocks (default 2)
 *   cache:
 *     enabled:         cache of the blocks (also needs austral_cache.enabled)
 *   embed:
 *     allowed_hosts:   hosts accepted by the field type "embed" and by the players of the field type "video"
 *   wysiwyg:
 *     sanitizer:       id of the HTML sanitizer of the wysiwyg texts at render (null: the rule "html" of entity-bundle)
 *
 * The default channels, breakpoints, categories and style axes are always merged with the ones of the project: a project adds
 * its own entries or changes a default one, and removes a default style axis with "enabled: false".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Configuration implements ConfigurationInterface
{
  /**
   * Format of a channel rendered with the Twig templates of the components.
   */
  public const string FORMAT_HTML = 'html';

  /**
   * Format of a channel without template: the tree of the value objects is serialised.
   */
  public const string FORMAT_JSON = 'json';

  /**
   * Name of the default channel (the website).
   */
  public const string DEFAULT_CHANNEL = ComponentsInterface::DEFAULT_CHANNEL;

  /**
   * Key of the value of a responsive style that applies to every width: it cannot be the name of a breakpoint.
   */
  public const string BASE_BREAKPOINT = ComponentInterface::BASE_BREAKPOINT;

  /**
   * Pattern of the names of the channels, breakpoints, categories and style axes (used in CSS classes and JSON keys).
   */
  public const string NAME_PATTERN = '/^[a-z][a-z0-9_-]*\z/';

  /**
   * Default channels.
   */
  public const array DEFAULT_CHANNELS = [
    self::DEFAULT_CHANNEL => ['format' => self::FORMAT_HTML, 'label' => 'content_block.channels.web'],
  ];

  /**
   * Default breakpoints (1024 px in the design system: the widths stay in the SCSS).
   */
  public const array DEFAULT_BREAKPOINTS = [
    'lg' => ['label' => 'content_block.breakpoints.lg'],
  ];

  /**
   * Usual names of the breakpoints smaller than the default "lg": added before it when the project does not write "lg".
   */
  public const array LOWER_BREAKPOINTS = ['xs', 'sm', 'md'];

  /**
   * Default categories of the EditorComponents (groups of the panel "add a block" of the editor).
   */
  public const array DEFAULT_CATEGORIES = [
    'container' => ['label' => 'content_block.categories.container'],
    'text' => ['label' => 'content_block.categories.text'],
    'media' => ['label' => 'content_block.categories.media'],
    'layout' => ['label' => 'content_block.categories.layout'],
    'other' => ['label' => 'content_block.categories.other'],
  ];

  /**
   * Default HTML tags offered for the option "tags" of a field "title" (a subset of Title::TAGS).
   */
  public const array DEFAULT_TITLE_TAGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span'];

  /**
   * Default style axes: responsive or not, allowed values.
   */
  public const array DEFAULT_STYLE_AXES = [
    'appearance' => ['enabled' => true, 'responsive' => false, 'values' => ['solid', 'outline', 'link']],
    'color' => ['enabled' => true, 'responsive' => false, 'values' => ['primary', 'secondary', 'tertiary']],
    'size' => ['enabled' => true, 'responsive' => true, 'values' => ['xs', 'sm', 'md', 'lg', 'xl']],
    'align' => ['enabled' => true, 'responsive' => true, 'values' => ['left', 'center', 'right']],
    'spacing' => ['enabled' => true, 'responsive' => true, 'values' => ['none', 'xs', 'sm', 'md', 'lg', 'xl']],
    'width' => ['enabled' => true, 'responsive' => true, 'values' => ['content', 'full-content', 'full-screen']],
    'background' => ['enabled' => true, 'responsive' => false, 'values' => ['transparent', 'color', 'image']],
    'ratio' => ['enabled' => true, 'responsive' => true, 'values' => ['square', 'landscape', 'widescreen', 'portrait', 'story']],
    'fit' => ['enabled' => true, 'responsive' => true, 'values' => ['cover', 'contain']],
    'orientation' => ['enabled' => true, 'responsive' => true, 'values' => ['horizontal', 'vertical']],
    'visibility' => ['enabled' => true, 'responsive' => true, 'values' => ['visible', 'hidden']],
  ];

  /**
   * Default hosts accepted by the field types "embed" and "video": the hosts of the players and of the pages of the
   * videos stored (YouTube, Vimeo), the maps (Google, OpenStreetMap).
   */
  public const array DEFAULT_EMBED_HOSTS = [
    'www.youtube.com',
    'youtube.com',
    'youtu.be',
    'www.youtube-nocookie.com',
    'youtube-nocookie.com',
    'vimeo.com',
    'player.vimeo.com',
    'www.google.com',
    'www.openstreetmap.org',
  ];

  /**
   * Pattern of the name of an area.
   */
  public const string AREA_PATTERN = '/^[A-Za-z0-9_-]{1,64}\z/';

  /**
   * Namespace of the templates of the bundle, always allowed in the templates of the components.
   */
  public const string TEMPLATE_NAMESPACE = 'AustralContentBlock';

  /**
   * Default classes of the application.
   */
  public const array DEFAULT_ENTITIES = ContentBlockEntities::DEFAULT_CLASSES;

  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_content_block');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->children()
        ->append($this->entitiesNode())
        ->append($this->channelsNode())
        ->append($this->templateRootNode())
        ->append($this->templateNamespacesNode())
        ->append($this->breakpointsNode())
        ->append($this->categoriesNode())
        ->append($this->titleTagsNode())
        ->append($this->areasNode())
        ->append($this->styleAxesNode())
        ->integerNode('layout_max_depth')
          ->info('Maximum depth of the layout blocks placed in each other')
          ->defaultValue(2)
          ->min(1)
        ->end()
        ->arrayNode('cache')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('enabled')->defaultFalse()->info('Cache of the blocks, also needs austral_cache.enabled')->end()
          ->end()
        ->end()
        ->arrayNode('preview')
          ->info('Preview of a block in the editor (admin-bundle): the assets of the site')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('build')
              ->info('entrypoints.json of the build of the site (Webpack Encore), e.g. %kernel.project_dir%/public/build/site/entrypoints.json; null: the build of the administration (austral_admin.build)')
              ->defaultNull()
              ->cannotBeEmpty()
            ->end()
            ->arrayNode('entries')
              ->info('Entries of this build loaded in the preview: the styles of the site, e.g. [site]')
              ->scalarPrototype()->cannotBeEmpty()->end()
              ->defaultValue([])
            ->end()
            ->booleanNode('scripts')
              ->info('The scripts of these entries run in the preview, a frame isolated from the administration (the fonts of the site then need the header Access-Control-Allow-Origin)')
              ->defaultFalse()
            ->end()
          ->end()
        ->end()
        ->append($this->embedNode())
        ->arrayNode('wysiwyg')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('sanitizer')
              ->info('Id of the HTML sanitizer (Symfony\\Component\\HtmlSanitizer\\HtmlSanitizerInterface) of the wysiwyg texts at render, null: the rule "html" of entity-bundle')
              ->defaultNull()
            ->end()
          ->end()
        ->end()
        ->arrayNode('mcp')
          ->info('MCP tools of the AI (with mcp-bundle and admin-bundle)')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('models')
              ->info('The tools of the component models: content_block_model_get, content_block_model_create and content_block_model_update, with the rights of the module of the components')
              ->defaultFalse()
            ->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }

  /**
   * templateRootNode
   *
   * @return ScalarNodeDefinition
   */
  private function templateRootNode(): ScalarNodeDefinition
  {
    $node = new ScalarNodeDefinition('template_root');
    $node
      ->info('Folder of the templates of the components, relative to the templates/ folder of the project')
      ->defaultValue('content-block/')
      ->cannotBeEmpty()
      ->validate()
        ->ifTrue(static fn (mixed $root): bool => !\is_string($root) || str_contains($root, '..') || str_starts_with($root, '/'))
        ->thenInvalid('"austral_content_block.template_root" is a relative folder without "..": %s')
      ->end()
      ->validate()
        ->always(static fn (string $root): string => rtrim($root, '/').'/')
      ->end();

    return $node;
  }

  /**
   * templateNamespacesNode
   *
   * @return ArrayNodeDefinition
   */
  private function templateNamespacesNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('template_namespaces');
    $node
      ->info('Twig namespaces (without "@") allowed in the templates of the components; AustralContentBlock is always allowed, the templates without namespace are relative to template_root')
      ->defaultValue([self::TEMPLATE_NAMESPACE])
      ->beforeNormalization()
        ->ifArray()
        ->then(static fn (array $namespaces): array => array_map(static fn (mixed $namespace): mixed => \is_string($namespace) ? ltrim($namespace, '@') : $namespace, $namespaces))
      ->end()
      ->validate()
        ->ifTrue(static fn (array $namespaces): bool => [] !== array_filter($namespaces, static fn (mixed $namespace): bool => !\is_string($namespace) || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9_]*\z/', $namespace)))
        ->thenInvalid('"austral_content_block.template_namespaces" contains Twig namespaces only (letters, digits and "_"): %s')
      ->end()
      ->validate()
        ->always(static fn (array $namespaces): array => array_values(array_unique([self::TEMPLATE_NAMESPACE, ...$namespaces])))
      ->end()
      ->scalarPrototype()->end();

    return $node;
  }

  /**
   * embedNode
   *
   * @return ArrayNodeDefinition
   */
  private function embedNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('embed');
    $node
      ->addDefaultsIfNotSet()
      ->children()
        ->arrayNode('allowed_hosts')
          ->info('Hosts accepted by the field type "embed" (https, no raw HTML), by the players and the video files of the field type "video"')
          ->defaultValue(self::DEFAULT_EMBED_HOSTS)
          ->validate()
            ->ifTrue(static fn (array $hosts): bool => !self::isValidHosts($hosts))
            ->thenInvalid('"austral_content_block.embed.allowed_hosts" contains host names only (no scheme, path or port): %s')
          ->end()
          ->scalarPrototype()->end()
        ->end()
      ->end();

    return $node;
  }

  /**
   * entitiesNode
   *
   * @return ArrayNodeDefinition
   */
  private function entitiesNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('entities');
    $children = $node->addDefaultsIfNotSet()->children();
    foreach (self::DEFAULT_ENTITIES as $name => $class)
    {
      $children->scalarNode($name)->cannotBeEmpty()->defaultValue($class)->end();
    }
    $children->end();

    return $node;
  }

  /**
   * channelsNode
   *
   * @return ArrayNodeDefinition
   */
  private function channelsNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('channels');
    $node
      ->info('Render channels, by name (web, email, app…): an EditorComponent has one template by channel of format html')
      ->normalizeKeys(false)
      ->useAttributeAsKey('name')
      ->defaultValue(self::DEFAULT_CHANNELS)
      ->validate()
        ->ifTrue(static fn (array $channels): bool => !self::isValidNames($channels))
        ->thenInvalid('The names of "austral_content_block.channels" contain only lowercase letters, digits, "_" and "-": %s')
      ->end()
      ->validate()
        ->always(static fn (array $channels): array => array_replace(self::DEFAULT_CHANNELS, $channels))
      ->end()
      ->arrayPrototype()
        ->children()
          ->enumNode('format')->values([self::FORMAT_HTML, self::FORMAT_JSON])->defaultValue(self::FORMAT_HTML)->end()
          ->scalarNode('label')->defaultNull()->info('Label of the admin (translation key or text), the name by default')->end()
        ->end()
      ->end();

    return $node;
  }

  /**
   * breakpointsNode
   * Their order is the one of the cascade of the styles (from the smallest width to the largest): the order of the
   * project when it writes "lg"; otherwise the default "lg" comes after LOWER_BREAKPOINTS and before the others.
   *
   * @return ArrayNodeDefinition
   */
  private function breakpointsNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('breakpoints');
    $node
      ->info('Responsive breakpoints, mobile first, by name used by the CSS classes (align-lg-left), from the smallest to the largest: the widths stay in the SCSS')
      ->normalizeKeys(false)
      ->useAttributeAsKey('name')
      ->defaultValue(self::DEFAULT_BREAKPOINTS)
      ->validate()
        ->ifTrue(static fn (array $breakpoints): bool => !self::isValidNames($breakpoints) || \array_key_exists(self::BASE_BREAKPOINT, $breakpoints))
        ->thenInvalid('The names of "austral_content_block.breakpoints" contain only lowercase letters, digits, "_" and "-", and are not "'.self::BASE_BREAKPOINT.'": %s')
      ->end()
      ->validate()
        ->always(static fn (array $breakpoints): array => [] === array_diff_key(self::DEFAULT_BREAKPOINTS, $breakpoints)
          ? $breakpoints
          : array_intersect_key($breakpoints, array_flip(self::LOWER_BREAKPOINTS)) + self::DEFAULT_BREAKPOINTS + $breakpoints)
      ->end()
      ->arrayPrototype()
        ->children()
          ->scalarNode('label')->defaultNull()->info('Label of the admin (translation key or text), the name by default')->end()
        ->end()
      ->end();

    return $node;
  }

  /**
   * titleTagsNode
   * The list given by the project replaces the default one (and the one of another file): written in lowercase,
   * without duplicate, in its order.
   *
   * @return ArrayNodeDefinition
   */
  private function titleTagsNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('title_tags');
    $node
      ->info('HTML tags offered in the admin for the option "tags" of a field "title", in this order (tags of '.Title::class.'::TAGS)')
      ->defaultValue(self::DEFAULT_TITLE_TAGS)
      // The list of the last file replaces the others (no merge of the lists)
      ->performNoDeepMerging()
      ->beforeNormalization()
        ->ifArray()
        ->then(static fn (array $tags): array => array_values(array_unique(array_map(static fn (mixed $tag): mixed => \is_string($tag) ? strtolower(trim($tag)) : $tag, $tags), \SORT_REGULAR)))
      ->end()
      ->validate()
        ->ifTrue(static fn (array $tags): bool => [] === $tags || [] !== array_diff($tags, Title::TAGS))
        ->thenInvalid('"austral_content_block.title_tags" is a non empty list of the tags '.implode(', ', Title::TAGS).': %s')
      ->end()
      ->scalarPrototype()->end();

    return $node;
  }

  /**
   * areasNode
   * The areas of the owners, by short classname of the owner: names of areas (AREA_PATTERN), in a list or with their
   * limits (containers accepted, maximum number); the area "master" is always declared.
   *
   * @return ArrayNodeDefinition
   */
  private function areasNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('areas');
    $node
      ->info('Areas of the owners, by short classname of the owner (Page: [sidebar], or Page: { hero: { containers: [hero-banner], max: 1, auto: hero-banner } }); the area "'.ComponentsInterface::DEFAULT_AREA.'" is always declared')
      ->useAttributeAsKey('owner')
      ->validate()
        ->ifTrue(static fn (array $areas): bool => [] !== array_filter(array_keys($areas), static fn (int|string $owner): bool => 1 !== preg_match('/^[A-Za-z][A-Za-z0-9_]*\z/', (string) $owner)))
        ->thenInvalid('The keys of "austral_content_block.areas" are short classnames of owners: %s')
      ->end()
      ->arrayPrototype()
        ->beforeNormalization()
          ->ifArray()
          ->then($this->normalizeAreas(...))
        ->end()
        ->useAttributeAsKey('name')
        ->normalizeKeys(false)
        ->validate()
          ->ifTrue(static fn (array $areas): bool => [] !== array_filter(array_keys($areas), static fn (int|string $area): bool => 1 !== preg_match(self::AREA_PATTERN, (string) $area)))
          ->thenInvalid('The areas of "austral_content_block.areas" are names of letters, digits, "_" and "-": %s')
        ->end()
        ->arrayPrototype()
          ->children()
            ->arrayNode('containers')
              ->info('Keynames of the containers accepted by the area, every container by default')
              ->performNoDeepMerging()
              ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
            ->integerNode('max')
              ->info('Maximum number of containers of the area, no maximum by default')
              ->defaultNull()
              ->min(1)
            ->end()
            ->scalarNode('auto')
              ->info('Keyname of a container added to the area by the editor when it has none: it cannot be removed or moved (e.g. hero-banner)')
              ->defaultNull()
              ->cannotBeEmpty()
            ->end()
          ->end()
          ->validate()
            ->ifTrue(static fn (array $area): bool => null !== $area['auto'] && [] !== $area['containers'] && !\in_array($area['auto'], $area['containers'], true))
            ->thenInvalid('The container "auto" of an area of "austral_content_block.areas" is one of its "containers": %s')
          ->end()
        ->end()
      ->end();

    return $node;
  }

  /**
   * normalizeAreas
   * The areas of an owner by name: a name in a list is an area without limits.
   *
   * @param array<array-key, mixed> $areas
   *
   * @return array<string, mixed>
   */
  private function normalizeAreas(array $areas): array
  {
    $normalized = [];
    foreach ($areas as $name => $area)
    {
      if (\is_int($name) && \is_string($area))
      {
        $normalized[trim($area)] = [];
        continue;
      }
      $normalized[(string) $name] = $area ?? [];
    }

    return $normalized;
  }

  /**
   * categoriesNode
   *
   * @return ArrayNodeDefinition
   */
  private function categoriesNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('categories');
    $node
      ->info('Categories of the EditorComponents, by name: the choices of the category of a component in the admin, the groups of the panel "add a block"')
      ->normalizeKeys(false)
      ->useAttributeAsKey('name')
      ->defaultValue(self::DEFAULT_CATEGORIES)
      ->validate()
        ->ifTrue(static fn (array $categories): bool => !self::isValidNames($categories))
        ->thenInvalid('The names of "austral_content_block.categories" contain only lowercase letters, digits, "_" and "-": %s')
      ->end()
      ->validate()
        ->always(static fn (array $categories): array => array_replace(self::DEFAULT_CATEGORIES, $categories))
      ->end()
      ->arrayPrototype()
        ->children()
          ->scalarNode('label')->defaultNull()->info('Label of the admin (translation key or text), the name by default')->end()
        ->end()
      ->end();

    return $node;
  }

  /**
   * styleAxesNode
   *
   * @return ArrayNodeDefinition
   */
  private function styleAxesNode(): ArrayNodeDefinition
  {
    $node = new ArrayNodeDefinition('style_axes');
    $node
      ->info('Catalogue of the style axes, by name: each EditorComponent chooses its axes, their values and one default value')
      ->normalizeKeys(false)
      ->useAttributeAsKey('name')
      ->defaultValue(self::DEFAULT_STYLE_AXES)
      ->beforeNormalization()
        ->ifArray()
        ->then(static fn (array $axes): array => self::checkExplicitValues($axes))
      ->end()
      ->validate()
        ->ifTrue(static fn (array $axes): bool => !self::isValidNames($axes))
        ->thenInvalid('The names of "austral_content_block.style_axes" contain only lowercase letters, digits, "_" and "-": %s')
      ->end()
      ->validate()
        ->always(static fn (array $axes): array => self::mergeStyleAxes($axes))
      ->end()
      ->arrayPrototype()
        ->children()
          // No default value: a key not given keeps the value of the default axis (mergeStyleAxes)
          ->booleanNode('enabled')->info('false removes a default axis (default: true)')->end()
          ->booleanNode('responsive')->info('One value by breakpoint, mobile first (default: false, or the one of the default axis)')->end()
          ->arrayNode('values')
            ->info('Allowed values, used in the CSS classes (align-center)')
            ->validate()
              ->ifTrue(static fn (array $values): bool => !self::isValidNames(array_flip(array_map('strval', $values))))
              ->thenInvalid('The values of a style axis contain only lowercase letters, digits, "_" and "-": %s')
            ->end()
            ->scalarPrototype()->end()
          ->end()
        ->end()
      ->end();

    return $node;
  }

  /**
   * mergeStyleAxes
   * The axes of the project merged with the default axes, key by key: an axis given partially (only its values)
   * keeps the other keys of the default axis; the axes with "enabled: false" are removed.
   *
   * @param array<string, array{enabled?: bool, responsive?: bool, values?: array<int, mixed>}> $axes axes of the project
   *
   * @return array<string, array{enabled: bool, responsive: bool, values: array<int, mixed>}>
   *
   * @throws InvalidConfigurationException when an enabled axis has no values
   */
  public static function mergeStyleAxes(array $axes): array
  {
    $merged = self::DEFAULT_STYLE_AXES;
    foreach ($axes as $name => $axis)
    {
      // An empty list of values is the value of the configuration when no value is given
      if ([] === ($axis['values'] ?? []))
      {
        unset($axis['values']);
      }
      $axis = array_replace($merged[$name] ?? ['enabled' => true, 'responsive' => false, 'values' => []], $axis);
      $merged[$name] = ['enabled' => (bool) $axis['enabled'], 'responsive' => (bool) $axis['responsive'], 'values' => $axis['values']];
    }

    $merged = array_filter($merged, static fn (array $axis): bool => $axis['enabled']);
    foreach ($merged as $name => $axis)
    {
      if ([] === $axis['values'])
      {
        throw self::noValues((string) $name);
      }
    }

    return $merged;
  }

  /**
   * checkExplicitValues
   * An enabled axis given with "values: []" is refused (an empty list is also the value of the configuration when
   * no value is given: it is checked before the normalisation).
   *
   * @param array<array-key, mixed> $axes axes of one configuration file
   *
   * @return array<array-key, mixed>
   *
   * @throws InvalidConfigurationException when an enabled axis is given with an empty list of values
   */
  public static function checkExplicitValues(array $axes): array
  {
    foreach ($axes as $name => $axis)
    {
      if (\is_array($axis) && \array_key_exists('values', $axis) && [] === $axis['values'] && false !== ($axis['enabled'] ?? true))
      {
        throw self::noValues((string) $name);
      }
    }

    return $axes;
  }

  /**
   * noValues
   *
   * @param string $name
   *
   * @return InvalidConfigurationException
   */
  private static function noValues(string $name): InvalidConfigurationException
  {
    return new InvalidConfigurationException(\sprintf('The style axis "%s" of "austral_content_block.style_axes" has no values: give its values, or "enabled: false" to remove it.', $name));
  }

  /**
   * isValidNames
   * The keys contain only lowercase letters, digits, "_" and "-", starting with a letter.
   *
   * @param array<array-key, mixed> $values the values by name
   *
   * @return bool
   */
  public static function isValidNames(array $values): bool
  {
    foreach (array_keys($values) as $name)
    {
      if (!\is_string($name) || 1 !== preg_match(self::NAME_PATTERN, $name))
      {
        return false;
      }
    }

    return true;
  }

  /**
   * isValidHosts
   * The hosts are host names only: no scheme, path, port or wildcard.
   *
   * @param array<array-key, mixed> $hosts
   *
   * @return bool
   */
  public static function isValidHosts(array $hosts): bool
  {
    foreach ($hosts as $host)
    {
      if (!\is_string($host) || 1 !== preg_match('/^(?=.{1,253}\z)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/i', $host))
      {
        return false;
      }
    }

    return true;
  }
}
