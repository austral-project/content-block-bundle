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

namespace Austral\ContentBlockBundle\Field\Type;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Value\Link;

/**
 * Austral Button Field Type.
 *
 * A link or a button: its label (content of the value), its type from the closed list (internal, external, file,
 * phone, email), its URL (columns link_*), target, title, anchor (data) and picto (link_picto), given as a Link. An
 * internal link is a placeholder resolved at render.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ButtonType extends AbstractFieldType
{
  /**
   * ButtonType constructor
   *
   * @param LinkFactory $linkFactory
   */
  public function __construct(private readonly LinkFactory $linkFactory)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'button';
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Link
  {
    return $this->linkFactory->fromValue($value);
  }
}
