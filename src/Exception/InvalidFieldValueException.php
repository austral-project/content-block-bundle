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
 * Austral Invalid Field Value Exception.
 *
 * Thrown by FieldTypeInterface::normalize() when a value cannot be saved (an embed URL on a host that is not allowed,
 * a video URL of an unknown provider…). Its message is translatable (domain austral) for the admin.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class InvalidFieldValueException extends \InvalidArgumentException implements TranslatableInterface
{
  /**
   * InvalidFieldValueException constructor
   *
   * @param string                $messageKey translation key (domain austral)
   * @param array<string, string> $parameters parameters of the translation
   * @param string                $message    message in English
   */
  public function __construct(
    private readonly string $messageKey,
    private readonly array $parameters,
    string $message,
  ) {
    parent::__construct($message);
  }

  /**
   * getMessageKey
   *
   * @return string
   */
  public function getMessageKey(): string
  {
    return $this->messageKey;
  }

  /**
   * getParameters
   *
   * @return array<string, string>
   */
  public function getParameters(): array
  {
    return $this->parameters;
  }

  /**
   * {@inheritDoc}
   */
  public function trans(TranslatorInterface $translator, ?string $locale = null): string
  {
    return $translator->trans($this->messageKey, $this->parameters, 'austral', $locale);
  }
}
