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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm;

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder\DefaultFieldFormBuilder;

/**
 * Austral Field Form Builder Registry.
 *
 * The builder of the admin form of each field type: the first builder (tag austral_content_block.field_form_builder,
 * by priority) that supports the type, the default builder (a text) otherwise. The builder found for a type is kept.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class FieldFormBuilderRegistry
{
  /**
   * @var array<string, FieldFormBuilderInterface> builders found, by type
   */
  private array $byType = [];

  /**
   * FieldFormBuilderRegistry constructor
   *
   * @param iterable<FieldFormBuilderInterface> $builders by priority
   * @param DefaultFieldFormBuilder             $default  builder of the types that no builder supports
   */
  public function __construct(
    private readonly iterable $builders,
    private readonly DefaultFieldFormBuilder $default,
  ) {
  }

  /**
   * get
   *
   * @param string $type
   *
   * @return FieldFormBuilderInterface
   */
  public function get(string $type): FieldFormBuilderInterface
  {
    if (isset($this->byType[$type]))
    {
      return $this->byType[$type];
    }
    foreach ($this->builders as $builder)
    {
      if ($builder->supports($type))
      {
        return $this->byType[$type] = $builder;
      }
    }

    return $this->byType[$type] = $this->default;
  }
}
