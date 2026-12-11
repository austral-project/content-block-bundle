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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\FieldTypeInterface;

/**
 * Austral Field Form Context.
 *
 * What a FieldFormBuilder gets to build the form of one value: the field (EditorComponentType), its type, its
 * options resolved by the type, and the value edited (a ComponentValue, new or loaded, the object of the FormMapper).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class FieldFormContext
{
  /**
   * FieldFormContext constructor
   *
   * @param EditorComponentTypeInterface $field
   * @param FieldTypeInterface           $type
   * @param array<string, mixed>         $options options of the field resolved by its type
   * @param ComponentValueInterface      $value   value edited by the form
   */
  public function __construct(
    public EditorComponentTypeInterface $field,
    public FieldTypeInterface $type,
    public array $options,
    public ComponentValueInterface $value,
  ) {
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
   * label
   * The name of the field given in the EditorComponent (not a translation key).
   *
   * @return string
   */
  public function label(): string
  {
    return (string) ($this->field->getName() ?? $this->field->getKeyname() ?? '');
  }

  /**
   * isRequired
   *
   * @return bool
   */
  public function isRequired(): bool
  {
    return $this->field->getIsRequired();
  }
}
