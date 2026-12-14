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
use Austral\ContentBlockBundle\Exception\InvalidFieldValueException;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Value\Video;
use Austral\ContentBlockBundle\Video\VideoUrlParser;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Video Field Type.
 *
 * A video given by its URL (content of the value): YouTube, Vimeo, HLS or video file, given as a Video. Its title and
 * its thumbnail are in the data of the value (keys "title", "thumbnail"), read with oEmbed when the value is saved
 * (OEmbedResolver, called by the admin). The URL is parsed and its host checked again when the tree is built; never
 * an HTTP call. Option "ratio": value of the style axis ratio of the player. Replaces the type "movie" of 3.x.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class VideoType extends AbstractFieldType
{
  /**
   * VideoType constructor
   *
   * @param VideoUrlParser $videoUrlParser
   */
  public function __construct(private readonly VideoUrlParser $videoUrlParser)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'video';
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
    if (null === $url)
    {
      $value->setContent(null);

      return;
    }
    $video = $this->videoUrlParser->parse($url);
    if (null === $video)
    {
      throw new InvalidFieldValueException('content_block.field_errors.video', ['%url%' => $url], \sprintf('The URL "%s" is not a video of YouTube or Vimeo, nor a HLS stream or a video file of the site or in https on an allowed host.', $url));
    }
    $value->setContent($video->url);
    $value->setDataValue('provider', $video->provider);
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Video
  {
    $ratio = $context->option('ratio');

    return $this->videoUrlParser->parse($this->text($value), $this->stringData($value, 'title'), $this->stringData($value, 'thumbnail'), \is_string($ratio) ? $ratio : null);
  }
}
