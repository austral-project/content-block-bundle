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
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Link\Selector\LinkSelector;
use Austral\ContentBlockBundle\Value\Link;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Field\PhoneField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Layout\LayoutNode;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;

/**
 * Austral Link Field Form Builder.
 *
 * button: the text of the link (content), a button that opens the editor of the link (an Austral:Modal of
 * design-bundle) and the summary of the link under the text. In the modal: its type among the closed list of
 * Link::TYPES on the left (radios) and, on the right, the target of the type: an internal link chosen in the selector
 * of the internal links (LinkSelector, stored unsigned "<short classname>:<id>" in linkEntityKey; a key that no
 * provider knows is not stored), an URL, a file (upload of the column file), a phone number (PhoneField: the number
 * typed in link_phone, the international number and its country in the data of the value, keys phoneFull and
 * phoneCountry) or an email address;
 * then its anchor, title and new window; "Delete the link" and "Validate" at the bottom. The inputs of a type
 * are shown only for this type (view-by-choices of design-bundle). They stay inputs of the form: the modal only shows
 * them.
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
   * Summary of the link, after the text of the link.
   */
  public const string SUMMARY_TEMPLATE = '@AustralContentBlock/admin/link/summary.html.twig';

  /**
   * Row of the target of an internal link: the label of the chosen item and the button of the selector (its key in a
   * hidden input).
   */
  public const string TARGET_TEMPLATE = '@AustralContentBlock/admin/link/target.html.twig';

  /**
   * Buttons of the modal of the link.
   */
  public const string ACTIONS_TEMPLATE = '@AustralContentBlock/admin/link/actions.html.twig';

  /**
   * Key of the data of the value (and name of its hidden field): the international number of a phone link (E.164).
   */
  public const string PHONE_FULL = 'phoneFull';

  /**
   * Key of the data of the value (and name of its hidden field): the country of the number of a phone link (iso2).
   */
  public const string PHONE_COUNTRY = 'phoneCountry';

  /**
   * LinkFieldFormBuilder constructor
   *
   * @param LinkSelector $linkSelector
   */
  public function __construct(private readonly LinkSelector $linkSelector)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $link = $mapper->addGroup('link')->setDirection(Group::DIRECTION_ROW)->setAttr(['data-content-block-link' => '']);
    $link->add(TextField::create('content', $this->options($context, [
      'required' => false,
      'after' => ['template' => self::SUMMARY_TEMPLATE],
    ])));
    $modal = $link->addModal('link', null, [
      'label' => 'content_block.editor.link.title',
      'button' => ['label' => 'content_block.editor.link.edit', 'picto' => 'austral-picto/link', 'class' => 'content-block-link-edit'],
      'modal' => ['class' => 'content-block-link-modal'],
    ]);
    $editor = $modal->addGroup('link_editor')->setDirection(Group::DIRECTION_ROW);
    $editor->addGroup('link_types')
      ->setDirection(Group::DIRECTION_COLUMN)
      ->setSize(Group::SIZE_COL_4)
      ->setAttr($this->typeViews())
      ->add($this->typeField());
    $values = $editor->addGroup('link_values')->setDirection(Group::DIRECTION_COLUMN);
    $values->add(TextField::create('title', $this->subOptions('content_block.editor.fields.link_title', $this->dataAccessors('title'))));
    $this->addTargets($values);
    $values->add(TextField::create('anchor', $this->subOptions(
      'content_block.editor.fields.link_anchor',
      $this->dataAccessors('anchor') + [
        'row_attr' => ['class' => $this->rowClass([Link::TYPE_INTERNAL, Link::TYPE_EXTERNAL])],
      ]
    )))
      ->add(SwitchField::create('target', $this->subOptions('content_block.editor.fields.link_blank', [
        'getter' => static fn (ComponentValueInterface $value): bool => '_blank' === $value->getDataValue('target'),
        'setter' => static function (ComponentValueInterface $value, mixed $blank): void {
          $value->setDataValue('target', $blank ? '_blank' : null);
        },
      ])));
    $modal->add(TemplateField::create('link_actions', self::ACTIONS_TEMPLATE));
  }

  /**
   * typeField
   * The type of the link: radios of the closed list of Link::TYPES (none checked: no link).
   *
   * @return ChoiceField
   */
  private function typeField(): ChoiceField
  {
    $types = [];
    foreach (Link::TYPES as $type)
    {
      $types["content_block.editor.link_types.{$type}"] = $type;
    }

    return ChoiceField::create('linkType', $types, $this->subOptions('content_block.editor.fields.link_type', [
      'setter' => static function (ComponentValueInterface $value, mixed $type): void {
        // Closed list: an unknown type is never stored
        $value->setLinkType(\is_string($type) && \in_array($type, Link::TYPES, true) ? $type : null);
      },
    ]));
  }

  /**
   * typeViews
   * The rows of the targets shown by the checked type (view-by-choices of design-bundle, on the group of the radios).
   *
   * @return array<string, string>
   */
  private function typeViews(): array
  {
    $views = [];
    foreach (Link::TYPES as $type)
    {
      $views[$type] = self::VIEW_CLASS."-{$type}";
    }

    return [
      'data-view-by-choices' => (string) json_encode($views),
      'data-view-by-choices-parent' => '.content-block-value',
      'data-view-by-choices-children' => '.'.self::VIEW_CLASS,
    ];
  }

  /**
   * addTargets
   * The target of each type, in a row shown only for this type.
   *
   * @param LayoutNode $node
   *
   * @return void
   */
  private function addTargets(LayoutNode $node): void
  {
    $node->add(SymfonyField::create('linkEntityKey', HiddenType::class, $this->subOptions('content_block.editor.fields.link_internal', [
      'attr' => ['data-content-block-link-key' => ''],
      'setter' => function (ComponentValueInterface $value, mixed $key): void {
        // Only a key that a provider of the selector knows
        $value->setLinkEntityKey(\is_string($key) ? $this->linkSelector->describe(trim($key))?->key : null);
      },
    ])))
      ->add(TemplateField::create('linkTarget', self::TARGET_TEMPLATE, [], ['row_class' => $this->rowClass(Link::TYPE_INTERNAL)]))
      ->add(TextField::create('linkUrl', $this->subOptions('content_block.editor.fields.link_url', [
        'attr' => ['type' => 'url'],
        'row_attr' => ['class' => $this->rowClass(Link::TYPE_EXTERNAL)],
      ])))
      ->add(UploadField::create('file', $this->subOptions('content_block.editor.fields.link_file', [
        'row_attr' => ['class' => $this->rowClass(Link::TYPE_FILE)],
      ])));
    $node->add(PhoneField::create('linkPhone', $this->subOptions('content_block.editor.fields.link_phone', [
      'row_attr' => ['class' => $this->rowClass(Link::TYPE_PHONE)],
      // Hidden fields of the international number and of its country, filled by the phone script of design-bundle,
      // in the data of the value (no column)
      'full_field' => self::PHONE_FULL,
      'full_field_options' => $this->dataAccessors(self::PHONE_FULL),
      'country_field' => self::PHONE_COUNTRY,
      'country_field_options' => $this->dataAccessors(self::PHONE_COUNTRY),
    ])))
      ->add(TextField::create('linkEmail', $this->subOptions('content_block.editor.fields.link_email', [
        'attr' => ['type' => 'email'],
        'before' => 'mailto',
        'before_background' => true,
        'row_attr' => ['class' => $this->rowClass(Link::TYPE_EMAIL)],
      ])));
  }

  /**
   * rowClass
   *
   * @param string|array<int, string> $type
   *
   * @return string
   */
  private function rowClass(array|string $type): string
  {
    if (is_array($type))
    {
      $typeClass = implode(' ', array_map(function ($type) {
        return self::VIEW_CLASS."-{$type}";
      }, $type));
    }
    else
    {
      $typeClass = self::VIEW_CLASS."-{$type}";
    }

    return 'view-element-by-choices '.self::VIEW_CLASS.' '.$typeClass;
  }
}
