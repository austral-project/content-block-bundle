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

namespace Austral\ContentBlockBundle\Field;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;

/**
 * Austral Field Context.
 *
 * What a field type gets to resolve or normalise a value: the field, its resolved options and, for a list or a group,
 * the resolution of the rows of a value (given by the TreeBuilder).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class FieldContext
{
  /**
   * @var \Closure(ComponentValueInterface): list<array<string, mixed>>|null
   */
  private ?\Closure $rowsResolver;

  /**
   * FieldContext constructor
   *
   * @param EditorComponentTypeInterface                                         $field
   * @param array<string, mixed>                                                 $options      options of the field resolved by its type
   * @param string|null                                                          $variant      variant of the block
   * @param (\Closure(ComponentValueInterface): list<array<string, mixed>>)|null $rowsResolver resolution of the rows of a list or a group
   */
  public function __construct(
    public EditorComponentTypeInterface $field,
    public array $options = [],
    public ?string $variant = null,
    ?\Closure $rowsResolver = null,
  ) {
    $this->rowsResolver = $rowsResolver;
  }

  /**
   * option
   *
   * @param string $name
   * @param mixed  $default
   *
   * @return mixed
   */
  public function option(string $name, mixed $default = null): mixed
  {
    return $this->options[$name] ?? $default;
  }

  /**
   * rows
   * The rows of a list or a group: the values of the fields of the children of the field, by keyname.
   *
   * @param ComponentValueInterface $value value of the list or the group
   *
   * @return list<array<string, mixed>>
   */
  public function rows(ComponentValueInterface $value): array
  {
    return null !== $this->rowsResolver ? ($this->rowsResolver)($value) : [];
  }
}
