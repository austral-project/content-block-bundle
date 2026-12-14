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

use Austral\ContentBlockBundle\Embed\EmbedUrlValidator;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Exception\InvalidFieldValueException;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Value\Embed;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Embed Field Type.
 *
 * A page embedded by its URL (content of the value), on a host of austral_content_block.embed.allowed_hosts, given as
 * an Embed; never raw HTML. The host is checked when the value is saved and again when the tree is built. Data
 * "title": title of the iframe. Option "ratio": value of the style axis ratio of the iframe.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EmbedType extends AbstractFieldType
{
  /**
   * EmbedType constructor
   *
   * @param EmbedUrlValidator $embedUrlValidator
   */
  public function __construct(private readonly EmbedUrlValidator $embedUrlValidator)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'embed';
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('ratio', null)
      ->setAllowedTypes('ratio', ['null', 'string'])
      ->setAllowedValues('ratio', static fn (?string $ratio): bool => null === $ratio || 1 === preg_match('/^[a-z0-9_-]+\z/', $ratio));
  }

  /**
   * {@inheritDoc}
   */
  public function normalize(ComponentValueInterface $value, FieldContext $context): void
  {
    $url = $this->text($value);
    if (null !== $url && !$this->embedUrlValidator->isAllowed($url))
    {
      throw new InvalidFieldValueException('content_block.field_errors.embed', ['%hosts%' => implode(', ', $this->embedUrlValidator->getAllowedHosts())], \sprintf('The URL "%s" cannot be embedded: an http(s) URL on one of these hosts is expected: %s.', $url, implode(', ', $this->embedUrlValidator->getAllowedHosts())));
    }
    $value->setContent($url);
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Embed
  {
    $url = $this->text($value);
    $host = $this->embedUrlValidator->host($url);
    $ratio = $context->option('ratio');

    return null !== $url && null !== $host ? new Embed($url, $host, $this->stringData($value, 'title'), \is_string($ratio) ? $ratio : null) : null;
  }
}
