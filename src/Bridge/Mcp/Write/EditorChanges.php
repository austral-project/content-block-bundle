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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Write;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Translation\McpTranslator;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Editor Changes.
 *
 * The operations of one call of <module>_blocks_update applied to the blocks of an editor, before its submission
 * (BlocksWriter): the tree of the blocks of the area (every block is in one place: a parent, '' for the first level,
 * and a slot; the order of each place), the form of each block and the data submitted to it, its values as the AI
 * reads them; the block of each operation; the files to import; the errors, by operation, block and field.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class EditorChanges
{
  /**
   * Files imported by a call, at most.
   */
  public const int MAX_IMPORTS = 20;

  /**
   * Rows of lists and groups sent, copied or added by a call, at most (each one is a form of values): the rows of the
   * rows included.
   */
  public const int MAX_ROWS = 500;

  /**
   * @var int rows sent, copied or added by the call (countRow())
   */
  private int $rows = 0;

  /**
   * @var array<string, array{block: EditorBlock, form: FormInterface<mixed>, data: array<string, mixed>, values: array<string, mixed>, parent: string, slot: string|null, enabled: bool, source: string}> blocks by key
   */
  private array $blocks = [];

  /**
   * @var array<string, list<string>> keys of the blocks of each place, in their order (place())
   */
  private array $places = [];

  /**
   * @var array<int, string|null> key of the block of each operation, by its index (null while it is not known)
   */
  private array $operations = [];

  /**
   * @var array<int, string> name of each operation
   */
  private array $opNames = [];

  /**
   * @var array<string, int> operation that changed each block last
   */
  private array $changedBy = [];

  /**
   * @var array<string, PendingImport> files to import, by key
   */
  private array $imports = [];

  /**
   * @var list<array{operation: int|null, op: string|null, block: string|null, field: string|null, message: string}>
   */
  private array $errors = [];

  /**
   * @var int|null operation applied
   */
  private ?int $operation = null;

  /**
   * @var string|null key of the block changed by the operation applied
   */
  private ?string $block = null;

  /**
   * @var string prefix of the fields of the errors: a block added inside the block of the operation ("blocks[0].")
   */
  private string $prefix = '';

  /**
   * EditorChanges constructor
   *
   * @param McpTranslator $translator
   */
  public function __construct(private readonly McpTranslator $translator)
  {
  }

  /**
   * place
   * The key of a place: a parent block ('' for the first level) and a slot.
   *
   * @param string      $parent
   * @param string|null $slot
   *
   * @return string
   */
  public static function place(string $parent, ?string $slot): string
  {
    return $parent."\0".(string) $slot;
  }

  /**
   * newKey
   * The key of a new block or of a new row of a list (EditorBlock::NEW_KEY_PATTERN).
   *
   * @return string
   */
  public static function newKey(): string
  {
    return 'n'.bin2hex(random_bytes(8));
  }

  /**
   * has
   *
   * @param string $key
   *
   * @return bool
   */
  public function has(string $key): bool
  {
    return isset($this->blocks[$key]);
  }

  /**
   * count
   * The blocks of the area.
   *
   * @return int
   */
  public function count(): int
  {
    return \count($this->blocks);
  }

  /**
   * block
   *
   * @param string $key
   *
   * @return EditorBlock
   */
  public function block(string $key): EditorBlock
  {
    return $this->blocks[$key]['block'];
  }

  /**
   * form
   * The form of a block: in the editor, or the prototype of a new block.
   *
   * @param string $key
   *
   * @return FormInterface<mixed>
   */
  public function form(string $key): FormInterface
  {
    return $this->blocks[$key]['form'];
  }

  /**
   * data
   * The data submitted to the form of a block.
   *
   * @param string $key
   *
   * @return array<string, mixed>
   */
  public function data(string $key): array
  {
    return $this->blocks[$key]['data'];
  }

  /**
   * setData
   *
   * @param string               $key
   * @param array<string, mixed> $data
   *
   * @return void
   */
  public function setData(string $key, array $data): void
  {
    $this->blocks[$key]['data'] = $data;
  }

  /**
   * values
   * The values of a block as the AI reads them.
   *
   * @param string $key
   *
   * @return array<string, mixed>
   */
  public function values(string $key): array
  {
    return $this->blocks[$key]['values'];
  }

  /**
   * setValues
   *
   * @param string               $key
   * @param array<string, mixed> $values
   *
   * @return void
   */
  public function setValues(string $key, array $values): void
  {
    $this->blocks[$key]['values'] = $values;
  }

  /**
   * isEnabled
   *
   * @param string $key
   *
   * @return bool
   */
  public function isEnabled(string $key): bool
  {
    return $this->blocks[$key]['enabled'];
  }

  /**
   * setEnabled
   *
   * @param string $key
   * @param bool   $enabled
   *
   * @return void
   */
  public function setEnabled(string $key, bool $enabled): void
  {
    $this->blocks[$key]['enabled'] = $enabled;
  }

  /**
   * parent
   * The parent of a block, '' at the first level.
   *
   * @param string $key
   *
   * @return string
   */
  public function parent(string $key): string
  {
    return $this->blocks[$key]['parent'];
  }

  /**
   * slot
   *
   * @param string $key
   *
   * @return string|null
   */
  public function slot(string $key): ?string
  {
    return $this->blocks[$key]['slot'];
  }

  /**
   * source
   * The block a new block is a copy of, '' for another block.
   *
   * @param string $key
   *
   * @return string
   */
  public function source(string $key): string
  {
    return $this->blocks[$key]['source'];
  }

  /**
   * children
   * The keys of the blocks of a place, in their order.
   *
   * @param string      $parent
   * @param string|null $slot
   *
   * @return list<string>
   */
  public function children(string $parent, ?string $slot): array
  {
    return $this->places[self::place($parent, $slot)] ?? [];
  }

  /**
   * slots
   * The places of the blocks of a parent: its blocks by slot ('' for a container).
   *
   * @param string $parent
   *
   * @return array<string, list<string>>
   */
  public function slots(string $parent): array
  {
    $slots = [];
    foreach ($this->places as $place => $keys)
    {
      [$placeParent, $slot] = explode("\0", $place, 2);
      if ($placeParent === $parent)
      {
        $slots[$slot] = $keys;
      }
    }

    return $slots;
  }

  /**
   * places
   * Every place and its blocks, in their order.
   *
   * @return array<string, list<string>>
   */
  public function places(): array
  {
    return $this->places;
  }

  /**
   * isInside
   * Whether a place is in a block: the block itself or one of its blocks.
   *
   * @param string $parent parent of the place, '' for the first level
   * @param string $key
   *
   * @return bool
   */
  public function isInside(string $parent, string $key): bool
  {
    for ($ancestor = $parent; '' !== $ancestor; $ancestor = $this->blocks[$ancestor]['parent'] ?? '')
    {
      if ($ancestor === $key)
      {
        return true;
      }
    }

    return false;
  }

  /**
   * ancestors
   * The keys of the ancestors of a place, from the first level to its parent.
   *
   * @param string $parent
   *
   * @return list<string>
   */
  public function ancestors(string $parent): array
  {
    $ancestors = [];
    for ($ancestor = $parent; '' !== $ancestor; $ancestor = $this->blocks[$ancestor]['parent'] ?? '')
    {
      array_unshift($ancestors, $ancestor);
    }

    return $ancestors;
  }

  /**
   * load
   * A block of the editor, placed after the blocks of its place loaded before it (the order of the editor).
   *
   * @param string               $key
   * @param EditorBlock          $block
   * @param FormInterface<mixed> $form
   * @param array<string, mixed> $data
   * @param array<string, mixed> $values
   * @param string               $parent
   * @param string|null          $slot
   * @param bool                 $enabled
   *
   * @return void
   */
  public function load(string $key, EditorBlock $block, FormInterface $form, array $data, array $values, string $parent, ?string $slot, bool $enabled): void
  {
    $this->blocks[$key] = ['block' => $block, 'form' => $form, 'data' => $data, 'values' => $values, 'parent' => $parent, 'slot' => $slot, 'enabled' => $enabled, 'source' => ''];
    $this->places[self::place($parent, $slot)][] = $key;
  }

  /**
   * insert
   * A new block placed at an index of a place (at its end by default).
   *
   * @param string               $key
   * @param EditorBlock          $block
   * @param FormInterface<mixed> $form    prototype of the block
   * @param array<string, mixed> $data
   * @param array<string, mixed> $values
   * @param string               $parent
   * @param string|null          $slot
   * @param mixed                $index
   * @param bool                 $enabled
   * @param string               $source  block it is a copy of, '' for another block
   *
   * @return void
   *
   * @throws McpToolException when the index is not one of the place
   */
  public function insert(string $key, EditorBlock $block, FormInterface $form, array $data, array $values, string $parent, ?string $slot, mixed $index, bool $enabled = true, string $source = ''): void
  {
    $position = $this->position($parent, $slot, $index);
    $this->blocks[$key] = ['block' => $block, 'form' => $form, 'data' => $data, 'values' => $values, 'parent' => $parent, 'slot' => $slot, 'enabled' => $enabled, 'source' => $source];
    $this->attach($key, $parent, $slot, $position);
  }

  /**
   * move
   * A block and its blocks to another place.
   *
   * @param string      $key
   * @param string      $parent
   * @param string|null $slot
   * @param mixed       $index
   *
   * @return void
   *
   * @throws McpToolException when the place is in the block, or the index is not one of the place
   */
  public function move(string $key, string $parent, ?string $slot, mixed $index): void
  {
    if ($this->isInside($parent, $key))
    {
      throw new McpToolException('content_block.mcp.errors.inside');
    }
    $this->detach($key);
    try
    {
      $position = $this->position($parent, $slot, $index);
    }
    catch (McpToolException $exception)
    {
      $this->attach($key, $this->blocks[$key]['parent'], $this->blocks[$key]['slot'], null);
      throw $exception;
    }
    $this->blocks[$key] = ['parent' => $parent, 'slot' => $slot] + $this->blocks[$key];
    $this->attach($key, $parent, $slot, $position);
  }

  /**
   * remove
   * A block and its blocks, and their files to import.
   *
   * @param string $key
   *
   * @return void
   */
  public function remove(string $key): void
  {
    $this->detach($key);
    $this->forget($key);
  }

  /**
   * position
   * The position of a block placed at an index of a place: its end by default, after its fixed blocks.
   *
   * @param string      $parent
   * @param string|null $slot
   * @param mixed       $index
   *
   * @return int
   *
   * @throws McpToolException when the index is before the fixed blocks or after the end of the place
   */
  private function position(string $parent, ?string $slot, mixed $index): int
  {
    $keys = $this->children($parent, $slot);
    $first = 0;
    while (isset($keys[$first]) && $this->blocks[$keys[$first]]['block']->fixed)
    {
      ++$first;
    }
    if (null === $index)
    {
      return \count($keys);
    }
    if (!\is_int($index) || $index < $first || $index > \count($keys))
    {
      throw new McpToolException('content_block.mcp.errors.index', ['%index%' => \is_scalar($index) ? (string) $index : '', '%min%' => (string) $first, '%max%' => (string) \count($keys)]);
    }

    return $index;
  }

  /**
   * attach
   *
   * @param string      $key
   * @param string      $parent
   * @param string|null $slot
   * @param int|null    $position null for the end
   *
   * @return void
   */
  private function attach(string $key, string $parent, ?string $slot, ?int $position): void
  {
    $keys = $this->children($parent, $slot);
    array_splice($keys, $position ?? \count($keys), 0, [$key]);
    $this->places[self::place($parent, $slot)] = $keys;
  }

  /**
   * detach
   * A block taken out of its place.
   *
   * @param string $key
   *
   * @return void
   */
  private function detach(string $key): void
  {
    $place = self::place($this->blocks[$key]['parent'], $this->blocks[$key]['slot']);
    $this->places[$place] = array_values(array_diff($this->places[$place] ?? [], [$key]));
  }

  /**
   * forget
   * A block removed, its blocks and their files to import.
   *
   * @param string $key
   *
   * @return void
   */
  private function forget(string $key): void
  {
    foreach ($this->slots($key) as $slot => $children)
    {
      unset($this->places[self::place($key, '' !== $slot ? $slot : null)]);
      foreach ($children as $child)
      {
        $this->forget($child);
      }
    }
    foreach ($this->imports as $importKey => $import)
    {
      if ($key === $import->block)
      {
        unset($this->imports[$importKey]);
      }
    }
    unset($this->blocks[$key]);
  }

  /**
   * track
   * The operation applied next, and the block it changes.
   *
   * @param int         $operation
   * @param string      $op
   * @param string|null $block
   *
   * @return void
   */
  public function track(int $operation, string $op, ?string $block): void
  {
    $this->operation = $operation;
    $this->opNames[$operation] = $op;
    $this->operations[$operation] = $block;
    $this->prefix = '';
    $this->focus($block);
  }

  /**
   * focus
   * A block changed by the operation applied (a block added inside the block of the operation), the prefix of the
   * fields of its errors.
   *
   * @param string|null $block
   * @param string|null $prefix null to keep the prefix
   *
   * @return void
   */
  public function focus(?string $block, ?string $prefix = null): void
  {
    $this->block = $block;
    $this->prefix = $prefix ?? $this->prefix;
    if (null !== $block && null !== $this->operation)
    {
      $this->changedBy[$block] = $this->operation;
    }
  }

  /**
   * prefix
   * The prefix of the fields of the errors of the block changed.
   *
   * @return string
   */
  public function prefix(): string
  {
    return $this->prefix;
  }

  /**
   * operations
   * The key of the block of each operation, by its index.
   *
   * @return array<int, string|null>
   */
  public function operations(): array
  {
    return $this->operations;
  }

  /**
   * operationBlock
   * The block added or duplicated by an operation, null when it is not a block of the area.
   *
   * @param int $operation
   *
   * @return string|null
   */
  public function operationBlock(int $operation): ?string
  {
    $key = $this->operations[$operation] ?? null;

    return null !== $key && isset($this->blocks[$key]) && $this->blocks[$key]['block']->isNew() ? $key : null;
  }

  /**
   * opName
   *
   * @param int $operation
   *
   * @return string
   */
  public function opName(int $operation): string
  {
    return $this->opNames[$operation] ?? '';
  }

  /**
   * changedBy
   * The operation that changed a block last, null when no operation changed it.
   *
   * @param string $block
   *
   * @return int|null
   */
  public function changedBy(string $block): ?int
  {
    return $this->changedBy[$block] ?? null;
  }

  /**
   * countRow
   * One more row of a list or a group sent, copied or added by the call, before its form is made.
   *
   * @return void
   *
   * @throws McpToolException when the call has more rows than MAX_ROWS
   */
  public function countRow(): void
  {
    if (++$this->rows > self::MAX_ROWS)
    {
      throw new McpToolException('content_block.mcp.errors.rows_total', ['%max%' => (string) self::MAX_ROWS]);
    }
  }

  /**
   * addImport
   *
   * @param PendingImport $import
   *
   * @return void
   *
   * @throws McpToolException when the call imports more files than MAX_IMPORTS
   */
  public function addImport(PendingImport $import): void
  {
    if (!isset($this->imports[$import->key()]) && \count($this->imports) >= self::MAX_IMPORTS)
    {
      throw new McpToolException('content_block.mcp.errors.imports_max', ['%max%' => (string) self::MAX_IMPORTS]);
    }
    $this->imports[$import->key()] = $import;
  }

  /**
   * removeImport
   * The file of a value is no longer imported (kept or removed by a later operation).
   *
   * @param string $key PendingImport::key()
   *
   * @return void
   */
  public function removeImport(string $key): void
  {
    unset($this->imports[$key]);
  }

  /**
   * imports
   *
   * @param string|null $block the files of a block only
   *
   * @return list<PendingImport>
   */
  public function imports(?string $block = null): array
  {
    return array_values(array_filter($this->imports, static fn (PendingImport $import): bool => null === $block || $block === $import->block));
  }

  /**
   * addError
   * An error of the operation applied, on its block.
   *
   * @param string|null      $field     the field, as named in the errors ("items[0].label"), null for the block
   * @param McpToolException $exception
   *
   * @return void
   */
  public function addError(?string $field, McpToolException $exception): void
  {
    $field = null !== $field ? $this->prefix.$field : ('' !== $this->prefix ? rtrim($this->prefix, '.') : null);
    $this->addMessage($this->operation, $this->block, $field, $this->translator->trans($exception->getMessageKey(), $exception->getParameters()));
  }

  /**
   * addMessage
   * An error already translated.
   *
   * @param int|null    $operation
   * @param string|null $block     key of the block
   * @param string|null $field
   * @param string      $message
   *
   * @return void
   */
  public function addMessage(?int $operation, ?string $block, ?string $field, string $message): void
  {
    $this->errors[] = [
      'operation' => $operation,
      'op' => null !== $operation ? $this->opNames[$operation] ?? null : null,
      // The key of a new block means nothing to the AI: its operation names it
      'block' => null !== $block && isset($this->blocks[$block]) && !$this->blocks[$block]['block']->isNew() ? $block : null,
      'field' => $field,
      'message' => $message,
    ];
  }

  /**
   * errors
   *
   * @return list<array{operation: int|null, op: string|null, block: string|null, field: string|null, message: string}>
   */
  public function errors(): array
  {
    return $this->errors;
  }
}
