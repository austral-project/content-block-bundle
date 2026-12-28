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

namespace Austral\ContentBlockBundle\Render;

use Austral\ContentBlockBundle\Cache\ContentBlockCacheInterface;
use Austral\ContentBlockBundle\Cache\NoContentBlockCache;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Exception\InvalidTemplateException;
use Austral\ContentBlockBundle\Html\WysiwygSanitizer;
use Austral\ContentBlockBundle\Link\LinkPlaceholderResolver;
use Austral\ContentBlockBundle\Loader\ComponentLoader;
use Austral\ContentBlockBundle\Loader\LibraryLoader;
use Austral\ContentBlockBundle\Owner\OwnerResolver;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;
use Austral\ContentBlockBundle\Value\RichText;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Environment;
use Twig\Markup;

/**
 * Austral ContentBlock Renderer.
 *
 * Renders the blocks of an owner, a library or a navigation on a channel:
 * - format html: the template of each block for the channel (a block without template for the channel is not
 *   rendered there), its blocks and slots rendered first and given to it (content, slots); the wrappers of the bundle
 *   around the area, the slots, the libraries and the navigations; a missing template renders the fallback template
 *   (a comment with kernel.debug, nothing otherwise: a container whose template is missing drops its blocks too);
 * - format json: the tree serialised (no template), each block with the data of its data provider, the wysiwyg
 *   texts cleaned. A block is in a json channel when its EditorComponent has an entry for this channel in its
 *   templates (true, or a path that is not used: the entry is the permission).
 *
 * Links are resolved once, at output: the tree and the HTML of the blocks keep the signed placeholders of the internal
 * links, replaced in the final HTML or JSON (LinkPlaceholderResolver::replace()). Only a navigation resolves its links
 * in the tree (current link, default label): it is never cached. The data providers are called at each render. The
 * render of a block (renderBlock(), HTML with placeholders) and the load of a tree are separate so that the cache of
 * lot 3 can wrap them.
 *
 * Options of the render (Twig functions): channel (the channel of the owner by default), locale (the one of the
 * request by default), extra (values given to the templates and the data providers: recipient of an email…), cache
 * (false: the cache of the content blocks is not used, for the preview of the admin).
 *
 * In the template of a block kept in the render cache, the functions austral_content_block(), austral_library() and
 * austral_navigation() render nothing (a warning is logged): their links and current link would be frozen in the cache.
 *
 * Cache (lot 3, ContentBlockCache): the trees, libraries and navigations come from the hydration cache and the HTML
 * of the blocks that can be kept in cache from the render cache; the data providers, the current link of the
 * navigations and the replacement of the placeholders of the internal links run at each render.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ContentBlockRenderer implements ResetInterface
{
  /**
   * @var int depth of the renders kept in the render cache in progress: the Twig functions render nothing there
   */
  private int $renderCacheDepth = 0;

  /**
   * @var ContentBlockCacheInterface cache of the trees and renders
   */
  private readonly ContentBlockCacheInterface $cache;

  /**
   * @var NoContentBlockCache used for a render with the option cache: false
   */
  private readonly NoContentBlockCache $noCache;

  /**
   * ContentBlockRenderer constructor
   *
   * @param Environment                     $twig
   * @param ComponentLoader                 $componentLoader
   * @param LibraryLoader                   $libraryLoader
   * @param OwnerResolver                   $ownerResolver
   * @param TemplateResolver                $templateResolver
   * @param RenderContextFactory            $contextFactory
   * @param DataProviderRegistry            $dataProviders
   * @param LinkPlaceholderResolver         $linkResolver
   * @param WysiwygSanitizer                $wysiwygSanitizer
   * @param LoggerInterface|null            $logger
   * @param ContentBlockCacheInterface|null $cache            cache of the trees and renders (null: no cache, without cache-bundle)
   */
  public function __construct(
    private readonly Environment $twig,
    private readonly ComponentLoader $componentLoader,
    private readonly LibraryLoader $libraryLoader,
    private readonly OwnerResolver $ownerResolver,
    private readonly TemplateResolver $templateResolver,
    private readonly RenderContextFactory $contextFactory,
    private readonly DataProviderRegistry $dataProviders,
    private readonly LinkPlaceholderResolver $linkResolver,
    private readonly WysiwygSanitizer $wysiwygSanitizer,
    private readonly ?LoggerInterface $logger = null,
    ?ContentBlockCacheInterface $cache = null,
  ) {
    $this->noCache = new NoContentBlockCache();
    $this->cache = $cache ?? $this->noCache;
  }

  /**
   * renderObject
   * The blocks of an area of an object (see OwnerResolver for the masters and their translations).
   *
   * @param object               $object
   * @param string               $area
   * @param array<string, mixed> $options channel, locale, extra
   *
   * @return string
   */
  public function renderObject(object $object, string $area = ComponentsInterface::DEFAULT_AREA, array $options = []): string
  {
    if ($this->isInRenderCache('austral_content_block'))
    {
      return '';
    }
    $chosen = $this->chooseTree($object, $area, $options);

    return null !== $chosen ? $this->renderTree($chosen['tree'], $chosen['context']) : '';
  }

  /**
   * normalizeObject
   * The blocks of an area of an object as an array (API), with the same owner as renderObject() (see OwnerResolver
   * for the masters and their translations): normalize() of its tree on the channel of the options. Null when the
   * object has no owner of blocks or no tree for the area.
   *
   * @param object               $object
   * @param string               $area
   * @param array<string, mixed> $options channel (a json channel; the channel of the owner by default), locale, extra
   *
   * @return array{area: string, blocks: list<array<string, mixed>>}|null
   */
  public function normalizeObject(object $object, string $area = ComponentsInterface::DEFAULT_AREA, array $options = []): ?array
  {
    $chosen = $this->chooseTree($object, $area, $options);

    return null !== $chosen ? $this->normalize($chosen['tree'], $chosen['context']) : null;
  }

  /**
   * renderLibrary
   * A library called by its keyname, nothing when it does not exist.
   *
   * @param string               $keyname
   * @param array<string, mixed> $options channel, locale, extra
   *
   * @return string
   */
  public function renderLibrary(string $keyname, array $options = []): string
  {
    if ($this->isInRenderCache('austral_library'))
    {
      return '';
    }
    $context = $this->context($options, ComponentsInterface::DEFAULT_CHANNEL, null);
    $load = fn (): ?Block => $this->libraryLoader->library($keyname, $context->locale);
    $block = $this->cacheOf($context)->keyname('library', $keyname, $context->locale, $load);
    if (null === $block)
    {
      $this->logger?->notice('Content block: the library "{keyname}" does not exist, has no enabled translation or is not on this domain.', ['keyname' => $keyname]);

      return '';
    }

    return $this->renderRoot($block, $context);
  }

  /**
   * renderNavigation
   * A navigation called by its keyname, its links marked current against the request; nothing when it does not exist.
   *
   * @param string               $keyname
   * @param array<string, mixed> $options channel, locale, extra
   *
   * @return string
   */
  public function renderNavigation(string $keyname, array $options = []): string
  {
    if ($this->isInRenderCache('austral_navigation'))
    {
      return '';
    }
    $context = $this->context($options, ComponentsInterface::DEFAULT_CHANNEL, null);
    $load = fn (): ?Block => $this->libraryLoader->navigation($keyname, $context->locale);
    $block = $this->cacheOf($context)->keyname('navigation', $keyname, $context->locale, $load);
    if (null === $block)
    {
      $this->logger?->notice('Content block: the navigation "{keyname}" does not exist, has no enabled translation or is not on this domain.', ['keyname' => $keyname]);

      return '';
    }

    return $this->renderRoot($block, $context, true);
  }

  /**
   * renderTree
   * The blocks of an area (tree loaded by the ComponentLoader) on the channel of the context.
   *
   * @param ContentBlockTree $tree
   * @param RenderContext    $context
   *
   * @return string
   */
  public function renderTree(ContentBlockTree $tree, RenderContext $context): string
  {
    if (Configuration::FORMAT_JSON === $context->format)
    {
      return $this->linkResolver->replace($this->json(['area' => $tree->area, 'blocks' => $this->normalizeBlocks($tree->blocks, $context)]), true);
    }
    $content = $this->renderBlocks($tree->blocks, $context);
    if ('' === $content)
    {
      return '';
    }

    return $this->linkResolver->replace($this->twig->render($this->templateResolver->wrapper(TemplateResolver::AREA, $context->channel), [
      'tree' => $tree,
      'area' => $tree->area,
      'content' => new Markup($content, 'UTF-8'),
      'channel' => $context->channel,
      'context' => $context,
    ]));
  }

  /**
   * renderBlock
   * One block and the blocks it contains, on the channel of the context: empty when it has no template for the
   * channel. The HTML keeps the signed placeholders of the internal links (it can be cached): the caller replaces
   * them in its final output with LinkPlaceholderResolver::replace().
   *
   * @param Block         $block
   * @param RenderContext $context
   *
   * @return string
   */
  public function renderBlock(Block $block, RenderContext $context): string
  {
    if (!$block->hasTemplate($context->channel))
    {
      return '';
    }
    $slots = [];
    foreach ($block->slots as $slot => $blocks)
    {
      $slotContent = $this->renderBlocks($blocks, $context);
      $slots[$slot] = new Markup('' === $slotContent ? '' : $this->twig->render($this->templateResolver->wrapper(TemplateResolver::SLOT, $context->channel), [
        'block' => $block,
        'slot' => $slot,
        'content' => new Markup($slotContent, 'UTF-8'),
        'channel' => $context->channel,
        'context' => $context,
      ]), 'UTF-8');
    }
    $content = $this->renderBlocks($block->blocks, $context);
    if (($block->isLibrary() || $block->isNavigation()) && '' === $content)
    {
      return '';
    }

    return $this->twig->render($this->template($block, $context), [
      'block' => $block,
      'values' => $block->values,
      'data' => $this->dataProviders->provide($block, $context),
      'classes' => $block->getClass(),
      'styles' => $block->styles,
      'anchor' => $block->anchor,
      'content' => new Markup($content, 'UTF-8'),
      'slots' => $slots,
      'channel' => $context->channel,
      'context' => $context,
    ]);
  }

  /**
   * normalize
   * The tree of an area for a json channel, as an array (API): each block with the data of its data provider, the
   * links resolved in the tree (no output string to replace them in), the wysiwyg texts cleaned, without the blocks
   * that have no entry for the channel.
   *
   * @param ContentBlockTree $tree
   * @param RenderContext    $context
   *
   * @return array{area: string, blocks: list<array<string, mixed>>}
   */
  public function normalize(ContentBlockTree $tree, RenderContext $context): array
  {
    $blocks = array_map(fn (Block $block): Block => $this->linkResolver->resolveBlock($block), $tree->blocks);

    return ['area' => $tree->area, 'blocks' => $this->normalizeBlocks($blocks, $context)];
  }

  /**
   * chooseTree
   * The tree of an area of an object and the context of its render: the owner chosen among the candidates of the
   * object (OwnerResolver), the trees from the cache of the context; null when the object has no owner of blocks or no
   * tree for the area.
   *
   * @param object               $object
   * @param string               $area
   * @param array<string, mixed> $options channel, locale, extra, cache
   *
   * @return array{tree: ContentBlockTree, context: RenderContext}|null
   */
  private function chooseTree(object $object, string $area, array $options): ?array
  {
    $candidates = $this->ownerResolver->candidates($object);
    if ([] === $candidates)
    {
      return null;
    }
    $context = $this->context($options, $candidates[0]->getContentBlockChannel(), $object);
    $load = fn (array $owners): array => $this->componentLoader->load(array_values($owners), [$area], $context->locale);
    $trees = $this->cacheOf($context)->trees($candidates, $area, $context->locale, $load);
    $chosen = $this->ownerResolver->choose($candidates, $trees, $area);
    if (null === $chosen)
    {
      return null;
    }

    return ['tree' => $chosen['tree'], 'context' => $context->withOwner($chosen['owner'])];
  }

  /**
   * renderRoot
   * A library or a navigation called from a layout, its links resolved at output (in the tree for a navigation).
   *
   * @param Block         $block
   * @param RenderContext $context
   * @param bool          $navigation true to resolve the links in the tree and mark the links of the current page
   *
   * @return string
   */
  private function renderRoot(Block $block, RenderContext $context, bool $navigation = false): string
  {
    if ($navigation)
    {
      // The current link is resolved in the tree: no block of a navigation goes in the render cache
      $block = $this->linkResolver->resolveBlock($block, true);
      $context = $context->withCache(false);
    }
    if (Configuration::FORMAT_JSON === $context->format)
    {
      return $this->linkResolver->replace($this->json($this->normalizeBlocks([$block], $context)[0] ?? []), true);
    }

    return $this->linkResolver->replace($this->renderCached($block, $context));
  }

  /**
   * renderCached
   * The HTML of a block from the render cache when it can be kept there (ContentBlockCache), rendered otherwise.
   *
   * @param Block         $block
   * @param RenderContext $context
   *
   * @return string
   */
  private function renderCached(Block $block, RenderContext $context): string
  {
    return $this->cacheOf($context)->renderBlock($block, $context, function (RenderContext $renderContext) use ($block): string {
      if (!$renderContext->inRenderCache || $this->renderCacheDepth > 0)
      {
        return $this->renderBlock($block, $renderContext);
      }
      // A render kept in the render cache: the Twig functions of the bundle render nothing in it (renderCacheDepth)
      ++$this->renderCacheDepth;
      try
      {
        return $this->renderBlock($block, $renderContext);
      }
      finally
      {
        --$this->renderCacheDepth;
      }
    });
  }

  /**
   * isInRenderCache
   * Whether a render kept in the render cache is in progress: a Twig function of the bundle called by its template
   * (austral_content_block, austral_library, austral_navigation) renders nothing (its links and current link would be
   * frozen in the cache), with a warning.
   *
   * @param string $function
   *
   * @return bool
   */
  private function isInRenderCache(string $function): bool
  {
    if (0 === $this->renderCacheDepth)
    {
      return false;
    }
    $this->logger?->warning('Content block: {function}() is not rendered in the template of a block kept in the render cache.', ['function' => $function]);

    return true;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->renderCacheDepth = 0;
  }

  /**
   * cacheOf
   * The cache of a render: none with the option cache: false (preview) or for the blocks of a navigation.
   *
   * @param RenderContext $context
   *
   * @return ContentBlockCacheInterface
   */
  private function cacheOf(RenderContext $context): ContentBlockCacheInterface
  {
    return $context->cache ? $this->cache : $this->noCache;
  }

  /**
   * renderBlocks
   *
   * @param list<Block>   $blocks
   * @param RenderContext $context
   *
   * @return string
   */
  private function renderBlocks(array $blocks, RenderContext $context): string
  {
    $html = '';
    foreach ($blocks as $block)
    {
      $html .= $this->renderCached($block, $context);
    }

    return $html;
  }

  /**
   * template
   * The template of a block for the channel, the fallback template when it is not valid or does not exist.
   *
   * @param Block         $block
   * @param RenderContext $context
   *
   * @return string
   */
  private function template(Block $block, RenderContext $context): string
  {
    if ($block->isLibrary() || $block->isNavigation())
    {
      $default = $this->templateResolver->wrapper($block->isLibrary() ? TemplateResolver::LIBRARY : TemplateResolver::NAVIGATION, $context->channel);
      $template = $block->wrapperTemplate;
      if (null === $template || '' === trim($template))
      {
        return $default;
      }
    }
    else
    {
      $template = (string) $block->getTemplate($context->channel);
    }
    try
    {
      $name = $this->templateResolver->resolve($template);
      if ($this->templateResolver->exists($name))
      {
        return $name;
      }
      $this->logger?->error('Content block: the template "{template}" of the block {id} ({keyname}) does not exist.', ['template' => $name, 'id' => $block->id, 'keyname' => $block->keyname]);
    }
    catch (InvalidTemplateException $exception)
    {
      $this->logger?->error('Content block: the block {id} ({keyname}) is rendered with the fallback template: {message}', ['id' => $block->id, 'keyname' => $block->keyname, 'message' => $exception->getMessage()]);
    }

    return $this->templateResolver->wrapper(TemplateResolver::FALLBACK, $context->channel);
  }

  /**
   * normalizeBlocks
   *
   * @param list<Block>   $blocks
   * @param RenderContext $context
   *
   * @return list<array<string, mixed>>
   */
  private function normalizeBlocks(array $blocks, RenderContext $context): array
  {
    $normalized = [];
    foreach ($blocks as $block)
    {
      if (!$block->hasTemplate($context->channel))
      {
        continue;
      }
      $slots = [];
      foreach ($block->slots as $slot => $children)
      {
        $slots[$slot] = $this->normalizeBlocks($children, $context);
      }
      $normalized[] = [
        'id' => $block->id,
        'type' => $block->type,
        'keyname' => $block->keyname,
        'variant' => $block->variant,
        'values' => $this->normalizeValues($block->values),
        'data' => $this->normalizeValues($this->dataProviders->provide($block, $context)),
        'styles' => $block->styles,
        'classes' => $block->classes,
        'anchor' => $block->anchor,
        'cssClass' => $block->cssClass,
        'blocks' => $this->normalizeBlocks($block->blocks, $context),
        'slots' => $slots,
      ];
    }

    return $normalized;
  }

  /**
   * normalizeValues
   * The values of a block and the data of its data provider for a json channel: the wysiwyg texts cleaned, their internal links resolved, the dates in ISO 8601
   * (DATE_ATOM, as the dates of a period).
   *
   * @param array<array-key, mixed> $values
   *
   * @return array<array-key, mixed>
   */
  private function normalizeValues(array $values): array
  {
    foreach ($values as $key => $value)
    {
      if ($value instanceof RichText)
      {
        $values[$key] = $this->linkResolver->replace($this->wysiwygSanitizer->sanitize($value));
      }
      elseif ($value instanceof \DateTimeInterface)
      {
        $values[$key] = $value->format(\DATE_ATOM);
      }
      elseif (\is_array($value))
      {
        $values[$key] = $this->normalizeValues($value);
      }
    }

    return $values;
  }

  /**
   * context
   *
   * @param array<string, mixed> $options
   * @param string               $defaultChannel
   * @param object|null          $owner
   *
   * @return RenderContext
   */
  private function context(array $options, string $defaultChannel, ?object $owner): RenderContext
  {
    $channel = \is_string($options['channel'] ?? null) ? $options['channel'] : $defaultChannel;
    $locale = \is_string($options['locale'] ?? null) ? $options['locale'] : null;
    $extra = \is_array($options['extra'] ?? null) ? $options['extra'] : [];

    return $this->contextFactory->create($channel, $owner, $extra, $locale, false !== ($options['cache'] ?? true));
  }

  /**
   * json
   * JSON safe in an HTML page (the Twig functions mark their result as safe).
   *
   * @param array<array-key, mixed> $data
   *
   * @return string
   */
  private function json(array $data): string
  {
    return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_PRESERVE_ZERO_FRACTION);
  }
}
