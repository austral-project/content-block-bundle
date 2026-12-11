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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Form;

use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockObjectsType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockStylesType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;

/**
 * The form types of the editor that do not need the admin: the objects in their order, the styles by breakpoint.
 */
#[CoversClass(ContentBlockObjectsType::class)]
#[CoversClass(ContentBlockStylesType::class)]
final class FormTypesTest extends TestCase
{
  /**
   * @var FormFactoryInterface
   */
  private FormFactoryInterface $factory;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->factory = Forms::createFormFactoryBuilder()->addType(new ContentBlockObjectsType())->getFormFactory();
  }

  /**
   * testTheObjectsKeepTheSubmittedOrder
   *
   * @return void
   */
  public function testTheObjectsKeepTheSubmittedOrder(): void
  {
    $choices = ['Alpha' => 'Page:1', 'Beta' => 'Page:2', 'Gamma' => 'Page:3'];
    $form = $this->factory->create(ContentBlockObjectsType::class, null, ['choices' => $choices, 'max' => 3]);
    $form->submit(['Page:3', 'Page:1']);
    self::assertTrue($form->isValid());
    self::assertSame(['Page:3', 'Page:1'], $form->getData(), 'The order of the user, not the one of the choices.');

    $view = $this->factory->create(ContentBlockObjectsType::class, ['Page:2', 'Page:1'], ['choices' => $choices, 'max' => 2])->createView();
    self::assertSame(['Page:1' => 'Alpha', 'Page:2' => 'Beta', 'Page:3' => 'Gamma'], $view->vars['content_block_labels']);
    self::assertSame(2, $view->vars['content_block_max']);
    self::assertSame(['Page:2', 'Page:1'], $view->vars['value'], 'Rendered in the stored order.');

    $unknown = $this->factory->create(ContentBlockObjectsType::class, null, ['choices' => $choices]);
    $unknown->submit(['Page:1', 'Page:9']);
    self::assertFalse($unknown->isValid(), 'A value that is not a choice.');

    $grouped = $this->factory->create(ContentBlockObjectsType::class, null, ['choices' => ['Pages' => ['Alpha' => 'Page:1'], 'News' => ['One' => 'News:1']]])->createView();
    self::assertSame(['Page:1' => 'Alpha', 'News:1' => 'One'], $grouped->vars['content_block_labels']);
  }

  /**
   * testTheStylesOfABlock
   * The base value and the values of the breakpoints that are switched on; the axes of the form replace the stored
   * ones, the other stored axes are kept.
   *
   * @return void
   */
  public function testTheStylesOfABlock(): void
  {
    $separator = ContentBlockStylesType::SEPARATOR;
    $on = $separator.ContentBlockStylesType::ENABLED;
    $form = $this->factory->createBuilder(FormType::class)
      ->add('align', TextType::class)
      ->add("align{$separator}md", TextType::class)
      ->add("align{$separator}md{$on}", CheckboxType::class)
      ->add("align{$separator}lg", TextType::class)
      ->add("align{$separator}lg{$on}", CheckboxType::class)
      ->add('space', TextType::class)
      ->add("space{$separator}md", TextType::class)
      ->add("space{$separator}md{$on}", CheckboxType::class)
      ->add('color', TextType::class)
      ->getForm();
    $form->submit([
      'align' => 'center',
      "align{$separator}md" => 'left',
      "align{$separator}md{$on}" => '1',
      "align{$separator}lg" => 'right',
      'space' => 'small',
      "space{$separator}md" => 'large',
      'color' => '',
    ]);

    $styles = ContentBlockStylesType::styles($form, ['color' => 'red', 'other' => 'kept', 'space' => 'old'], ['md', 'lg']);

    self::assertSame(['base' => 'center', 'md' => 'left'], $styles['align'], 'lg not switched on.');
    self::assertSame('small', $styles['space'], 'Only the base value: a string.');
    self::assertArrayNotHasKey('color', $styles, 'Emptied.');
    self::assertSame('kept', $styles['other'], 'An axis that is not in the form.');
  }
}
