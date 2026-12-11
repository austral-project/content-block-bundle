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

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral ContentBlock In Use Exception.
 *
 * Thrown when a model or a fragment of content still used by blocks is deleted (EditorComponent, Library): its
 * message is translatable (domain austral) for the admin, with the name of the object and the number of blocks.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class ContentBlockInUseException extends \DomainException implements TranslatableInterface
{
  /**
   * ContentBlockInUseException constructor
   *
   * @param string $name    name or keyname of the object
   * @param int    $count   number of blocks using it
   * @param string $message message in English
   */
  public function __construct(
    private readonly string $name,
    private readonly int $count,
    string $message,
  ) {
    parent::__construct($message);
  }

  /**
   * getName
   * Name or keyname of the object used.
   *
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * getCount
   *
   * @return int
   */
  public function getCount(): int
  {
    return $this->count;
  }

  /**
   * {@inheritDoc}
   */
  public function trans(TranslatorInterface $translator, ?string $locale = null): string
  {
    return $translator->trans($this->getMessageKey(), ['%name%' => $this->name, '%count%' => $this->count], 'austral', $locale);
  }

  /**
   * getMessageKey
   * Translation key of the message (domain austral).
   *
   * @return string
   */
  abstract public function getMessageKey(): string;
}
