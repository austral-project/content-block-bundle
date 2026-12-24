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

namespace Austral\ContentBlockBundle\Bridge\Seo;

use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\Cache\ContentBlockCacheInterface;
use Austral\ContentBlockBundle\Cache\NoContentBlockCache;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Field\JsonLdRole;
use Austral\ContentBlockBundle\Loader\ComponentLoader;
use Austral\ContentBlockBundle\Object\ObjectResolver;
use Austral\ContentBlockBundle\Owner\OwnerResolver;
use Austral\ContentBlockBundle\Render\RenderContextFactory;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;
use Austral\ContentBlockBundle\Value\Link;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Austral\ContentBlockBundle\Value\RichText;
use Austral\ContentBlockBundle\Value\Title;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Content Block Json Ld Reader (bridge of seo-bundle).
 *
 * What the JSON-LD of a page reads in the blocks of its object, by the roles JSON-LD of the fields (JsonLdRole, set on
 * the fields of the components in the admin, Block::$jsonLdRoles), without rendering any block:
 * - questions(): the questions and answers of the FAQ: a field "question" and a field "answer" of the same level (the
 *   first level of a block, or the fields of a list: a question by row);
 * - objects(): the objects listed by the blocks: the objects chosen in the fields "object" / "objects" with the role
 *   "list of objects" (enabled objects of the targets of the bundle, ObjectResolver) and the objects given by the data
 *   providers of the dynamic blocks that implement the optional contract ItemListDataProviderInterface; null when the
 *   blocks of the page list no object.
 *
 * Which blocks go through their data provider: every block rendered on the page whose data provider implements
 * ItemListDataProviderInterface, with or without a field with the role "list of objects" (a dynamic block such as
 * "latest news" often has no field of objects). Implementing the contract is the opt-in: a data provider that must not
 * count for the JSON-LD does not implement it, or gives an empty iterable for this block.
 *
 * The limit is shared by the whole page: the objects are counted across the blocks, in the order of the page, and the
 * data provider of a block receives the limit left after the objects already read (the objects chosen by hand in the
 * previous blocks and in this block, the objects given by the previous data providers), so that it never loads more
 * objects than the list can still take. An object given again (already read) is counted once: the list can then be
 * shorter than the limit, never longer. A data provider is read until the limit is reached, ITEMS_READ_MAX values at
 * most (the same bound as seo-bundle, ItemListLoader::ITEMS_READ_MAX): a provider that gives the same object again
 * and again (an endless generator) cannot hold the page.
 *
 * The blocks are the ones the page renders: the trees of every area of the owner (AreaRegistry), chosen as the
 * renderer chooses them (OwnerResolver), in the language given by the caller (the language of the context of the URL
 * of the page, UrlContext::$language), through the cache of the trees when it is enabled (the same entries as the
 * render: no query when the page was already rendered once), else loaded by the ComponentLoader in two queries; only
 * the blocks rendered on the channel of the owner, with the blocks of the libraries placed in them, without the
 * navigations. The libraries called by austral_library() in a Twig template (a layout, the template of a block) are
 * not in the trees of the page: they are not read. The data providers are called only through
 * ItemListDataProviderInterface::items() (never provide(), nothing is rendered), with a RenderContext of the channel
 * of the owner, in the language of the page; a data provider that does not implement it is ignored. The blocks of a
 * page are read once by request, the objects listed once by request and by limit (kernel.reset). Called while the
 * <head> of a page is rendered: nothing is thrown (logged).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ContentBlockJsonLdReader implements ResetInterface
{
  /**
   * Values read at most from the data provider of a block (the objects given again included).
   */
  public const int ITEMS_READ_MAX = 1000;

  /**
   * @var array<string, array{channel: string, blocks: list<array{0: Block, 1: ComponentsInterface}>}> blocks with a role or a data provider, with their owner
   */
  private array $blocks = [];

  /**
   * @var array<string, non-empty-list<object>|null> objects listed by key of the object, the language and the limit
   */
  private array $objects = [];

  /**
   * @var ContentBlockCacheInterface cache of the trees (NoContentBlockCache without cache-bundle)
   */
  private readonly ContentBlockCacheInterface $cache;

  /**
   * ContentBlockJsonLdReader constructor
   *
   * @param ComponentLoader                 $componentLoader
   * @param OwnerResolver                   $ownerResolver
   * @param AreaRegistry                    $areaRegistry
   * @param ObjectResolver                  $objectResolver
   * @param DataProviderRegistry            $dataProviders   data providers of the dynamic blocks
   * @param RenderContextFactory            $contextFactory  context given to the data providers
   * @param ContentBlockCacheInterface|null $cache           cache of the trees (null: no cache, without cache-bundle)
   * @param LoggerInterface|null            $logger
   */
  public function __construct(
    private readonly ComponentLoader $componentLoader,
    private readonly OwnerResolver $ownerResolver,
    private readonly AreaRegistry $areaRegistry,
    private readonly ObjectResolver $objectResolver,
    private readonly DataProviderRegistry $dataProviders,
    private readonly RenderContextFactory $contextFactory,
    ?ContentBlockCacheInterface $cache = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
    $this->cache = $cache ?? new NoContentBlockCache();
  }

  /**
   * questions
   * The questions of the FAQ of the blocks of an object, in the order of the page, at most $limit: the texts as
   * stored (HTML of a wysiwyg answer, without its internal links), a question or an answer empty left out.
   *
   * @param object $object
   * @param string $locale language of the page (UrlContext::$language)
   * @param int    $limit
   *
   * @return list<array{question: string, answer: string}>
   */
  public function questions(object $object, string $locale, int $limit): array
  {
    $questions = [];
    foreach ($this->blocks($object, $locale)['blocks'] as [$block])
    {
      foreach ($this->pairs($block->jsonLdRoles) as [$parent, $question, $answer])
      {
        foreach ($this->levels($block->values, $parent) as $level)
        {
          $questionText = $this->text($level[$question] ?? null);
          $answerText = $this->text($level[$answer] ?? null);
          if (null !== $questionText && null !== $answerText)
          {
            $questions[] = ['question' => $questionText, 'answer' => $answerText];
            if (\count($questions) >= $limit)
            {
              return $questions;
            }
          }
        }
      }
    }

    return $questions;
  }

  /**
   * objects
   * The objects listed by the blocks of an object, in the order of the page, each one once, at most $limit: in each
   * block, the objects chosen in its fields with the role "list of objects" (enabled objects of the targets,
   * ObjectResolver), then the objects given by its data provider when it implements ItemListDataProviderInterface,
   * asked for the limit left after the objects already read;
   * null when the blocks list no object (no such block, or blocks whose fields and data providers give nothing): the
   * JSON-LD then uses the next source of the list (the source set in the admin).
   *
   * @param object $object
   * @param string $locale language of the page (UrlContext::$language)
   * @param int    $limit
   *
   * @return non-empty-list<object>|null
   */
  public function objects(object $object, string $locale, int $limit): ?array
  {
    $key = spl_object_id($object).'|'.$locale.'|'.$limit;
    if (!\array_key_exists($key, $this->objects))
    {
      $this->objects[$key] = $this->loadObjects($object, $locale, $limit);
    }

    return $this->objects[$key];
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->blocks = [];
    $this->objects = [];
  }

  /**
   * loadObjects
   * The objects listed by the blocks of an object (objects()), null when there is none.
   *
   * @param object $object
   * @param string $locale
   * @param int    $limit
   *
   * @return non-empty-list<object>|null
   */
  private function loadObjects(object $object, string $locale, int $limit): ?array
  {
    $read = $this->blocks($object, $locale);
    $references = [];
    $objects = [];
    foreach ($read['blocks'] as [$block, $owner])
    {
      foreach ($this->references($block) as $reference)
      {
        if (isset($references[(string) $reference]))
        {
          continue;
        }
        $references[(string) $reference] = true;
        $found = $this->objectResolver->resolve($reference);
        if (null !== $found)
        {
          $objects[spl_object_id($found)] = $found;
          if (\count($objects) >= $limit)
          {
            return array_values($objects);
          }
        }
      }
      // The data provider is asked only for what the list can still take
      foreach ($this->provided($block, $owner, $read['channel'], $locale, $limit - \count($objects)) as $provided)
      {
        $objects[spl_object_id($provided)] = $provided;
        if (\count($objects) >= $limit)
        {
          return array_values($objects);
        }
      }
    }

    return [] !== $objects ? array_values($objects) : null;
  }

  /**
   * references
   * The references of the objects chosen in the fields of a block with the role "list of objects", in the order of
   * its values.
   *
   * @param Block $block
   *
   * @return list<ObjectRef>
   */
  private function references(Block $block): array
  {
    $references = [];
    foreach ($block->jsonLdRoles as $path => $role)
    {
      if (JsonLdRole::ItemList->value !== $role)
      {
        continue;
      }
      $segments = explode('.', $path);
      $field = array_pop($segments);
      foreach ($this->levels($block->values, $segments) as $level)
      {
        $value = $level[$field] ?? null;
        foreach (\is_array($value) ? $value : [$value] as $reference)
        {
          if ($reference instanceof ObjectRef)
          {
            $references[] = $reference;
          }
        }
      }
    }

    return $references;
  }

  /**
   * provided
   * The objects given by the data provider of a block when it implements ItemListDataProviderInterface, each one once,
   * at most $limit, ITEMS_READ_MAX values read at most, without rendering the block; none without data provider, when
   * it does not implement the contract, or when it throws or gives a value that is not an object (logged).
   *
   * @param Block               $block
   * @param ComponentsInterface $owner   owner of the tree of the block (the owner of the context of the render)
   * @param string              $channel channel of the owner
   * @param string              $locale  language of the page
   * @param int                 $limit   the limit left after the objects already read (at least 1)
   *
   * @return list<object>
   */
  private function provided(Block $block, ComponentsInterface $owner, string $channel, string $locale, int $limit): array
  {
    if (null === $block->dataProvider || $limit < 1)
    {
      return [];
    }
    $objects = [];
    $read = 0;
    try
    {
      $items = $this->dataProviders->items($block, $this->contextFactory->create($channel, $owner, [], $locale), $limit);
      foreach ($items ?? [] as $item)
      {
        if (\count($objects) >= $limit || $read >= self::ITEMS_READ_MAX)
        {
          break;
        }
        ++$read;
        // A value that is not an object breaks the contract: TypeError, logged below
        $objects[spl_object_id($item)] = $item;
      }
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('Content block: the data provider "{name}" of the block {id} ({keyname}) cannot give its objects to the JSON-LD: {message}', [
        'name' => $block->dataProvider,
        'id' => $block->id,
        'keyname' => $block->keyname,
        'message' => $exception->getMessage(),
        'exception' => $exception,
      ]);

      return [];
    }

    return array_values($objects);
  }

  /**
   * blocks
   * The blocks with a role JSON-LD or a data provider rendered on the page of an object, in the order of the page,
   * each one with the owner of its tree, and the channel of the owner; none when the object carries no block or when
   * they cannot be loaded (logged).
   *
   * @param object $object
   * @param string $locale
   *
   * @return array{channel: string, blocks: list<array{0: Block, 1: ComponentsInterface}>}
   */
  private function blocks(object $object, string $locale): array
  {
    $key = spl_object_id($object).'|'.$locale;
    if (!isset($this->blocks[$key]))
    {
      $channel = '';
      $blocks = [];
      try
      {
        $candidates = $this->ownerResolver->candidates($object);
        if ([] !== $candidates)
        {
          $channel = $candidates[0]->getContentBlockChannel();
          foreach ($this->trees($candidates, $locale) as $chosen)
          {
            $this->collect($chosen['tree']->blocks, $channel, $chosen['owner'], $blocks);
          }
        }
      }
      catch (\Throwable $exception)
      {
        $this->logger?->error('Content block: the blocks of the object {class} cannot be read for its JSON-LD: {message}', [
          'class' => $object::class,
          'message' => $exception->getMessage(),
          'exception' => $exception,
        ]);
        $blocks = [];
      }
      $this->blocks[$key] = ['channel' => $channel, 'blocks' => $blocks];
    }

    return $this->blocks[$key];
  }

  /**
   * trees
   * The trees of every area of the owners of an object, each one with its owner, chosen as the renderer chooses them:
   * through the cache of the trees area by area when it is enabled (the keys of the render), else every area in one
   * load (two queries).
   *
   * @param list<ComponentsInterface> $candidates
   * @param string                    $locale
   *
   * @return list<array{owner: ComponentsInterface, tree: ContentBlockTree}>
   */
  private function trees(array $candidates, string $locale): array
  {
    $areas = [];
    foreach ($candidates as $candidate)
    {
      array_push($areas, ...$this->areaRegistry->areas($candidate->getClassname()));
    }
    $areas = array_values(array_unique($areas));
    $cached = $this->cache instanceof ContentBlockCache && $this->cache->isEnabled();
    $all = $cached ? [] : $this->componentLoader->load($candidates, $areas, $locale);
    $trees = [];
    foreach ($areas as $area)
    {
      $areaTrees = $cached
        ? $this->cache->trees($candidates, $area, $locale, fn (array $owners): array => $this->componentLoader->load($owners, [$area], $locale))
        : $all;
      $chosen = $this->ownerResolver->choose($candidates, $areaTrees, $area);
      if (null !== $chosen)
      {
        $trees[] = $chosen;
      }
    }

    return $trees;
  }

  /**
   * collect
   * The blocks with a role JSON-LD or a data provider among blocks and the blocks they contain, in the order of the
   * page, with the owner of their tree: a block without template for the channel is not rendered (nor its blocks), a
   * navigation is left out.
   *
   * @param list<Block>                                   $blocks
   * @param string                                        $channel
   * @param ComponentsInterface                           $owner
   * @param list<array{0: Block, 1: ComponentsInterface}> $found
   *
   * @return void
   */
  private function collect(array $blocks, string $channel, ComponentsInterface $owner, array &$found): void
  {
    foreach ($blocks as $block)
    {
      if ($block->isNavigation() || !$block->hasTemplate($channel))
      {
        continue;
      }
      if ([] !== $block->jsonLdRoles || null !== $block->dataProvider)
      {
        $found[] = [$block, $owner];
      }
      $this->collect($block->getChildren(), $channel, $owner, $found);
    }
  }

  /**
   * pairs
   * The pairs of a question and an answer of the same level of a block: the path of their level (keynames of the
   * lists and groups), the keyname of the question, the keyname of the answer.
   *
   * @param array<string, string> $roles roles by path of the fields
   *
   * @return list<array{0: list<string>, 1: string, 2: string}>
   */
  private function pairs(array $roles): array
  {
    $levels = [];
    foreach ($roles as $path => $role)
    {
      $name = JsonLdRole::FaqQuestion->value === $role ? 'question' : (JsonLdRole::FaqAnswer->value === $role ? 'answer' : null);
      if (null === $name)
      {
        continue;
      }
      $segments = explode('.', $path);
      $field = array_pop($segments);
      $levels[implode('.', $segments)][$name] ??= [$segments, $field];
    }
    $pairs = [];
    foreach ($levels as $level)
    {
      if (isset($level['question'], $level['answer']))
      {
        $pairs[] = [$level['question'][0], $level['question'][1], $level['answer'][1]];
      }
    }

    return $pairs;
  }

  /**
   * levels
   * The levels of values on a path of keynames: the values of the block, then the row of each group and each row of
   * each list of the path.
   *
   * @param array<array-key, mixed> $values   values of the block
   * @param list<string>            $segments keynames of the lists and groups
   *
   * @return list<array<array-key, mixed>>
   */
  private function levels(array $values, array $segments): array
  {
    $levels = [$values];
    foreach ($segments as $segment)
    {
      $next = [];
      foreach ($levels as $level)
      {
        $value = $level[$segment] ?? null;
        if (!\is_array($value))
        {
          continue;
        }
        if (!array_is_list($value))
        {
          // A group: its fields
          $next[] = $value;
          continue;
        }
        foreach ($value as $row)
        {
          // A list: its rows
          if (\is_array($row))
          {
            $next[] = $row;
          }
        }
      }
      $levels = $next;
    }

    return $levels;
  }

  /**
   * text
   * The text of a value of a field of text (text, textarea, title, wysiwyg without its internal links), null when it is
   * empty or not a text.
   *
   * @param mixed $value
   *
   * @return string|null
   */
  private function text(mixed $value): ?string
  {
    $text = match (true)
    {
      \is_string($value) => $value,
      $value instanceof Title => $value->text,
      $value instanceof RichText => (string) preg_replace(Link::PLACEHOLDER_PATTERN, '', $value->getUnsafeHtml()),
      default => null,
    };

    return null !== $text && '' !== trim($text) ? $text : null;
  }
}
