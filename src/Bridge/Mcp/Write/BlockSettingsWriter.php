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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Write;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockStylesType;
use Austral\McpBundle\Exception\McpToolException;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Block Settings Writer.
 *
 * The variant and the styles sent by the AI for a block, written into the data submitted to its form, as the editor of
 * the admin submits them: the variant by its keyname (null: the default variant of the component); the styles by axis,
 * a value, null (the default value of the axis) or the values by breakpoint ({"base": …, "<breakpoint>": …}, base
 * required, for a responsive axis); the axes not sent keep their value. The values themselves are checked by the forms.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class BlockSettingsWriter
{
  /**
   * variant
   *
   * @param EditorBlock          $block
   * @param FormInterface<mixed> $form    form of the block
   * @param array<string, mixed> $data    data of the block, changed
   * @param mixed                $variant
   *
   * @return void
   *
   * @throws McpToolException when the component has no variant, or not this one
   */
  public function variant(EditorBlock $block, FormInterface $form, array &$data, mixed $variant): void
  {
    $variants = null === $block->library ? array_map('strval', array_keys($block->editorComponent?->getVariants() ?? [])) : [];
    if (!$form->has(ContentBlockBlockType::VARIANT))
    {
      if (null !== $variant)
      {
        throw new McpToolException('content_block.mcp.errors.no_variant');
      }

      return;
    }
    $variant ??= $block->editorComponent?->getDefaultVariant() ?? $variants[0] ?? null;
    if (!\is_string($variant) || !\in_array($variant, $variants, true))
    {
      throw new McpToolException('content_block.mcp.errors.unknown_variant', ['%variant%' => \is_scalar($variant) ? (string) $variant : '', '%variants%' => implode(', ', $variants)]);
    }
    $data[ContentBlockBlockType::VARIANT] = $variant;
  }

  /**
   * styles
   * The axes sent; an error of an axis does not stop the others.
   *
   * @param EditorBlock          $block
   * @param FormInterface<mixed> $form    form of the block
   * @param array<string, mixed> $data    data of the block, changed
   * @param mixed                $styles
   * @param EditorState          $state
   * @param EditorChanges        $changes
   *
   * @return void
   */
  public function styles(EditorBlock $block, FormInterface $form, array &$data, mixed $styles, EditorState $state, EditorChanges $changes): void
  {
    if (!\is_array($styles) || ([] !== $styles && array_is_list($styles)))
    {
      $changes->addError(ContentBlockBlockType::STYLES, new McpToolException('content_block.mcp.errors.styles_object'));

      return;
    }
    $stylesForm = $form->has(ContentBlockBlockType::STYLES) ? $form->get(ContentBlockBlockType::STYLES) : null;
    $axes = null !== $stylesForm ? array_values(array_filter(array_map('strval', array_keys(iterator_to_array($stylesForm))), static fn (string $name): bool => !str_contains($name, ContentBlockStylesType::SEPARATOR))) : [];
    $stylesData = \is_array($data[ContentBlockBlockType::STYLES] ?? null) ? $data[ContentBlockBlockType::STYLES] : [];
    foreach ($styles as $axis => $value)
    {
      $axis = (string) $axis;
      try
      {
        if (!\in_array($axis, $axes, true))
        {
          throw new McpToolException('content_block.mcp.errors.unknown_axis', ['%axis%' => $axis, '%axes%' => implode(', ', $axes)]);
        }
        $stylesData = $this->axis($block, $axis, $value, $stylesData, $state);
      }
      catch (McpToolException $exception)
      {
        $changes->addError(ContentBlockBlockType::STYLES.'.'.$axis, $exception);
      }
    }
    if (null !== $stylesForm)
    {
      $data[ContentBlockBlockType::STYLES] = $stylesData;
    }
  }

  /**
   * axis
   * The value of an axis written into the data of the styles.
   *
   * @param EditorBlock          $block
   * @param string               $axis
   * @param mixed                $value
   * @param array<string, mixed> $stylesData
   * @param EditorState          $state
   *
   * @return array<string, mixed>
   *
   * @throws McpToolException when the value is not a value, null or the values by breakpoint with their base, or a
   *                          breakpoint is not one of the axis
   */
  private function axis(EditorBlock $block, string $axis, mixed $value, array $stylesData, EditorState $state): array
  {
    $responsive = $state->isResponsive($axis) ? array_map('strval', array_keys($state->breakpoints)) : [];
    $byBreakpoint = [];
    if (null === $value)
    {
      $default = $block->editorComponent?->getStyleAxes()[$axis]['default'] ?? null;
      $base = \is_string($default) ? $default : '';
    }
    elseif (\is_string($value))
    {
      $base = $value;
    }
    elseif (\is_array($value) && !array_is_list($value))
    {
      $base = \is_string($value['base'] ?? null) ? $value['base'] : throw new McpToolException('content_block.mcp.errors.style_base', ['%axis%' => $axis]);
      unset($value['base']);
      foreach ($value as $breakpoint => $breakpointValue)
      {
        if (!\in_array((string) $breakpoint, $responsive, true) || !\is_string($breakpointValue))
        {
          throw new McpToolException('content_block.mcp.errors.style_breakpoint', ['%axis%' => $axis, '%breakpoint%' => (string) $breakpoint, '%breakpoints%' => implode(', ', $responsive)]);
        }
        $byBreakpoint[(string) $breakpoint] = $breakpointValue;
      }
    }
    else
    {
      throw new McpToolException('content_block.mcp.errors.styles_object');
    }
    $stylesData[$axis] = $base;
    foreach ($responsive as $breakpoint)
    {
      $name = $axis.ContentBlockStylesType::SEPARATOR.$breakpoint;
      $stylesData[$name.ContentBlockStylesType::SEPARATOR.ContentBlockStylesType::ENABLED] = isset($byBreakpoint[$breakpoint]) ? '1' : null;
      if (isset($byBreakpoint[$breakpoint]))
      {
        $stylesData[$name] = $byBreakpoint[$breakpoint];
      }
    }

    return $stylesData;
  }
}
