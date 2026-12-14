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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder;

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\TargetChoices;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Value\Link;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Link Field Form Builder.
 *
 * button: the text of the link (content), its type among the closed list of Link::TYPES and, for each type, its
 * target: an entity of a target with link: true (stored unsigned "<class>:<id>" in linkEntityKey), an URL, a file
 * (upload of the column file), a phone number or an email address; then its anchor, title, new window and picto.
 * The inputs of a type are shown only for this type (view-by-choices of design-bundle).
 *
 * Not final: the bridge of graphic-items-bundle replaces the input of the picto by its selector (pictoField()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LinkFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['button'];

  /**
   * Class of the rows shown by type of link (followed by the type).
   */
  public const string VIEW_CLASS = 'content-block-link-type';

  /**
   * LinkFieldFormBuilder constructor
   *
   * @param TargetChoices $targetChoices
   */
  public function __construct(private readonly TargetChoices $targetChoices)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $mapper->add(TextField::create('content', $this->options($context, ['required' => false])))
      ->add($this->typeField());
    $this->addTargets($mapper);
    $mapper->add(TextField::create('anchor', $this->subOptions('content_block.editor.fields.link_anchor', $this->dataAccessors('anchor'))))
      ->add(TextField::create('title', $this->subOptions('content_block.editor.fields.link_title', $this->dataAccessors('title'))))
      ->add(SwitchField::create('target', $this->subOptions('content_block.editor.fields.link_blank', [
        'getter' => static fn (ComponentValueInterface $value): bool => '_blank' === $value->getDataValue('target'),
        'setter' => static function (ComponentValueInterface $value, mixed $blank): void {
          $value->setDataValue('target', $blank ? '_blank' : null);
        },
      ])))
      ->add($this->pictoField());
    $mapper->addModal('popup-editor-file', 'file', [
      'button' => ['label' => 'actions.picture.edit', 'picto' => '', 'class' => 'button-action'],
      'modal' => ['template' => 'uploadEditor'],
    ])->add(TextField::create('fileReelname', $this->subOptions('fields.reelname.entitled')));
  }

  /**
   * typeField
   * The type of the link, among the closed list of Link::TYPES: it shows the inputs of its target.
   *
   * @return SelectField
   */
  private function typeField(): SelectField
  {
    $types = [];
    $views = [];
    foreach (Link::TYPES as $type)
    {
      $types["content_block.editor.link_types.{$type}"] = $type;
      $views[$type] = self::VIEW_CLASS."-{$type}";
    }

    return SelectField::create('linkType', $types, $this->subOptions('content_block.editor.fields.link_type', [
      'placeholder' => 'content_block.editor.link_types.none',
      'setter' => static function (ComponentValueInterface $value, mixed $type): void {
        // Closed list: an unknown type is never stored
        $value->setLinkType(\is_string($type) && \in_array($type, Link::TYPES, true) ? $type : null);
      },
      'attr' => [
        'data-view-by-choices-parent' => '.content-block-value',
        'data-view-by-choices-children' => '.'.self::VIEW_CLASS,
        'data-view-by-choices' => (string) json_encode($views),
      ],
    ]));
  }

  /**
   * addTargets
   * The target of each type of link, shown for its type: entity, URL, file, phone, email.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private function addTargets(FormMapper $mapper): void
  {
    $mapper->add(SelectField::create('linkEntityKey', $this->targetChoices->linkChoices(), $this->subOptions('content_block.editor.fields.link_internal', [
      'placeholder' => 'content_block.editor.choose',
      'form_options' => ['choice_translation_domain' => false],
      'row_attr' => ['class' => $this->rowClass(Link::TYPE_INTERNAL)],
    ])))
      ->add(TextField::create('linkUrl', $this->subOptions('content_block.editor.fields.link_url', [
        'attr' => ['type' => 'url'],
        'row_attr' => ['class' => $this->rowClass(Link::TYPE_EXTERNAL)],
      ])))
      ->add(UploadField::create('file', $this->subOptions('content_block.editor.fields.link_file', [
        'row_attr' => ['class' => $this->rowClass(Link::TYPE_FILE)],
      ])))
      ->add(TextField::create('linkPhone', $this->subOptions('content_block.editor.fields.link_phone', [
        'attr' => ['type' => 'tel'],
        'row_attr' => ['class' => $this->rowClass(Link::TYPE_PHONE)],
      ])))
      ->add(TextField::create('linkEmail', $this->subOptions('content_block.editor.fields.link_email', [
        'attr' => ['type' => 'email'],
        'row_attr' => ['class' => $this->rowClass(Link::TYPE_EMAIL)],
      ])));
  }

  /**
   * pictoField
   * The input of the picto of the link (column link_picto): a text, the keyname of a picto ("library/name").
   *
   * @return Field
   */
  protected function pictoField(): Field
  {
    return TextField::create('linkPicto', $this->subOptions('content_block.editor.fields.link_picto'));
  }

  /**
   * rowClass
   *
   * @param string $type
   *
   * @return string
   */
  private function rowClass(string $type): string
  {
    return 'view-element-by-choices '.self::VIEW_CLASS.' '.self::VIEW_CLASS."-{$type}";
  }
}
