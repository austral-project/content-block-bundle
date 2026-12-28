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

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp\Model;

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\McpBundle\Exception\McpToolException;

/**
 * Tests of the MCP tools of the component models (content_block_model_get, content_block_model_create,
 * content_block_model_update) on AdminKernel with mcp-bundle and the option austral_content_block.mcp.models: the model
 * "text" (variants, a style axis, a title, a choice, a slot group with a number) and its blocks.
 */
abstract class ModelTestCase extends McpTestCase
{
  /**
   * text
   * The model "text": variants "light" and "dark" (default), the axis "align" (left, center), the fields "title"
   * (required), "choice", "grp" (slot group) and "grp.num".
   *
   * @return EditorComponent
   */
  protected function text(): EditorComponent
  {
    $text = $this->editorComponent('text');
    $text->setCategory('text')->setDescription('A text.');
    $text->setVariants(['light' => ['label' => 'Light', 'default' => false], 'dark' => ['label' => 'Dark', 'default' => true]]);
    $text->setStyleAxes(['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => 'center']]);
    $this->field($text, 'title', 'title', ['tags' => ['h2', 'h3']])->setIsRequired(true);
    $this->field($text, 'choice', 'choice', ['choices' => ['a' => 'A', 'b' => 'B'], 'multiple' => true]);
    $group = $this->field($text, 'grp', 'group', ['slot' => true, 'accepts' => ['categories' => ['text']]]);
    $this->field($text, 'num', 'number', ['min' => 1, 'max' => 2.5], $group);

    return $text;
  }

  /**
   * used
   * A block of the model on a page, with a value of "title" and of "grp.num", the variant "light" and the axis "align"
   * left at the base, center at the breakpoint "lg".
   *
   * @param EditorComponent $text
   *
   * @return Component
   */
  protected function used(EditorComponent $text): Component
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $block = $this->block($page, $text);
    $block->setVariant('light')->setStyles(['align' => ['base' => 'left', 'lg' => 'center']]);
    $this->value($block, 'title', 'Hello');
    $value = new ComponentValue();
    $value->setEditorComponentType($this->fieldOf($text, 'num'))->setContent('2');
    $block->addComponentValue($value);
    $this->doctrine()->persist($value);

    return $block;
  }

  /**
   * fieldOf
   * A field of a model by its keyname, at any level.
   *
   * @param EditorComponent $model
   * @param string          $keyname
   *
   * @return EditorComponentType
   */
  protected function fieldOf(EditorComponent $model, string $keyname): EditorComponentType
  {
    $field = $model->getFields()->filter(static fn (EditorComponentTypeInterface $field): bool => $keyname === $field->getKeyname())->first();
    self::assertInstanceOf(EditorComponentType::class, $field);

    return $field;
  }

  /**
   * ids
   * The ids of the fields of a model, by keyname.
   *
   * @param EditorComponent $model
   *
   * @return array<string, string>
   */
  protected static function ids(EditorComponent $model): array
  {
    $ids = [];
    foreach ($model->getFields() as $field)
    {
      $ids[(string) $field->getKeyname()] = $field->getId();
    }

    return $ids;
  }

  /**
   * errors
   * The errors of a failure: [field, property] by error.
   *
   * @param McpToolException $exception
   *
   * @return list<array{0: string|null, 1: string|null}>
   */
  protected static function errors(McpToolException $exception): array
  {
    self::assertSame('content_block.mcp.model_errors.invalid', $exception->getMessageKey());
    $errors = $exception->getDetails()['errors'] ?? null;
    self::assertIsArray($errors);

    return array_values(array_map(static fn (array $error): array => [$error['field'], $error['property']], $errors));
  }

  /**
   * messages
   * The messages of the errors of a failure.
   *
   * @param McpToolException $exception
   *
   * @return list<string>
   */
  protected static function messages(McpToolException $exception): array
  {
    $errors = $exception->getDetails()['errors'] ?? null;
    self::assertIsArray($errors);

    return array_values(array_map(static fn (array $error): string => $error['message'], $errors));
  }

  /**
   * reload
   * The model as saved in the database.
   *
   * @param string $id
   *
   * @return EditorComponent
   */
  protected function reload(string $id): EditorComponent
  {
    $this->doctrine()->clear();
    $model = $this->doctrine()->find(EditorComponent::class, $id);
    self::assertInstanceOf(EditorComponent::class, $model);

    return $model;
  }

  /**
   * rows
   * The rows of an entity in the database.
   *
   * @param class-string $class
   *
   * @return int
   */
  protected function rows(string $class): int
  {
    return \count($this->doctrine()->getRepository($class)->findAll());
  }
}
