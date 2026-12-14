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
use Austral\ContentBlockBundle\Bridge\Admin\Form\FormMapperFields;
use Austral\ContentBlockBundle\Bridge\Admin\Form\StyleAxesType;
use Austral\FormBundle\Constraint\DoctrineConstraintGuesser;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Extension\PresentationTypeExtension;
use Austral\FormBundle\Form\Type\AustralFormType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

/**
 * The form types of the editor that do not need the admin: the objects in their order, the styles by breakpoint, the
 * style axes of an EditorComponent; their inputs are form-bundle fields (form.vars.austral), the style axes an Austral
 * form (form.vars.austral_layout).
 */
#[CoversClass(ContentBlockObjectsType::class)]
#[CoversClass(ContentBlockStylesType::class)]
#[CoversClass(StyleAxesType::class)]
#[CoversClass(FormMapperFields::class)]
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
    $translator = new class implements TranslatorInterface {
      use TranslatorTrait;
    };
    $this->factory = Forms::createFormFactoryBuilder()
      ->addType(new ContentBlockObjectsType())
      ->addType(new StyleAxesType(['align' => ['values' => ['left', 'right']], 'color' => ['values' => ['red']]], $translator))
      ->addType(new AustralFormType(new DoctrineConstraintGuesser()))
      ->addTypeExtension(new PresentationTypeExtension())
      ->getFormFactory();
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

  /**
   * testTheFieldsOfAMapperAreAddedWithTheirPresentation
   * To a form being built and to a form (in a listener: the inputs added in the browser), the names of the fields
   * kept; a field that is not visible is not added.
   *
   * @return void
   */
  public function testTheFieldsOfAMapperAreAddedWithTheirPresentation(): void
  {
    $create = function (): FormInterface {
      $builder = $this->factory->createBuilder(FormType::class);
      FormMapperFields::add($builder, FormMapperFields::mapper('test')
        ->add(SymfonyField::create('_position', HiddenType::class, ['label' => false, 'mapped' => false, 'attr' => ['data-input' => ''], 'form_options' => ['data' => '3']]))
        ->add(TextField::create('anchor', ['label' => 'Anchor', 'mapped' => false, 'helper' => 'help']))
        ->add(TextField::create('hidden', ['mapped' => false, 'visible' => false])));
      $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
        FormMapperFields::addField($event->getForm(), SwitchField::create('n1', ['label' => false, 'mapped' => false]));
      });

      return $builder->getForm();
    };
    $form = $create();

    self::assertSame(['_position', 'anchor'], array_keys($form->all()));
    $view = $form->createView();
    self::assertSame('3', $view['_position']->vars['value']);
    self::assertSame('', $view['_position']->vars['attr']['data-input']);
    self::assertSame('symfonyField', $view['_position']->vars['austral']['field_class']);
    self::assertSame('help', $view['anchor']->vars['austral']['helper']);

    $form = $create();
    $form->submit(['_position' => '1', 'anchor' => 'top', 'n1' => '1']);
    self::assertTrue($form->has('n1'));
    self::assertTrue($form->get('n1')->getData());
    self::assertSame('switchField', $form->createView()['n1']->vars['austral']['field_class']);
  }

  /**
   * testTheStyleAxesAreFormBundleFields
   * Each axis and each of its inputs has the presentation of an Austral field; the stored JSON is read and written.
   *
   * @return void
   */
  public function testTheStyleAxesAreFormBundleFields(): void
  {
    $type = new StyleAxesType(['align' => ['values' => ['left', 'right']], 'color' => ['values' => ['red']]], new class implements TranslatorInterface {
      use TranslatorTrait;
    });
    $data = $type->fromStored(['align' => ['values' => ['left' => 'Left'], 'default' => 'left']]);
    $form = $this->factory->create(StyleAxesType::class, $data);
    $view = $form->createView();

    self::assertSame(['align', 'color'], array_keys($view->children));
    self::assertSame(['align', 'color'], $view->vars['austral_layout'][0]['children'], 'Rendered by the layout of its mapper.');
    $layout = $view['align']->vars['austral_layout'][0]['children'];
    self::assertSame('enabled', $layout[0]);
    self::assertSame('group', $layout[1]['type']);
    self::assertSame(['values', 'default'], $layout[1]['children'], 'The values and the default in a row, shown when the axis is enabled.');
    self::assertSame('group-row', $layout[1]['direction']);
    self::assertStringContainsString('view-element-by-choices-styles-choices-align', $layout[1]['attr']['class']);
    foreach ($view as $axis)
    {
      self::assertSame('symfonyField', $axis->vars['austral']['field_class'], $axis->vars['name']);
      self::assertSame(['enabled', 'values', 'default'], array_keys($axis->children));
      self::assertSame(['switchField', 'choiceField', 'choiceField'], array_map(static fn (FormView $input): ?string => $input->vars['austral']['field_class'] ?? null, array_values($axis->children)));
    }
    self::assertTrue($view['align']['enabled']->vars['checked']);
    self::assertSame(['left'], $view['align']['values']->vars['value']);

    $form = $this->factory->create(StyleAxesType::class, $data);
    $form->submit(['align' => ['enabled' => '1', 'values' => ['left', 'right'], 'default' => 'right'], 'color' => ['values' => ['red']]]);
    self::assertTrue($form->isValid());
    self::assertSame(
      ['align' => ['values' => ['left' => 'content_block.style_axes.align.values.left', 'right' => 'content_block.style_axes.align.values.right'], 'default' => 'right']],
      $type->toStored($form->getData(), []),
      'The axis "color" is not enabled.'
    );
  }
}
