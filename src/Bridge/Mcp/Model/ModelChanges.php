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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Model;

use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Translation\McpTranslator;

/**
 * Austral Model Changes.
 *
 * The errors and the warnings of a call of the tools content_block_model_create and content_block_model_update: each
 * error with the operation that made it (its index from 0, its name), the field (its path of keynames, "items.title")
 * and the property ("keyname", "options.max", "templates.web"); the warnings (a keyname changed, a template not
 * found) do not stop the save.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelChanges
{
  /**
   * @var list<array{operation: int|null, op: string|null, field: string|null, property: string|null, message: string}>
   */
  private array $errors = [];

  /**
   * @var list<string>
   */
  private array $warnings = [];

  /**
   * The operation applied, from 0 (null: the model given to the creation, or the form).
   */
  private ?int $operation = null;

  /**
   * Name of the operation applied.
   */
  private ?string $op = null;

  /**
   * ModelChanges constructor
   *
   * @param McpTranslator $translator
   */
  public function __construct(private readonly McpTranslator $translator)
  {
  }

  /**
   * focus
   * The operation whose errors come next.
   *
   * @param int|null    $operation
   * @param string|null $op
   *
   * @return void
   */
  public function focus(?int $operation, ?string $op): void
  {
    $this->operation = $operation;
    $this->op = $op;
  }

  /**
   * addError
   * An error of the operation in focus, translated.
   *
   * @param string|null           $field      path of the field, null for the model
   * @param string|null           $property
   * @param string                $key        translation key (domain austral)
   * @param array<string, string> $parameters
   *
   * @return void
   */
  public function addError(?string $field, ?string $property, string $key, array $parameters = []): void
  {
    $this->addMessage($field, $property, $this->translator->trans($key, $parameters));
  }

  /**
   * addMessage
   * An error of the operation in focus, already translated (an error of the form).
   *
   * @param string|null $field
   * @param string|null $property
   * @param string      $message
   *
   * @return void
   */
  public function addMessage(?string $field, ?string $property, string $message): void
  {
    $this->errors[] = ['operation' => $this->operation, 'op' => $this->op, 'field' => $field, 'property' => $property, 'message' => $message];
  }

  /**
   * addWarning
   * A warning, translated: the model is saved.
   *
   * @param string                $key        translation key (domain austral)
   * @param array<string, string> $parameters
   *
   * @return void
   */
  public function addWarning(string $key, array $parameters = []): void
  {
    $warning = $this->translator->trans($key, $parameters);
    if (!\in_array($warning, $this->warnings, true))
    {
      $this->warnings[] = $warning;
    }
  }

  /**
   * hasErrors
   *
   * @return bool
   */
  public function hasErrors(): bool
  {
    return [] !== $this->errors;
  }

  /**
   * errors
   *
   * @return list<array{operation: int|null, op: string|null, field: string|null, property: string|null, message: string}>
   */
  public function errors(): array
  {
    return $this->errors;
  }

  /**
   * warnings
   *
   * @return list<string>
   */
  public function warnings(): array
  {
    return $this->warnings;
  }

  /**
   * failed
   * The error of a call that cannot be saved: nothing is saved, the errors are in the details.
   *
   * @return McpToolException
   */
  public function failed(): McpToolException
  {
    return new McpToolException('content_block.mcp.model_errors.invalid', ['%count%' => (string) \count($this->errors)], ['errors' => $this->errors]);
  }
}
