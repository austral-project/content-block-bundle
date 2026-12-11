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

namespace Austral\ContentBlockBundle\Tests\Bridge\GraphicItems;

use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemPicto;
use Austral\GraphicItemsBundle\Bridge\Form\GraphicItemField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The picto of an EditorComponent in its admin form, with graphic-items-bundle: its selector of pictos.
 */
#[CoversClass(GraphicItemPicto::class)]
final class GraphicItemPictoTest extends TestCase
{
  /**
   * testThePictoIsTheSelectorOfGraphicItems
   *
   * @return void
   */
  public function testThePictoIsTheSelectorOfGraphicItems(): void
  {
    $field = new GraphicItemPicto()->field('graphicItem', ['label' => 'fields.graphicItem.entitled', 'helper' => 'help']);

    self::assertInstanceOf(GraphicItemField::class, $field);
    self::assertSame('graphicItem', $field->getName());
    self::assertSame('fields.graphicItem.entitled', $field->getLabel());
    self::assertSame('help', $field->getPresentation()['helper']);
  }
}
