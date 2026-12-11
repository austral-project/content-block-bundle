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

namespace Austral\ContentBlockBundle\Cache;

use Austral\CacheBundle\Cache\CacheTag;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Event\CacheRebuildEvent;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Loader\ComponentLoader;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Austral ContentBlock Cache.
 *
 * The two levels of cache of the content blocks, in the render pool of cache-bundle (austral_cache.render), used only
 * when austral_content_block.cache.enabled AND austral_cache.enabled are true and RenderCache::disable() was not
 * called (preview); otherwise the loaders and the renderer are called as without cache.
 *
 * - Level 1, hydration: the tree of an area of an owner (key: owner, area, language, and the context of cache-bundle:
 *   locale, domain…) and the library or navigation of a keyname. The tree is kept with its internal links as signed
 *   placeholders (resolved at output), and the values of the data providers are their parameters (the providers and the
 *   current link of a navigation run at each request). Tagged with the owners, EditorComponents and libraries it uses
 *   (ContentBlockCacheTags), and the keyname of a library or navigation.
 * - Level 2, render: the HTML of a block whose Block::isRenderCacheable() (render cache checkbox, not a navigation, no
 *   dynamic block in it), on a channel, through RenderCache::get(): the HTML keeps the placeholders of the internal
 *   links. Tagged with the tags of its blocks and the entities of its fields "object" / "objects" (and their
 *   translations, ContentBlockCacheListener). Not used for a render with extra values (recipient of an email…), nor
 *   for the blocks of a navigation (current link). The block is rendered with a reduced context, without owner nor
 *   request (RenderContext::forRenderCache()): the template of a block that can be cached must not depend on the
 *   owner, the request or the visitor (no context.owner, context.request, app.request, app.user, app.session,
 *   csrf_token), nor on other entities than its own values and the objects of its fields; the functions
 *   austral_content_block(), austral_library() and austral_navigation() render nothing in it; the picto of a graphic
 *   item is read by its keyname (a custom picto changed: clear the cache).
 *
 * Keys: their variable part (owner, area, language, keyname, block, channel) is hashed, with a fingerprint of
 * kernel.secret: a rotation of the secret (the signed placeholders change) is a cache miss. The pool must be private
 * to the application. clear() invalidates every entry of the bundle (button of the admin, austral:cache:rebuild).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ContentBlockCache implements ContentBlockCacheInterface
{
  /**
   * Name of the trees of the owners (RenderCache keys and tags).
   */
  public const string TREE = 'content_block_tree';

  /**
   * Name of the libraries and navigations by keyname.
   */
  public const string KEYNAME = 'content_block_keyname';

  /**
   * Name of the HTML of the blocks.
   */
  public const string BLOCK = 'content_block_block';

  /**
   * ContentBlockCache constructor
   *
   * @param RenderCache                 $renderCache render cache of cache-bundle: keys (context), level 2, disable()
   * @param TagAwareCacheInterface|null $pool        render pool of cache-bundle (austral_cache.render), null without cache
   * @param ContentBlockCacheTags       $tags
   * @param TreeSerializer              $serializer
   * @param bool                        $enabled     austral_content_block.cache.enabled
   * @param LoggerInterface|null        $logger
   * @param string                      $secret      kernel.secret: its fingerprint is in the keys
   */
  public function __construct(
    private readonly RenderCache $renderCache,
    private readonly ?TagAwareCacheInterface $pool,
    private readonly ContentBlockCacheTags $tags,
    private readonly TreeSerializer $serializer,
    private readonly bool $enabled = false,
    private readonly ?LoggerInterface $logger = null,
    #[\SensitiveParameter] private readonly string $secret = '',
  ) {
  }

  /**
   * fingerprint
   * A fingerprint of kernel.secret (8 characters), in the keys and in the format of the cached trees.
   *
   * @param string $secret
   *
   * @return string
   */
  public static function fingerprint(#[\SensitiveParameter] string $secret): string
  {
    return substr(hash_hmac('sha256', 'austral_content_block.cache', $secret), 0, 8);
  }

  /**
   * isEnabled
   * Both options are enabled, the pool exists and the cache is not disabled for the request (preview).
   *
   * @return bool
   */
  public function isEnabled(): bool
  {
    return $this->enabled && null !== $this->pool && $this->renderCache->isEnabled();
  }

  /**
   * trees
   * The trees of an area of owners: from the cache, the missing ones loaded by $load (one owner by call).
   *
   * @param list<ComponentsInterface>                                                           $owners
   * @param string                                                                              $area
   * @param string|null                                                                         $locale
   * @param \Closure(list<ComponentsInterface>): array<string, array<string, ContentBlockTree>> $load
   *
   * @return array<string, array<string, ContentBlockTree>> trees by owner key, then area
   */
  public function trees(array $owners, string $area, ?string $locale, \Closure $load): array
  {
    if (!$this->isEnabled())
    {
      return $load($owners);
    }
    $trees = [];
    foreach ($owners as $owner)
    {
      $key = ComponentLoader::ownerKey($owner);
      $tree = $this->fetch(self::TREE, $this->id($key, $area, $locale), function () use ($load, $owner, $key, $area): array {
        $tree = $load([$owner])[$key][$area] ?? new ContentBlockTree($owner->getClassname(), $owner->getId(), $area);

        return [$tree, [ContentBlockCacheTags::owner($owner->getClassname(), $owner->getId()), ...$this->tags->forBlocks($tree->blocks)]];
      });
      $trees[$key][$area] = $tree instanceof ContentBlockTree ? $tree : new ContentBlockTree($owner->getClassname(), $owner->getId(), $area);
    }

    return $trees;
  }

  /**
   * keyname
   * A library or a navigation by its keyname (null: it does not exist, kept in the cache too, until a library or
   * navigation with this keyname is saved).
   *
   * @param string                   $type    "library" or "navigation"
   * @param string                   $keyname
   * @param string|null              $locale
   * @param \Closure(): (Block|null) $load
   *
   * @return Block|null
   */
  public function keyname(string $type, string $keyname, ?string $locale, \Closure $load): ?Block
  {
    if (!$this->isEnabled())
    {
      return $load();
    }
    $block = $this->fetch(self::KEYNAME, $this->id($type, $keyname, $locale), function () use ($load, $type, $keyname): array {
      $block = $load();

      return [$block, [ContentBlockCacheTags::keyname($type, $keyname), ...$this->tags->forBlocks(null !== $block ? [$block] : [])]];
    });

    return $block instanceof Block ? $block : null;
  }

  /**
   * renderBlock
   * The HTML of a block (with the placeholders of its internal links): from the render cache when the block can be
   * kept there, rendered by $render with the reduced context of the render cache (no owner, no request: see the
   * class); rendered by $render with the context otherwise.
   *
   * @param Block                           $block
   * @param RenderContext                   $context
   * @param \Closure(RenderContext): string $render
   *
   * @return string
   */
  public function renderBlock(Block $block, RenderContext $context, \Closure $render): string
  {
    if (!$this->isEnabled() || !$context->cache || [] !== $context->extra || !$block->isRenderCacheable())
    {
      return $render($context);
    }
    $cacheContext = $context->forRenderCache();

    return $this->renderCache->get(self::BLOCK, $this->id($block->id, $context->channel, $context->locale), static fn (): string => $render($cacheContext), [], $this->tags->forRender($block));
  }

  /**
   * clear
   * Invalidates every tree, library, navigation and render of the content blocks, in every context.
   *
   * @return void
   */
  public function clear(): void
  {
    $this->renderCache->invalidateTags([CacheTag::forRender(self::TREE), CacheTag::forRender(self::KEYNAME), CacheTag::forRender(self::BLOCK)]);
  }

  /**
   * onRebuild
   * austral:cache:rebuild (CacheRebuildEvent): the entries of the bundle are invalidated (cache-bundle clears its pools
   * first); they are rebuilt by the next requests.
   *
   * @param CacheRebuildEvent $event
   *
   * @return void
   */
  public function onRebuild(CacheRebuildEvent $event): void
  {
    if ($event->isRender())
    {
      $this->clear();
    }
  }

  /**
   * id
   * The variable part of a key, hashed (no collision through the characters replaced in the keys), with the
   * fingerprint of kernel.secret.
   *
   * @param string|null ...$parts
   *
   * @return string
   */
  private function id(?string ...$parts): string
  {
    return hash('xxh128', implode("\x1F", array_map(static fn (?string $part): string => $part ?? "\x00", $parts))."\x1E".self::fingerprint($this->secret));
  }

  /**
   * fetch
   * An entry of level 1: read from the pool, or built by $build (the data and its tags), kept when it can be
   * serialised. A string of the pool that is not valid (another version) is rebuilt.
   *
   * @param string                                                             $name
   * @param string                                                             $id
   * @param \Closure(): array{0: ContentBlockTree|Block|null, 1: list<string>} $build
   *
   * @return ContentBlockTree|Block|null
   */
  private function fetch(string $name, string $id, \Closure $build): ContentBlockTree|Block|null
  {
    $pool = $this->pool;
    if (null === $pool)
    {
      return $build()[0];
    }
    $key = $this->renderCache->key($name, $id);
    /** @var \ArrayObject<string, ContentBlockTree|Block|null> $built the data built by the callback on a miss */
    $built = new \ArrayObject();
    $callback = function (ItemInterface $item, bool &$save) use ($build, $name, $built): string {
      [$data, $tags] = $build();
      $built['data'] = $data;
      $serialized = $this->serializer->serialize($data);
      if (null === $serialized)
      {
        $this->logger?->notice('Content block: an entry of the cache "{name}" holds an object that cannot be cached, it is built at each request.', ['name' => $name]);
        $save = false;

        return '';
      }
      $item->tag(array_values(array_unique([CacheTag::forRender($name), ...$tags])));

      return $serialized;
    };
    $serialized = $pool->get($key, $callback);
    if (!$built->offsetExists('data'))
    {
      [$valid, $data] = $this->serializer->unserialize($serialized);
      if ($valid)
      {
        return $data;
      }
      // Another version of the format: rebuilt
      $pool->delete($key);
      $pool->get($key, $callback);
    }
    $data = $built['data'] ?? null;

    return $data instanceof ContentBlockTree || $data instanceof Block ? $data : null;
  }
}
