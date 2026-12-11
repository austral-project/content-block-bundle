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

namespace Austral\ContentBlockBundle\Exception;

/**
 * Austral Unknown Field Type Exception.
 *
 * Thrown by the FieldTypeRegistry when a field (EditorComponentType) declares a type that no service provides. At
 * render the TreeBuilder catches it: the error is logged and the value of the field is null.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class UnknownFieldTypeException extends \InvalidArgumentException
{
  /**
   * UnknownFieldTypeException constructor
   *
   * @param string        $type  name of the type
   * @param array<string> $known names of the known types
   */
  public function __construct(private readonly string $type, array $known = [])
  {
    parent::__construct(\sprintf('The field type "%s" does not exist. Known types: "%s".', $type, implode('", "', $known)));
  }

  /**
   * getType
   *
   * @return string
   */
  public function getType(): string
  {
    return $this->type;
  }
}
