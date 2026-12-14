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
use Austral\ContentBlockBundle\Value\Title;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Title Field Type.
 *
 * A title (content of the value) and its tag, chosen in the tags of the field (option "tags", data "tags" of the
 * value as in 3.x). A tag out of the list becomes the first tag of the list.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TitleType extends AbstractFieldType
{
  /**
   * Default tags of a title.
   */
  public const array DEFAULT_TAGS = ['h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span'];

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'title';
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('tags', self::DEFAULT_TAGS)
      ->setAllowedTypes('tags', 'string[]')
      ->setNormalizer('tags', static function (OptionsResolver $options, array $tags): array {
        $tags = array_values(array_intersect(array_map(strtolower(...), $tags), Title::TAGS));

        return [] === $tags ? self::DEFAULT_TAGS : $tags;
      });
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Title
  {
    $text = $this->text($value);
    if (null === $text)
    {
      return null;
    }
    /** @var list<string> $tags */
    $tags = $context->option('tags', self::DEFAULT_TAGS);
    $tag = strtolower($this->stringData($value, 'tags') ?? $this->stringData($value, 'tag') ?? '');

    return new Title($text, \in_array($tag, $tags, true) ? $tag : $tags[0]);
  }
}
