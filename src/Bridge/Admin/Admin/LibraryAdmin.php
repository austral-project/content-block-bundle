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

namespace Austral\ContentBlockBundle\Bridge\Admin\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\ContentBlockBundle\Bridge\Admin\Model\KeynameGenerator;
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\Bridge\Admin\Restriction\RestrictionMapper;
use Austral\ContentBlockBundle\Bridge\Admin\Usage\UsageFinder;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemPicto;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Library Admin.
 *
 * Module content-block/library: the reusable fragments of content (Library), by domain (domain-bundle, variants of the
 * module) and by language (LibraryTranslate). Form: name and state of the translation, keyname and template (root),
 * accessible in the content (placed as a block), render cache, CSS class, picto (selector of graphic-items-bundle, when
 * it is enabled), restrictions (root), and the editor of its blocks (area "master" of its translation). "Used by": the blocks that place it; it is not deleted while it is placed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LibraryAdmin extends Admin
{
  use TranslatedFieldsTrait;

  /**
   * LibraryAdmin constructor
   *
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param UsageFinder                   $usageFinder
   * @param KeynameGenerator              $keynames
   * @param RestrictionMapper             $restrictionMapper
   * @param GraphicItemPicto|null         $graphicItemPicto     the selector of pictos (graphic-items-bundle)
   */
  public function __construct(
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly UsageFinder $usageFinder,
    private readonly KeynameGenerator $keynames,
    private readonly RestrictionMapper $restrictionMapper,
    private readonly ?GraphicItemPicto $graphicItemPicto = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [AdminEvents::FORM_SAVE_BEFORE => 'generateKeyname'];
  }

  /**
   * generateKeyname
   * The keyname of a library saved without keyname: made from the name of its translation, unique among the
   * libraries (AdminEvents::FORM_SAVE_BEFORE).
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  protected function generateKeyname(FormAdminEvent $event): void
  {
    $library = $event->getObject();
    if (!$library instanceof LibraryInterface || (null !== $library->getKeyname() && '' !== $library->getKeyname()))
    {
      return;
    }
    $library->setKeyname($this->keynames->generate(LibraryInterface::class, (string) $this->translation($library)?->getName(), (string) $library->getId()));
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $event->getQueryBuilder()->orderBy("{$event->getRootAlias()}.keyname", 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('name', ['getter' => static fn (object $library): string => $library instanceof \Stringable ? (string) $library : '']))
      ->add(new ValueColumn('keyname'))
      ->add(new ValueColumn('accessibleInContent', [
        'label' => 'content_block.library.fields.accessible_in_content',
        'getter' => static fn (LibraryInterface $library): string => $library->getAccessibleInContent() ? 'choices.status.yes' : 'choices.status.no',
        'translate_value' => true,
      ]))
      ->add(new DateColumn('updated', ['date_format' => 'd/m/Y']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()->add(new SearchFilter('search', ['properties' => ['keyname']]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $library = $event->getObject();
    if (!$library instanceof LibraryInterface)
    {
      return;
    }
    $mapper = $event->getMapper();
    $isRoot = $this->authorizationChecker->isGranted('ROLE_ROOT');
    $mapper->addDevFieldset()
      ->setVisible($isRoot)
      ->add(TextField::create('keyname', ['visible' => $isRoot, 'required' => false, 'auto_constraints' => false, 'helper' => 'content_block.library.helpers.keyname']))
      ->add(TextField::create('templatePath', ['label' => 'content_block.library.fields.template_path', 'helper' => 'content_block.library.helpers.template_path', 'visible' => $isRoot]));
    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->setTheme(Fieldset::THEME_PRIMARY)
      ->add($this->translatedEnabled())
      ->add(SwitcherField::create('accessibleInContent', [
        'choices.status.no' => ['value' => false, 'colors' => [
          'backgroundHighlight' => 'var(--color-2-10)',
          'colorChecked' => 'var(--color-2-md)',
          'colorHover' => 'var(--color-2-md)',
        ]],
        'choices.status.yes' => ['value' => true, 'colors' => [
          'backgroundHighlight' => 'var(--others-info-succes-lg)',
          'colorChecked' => 'var(--others-info-succes-sg)',
          'colorHover' => 'var(--others-info-succes-sg)',
        ]],
      ], [
        'label' => 'content_block.library.fields.accessible_in_content',
        'helper' => 'content_block.library.helpers.accessible_in_content',
      ]))
      ->add(SwitcherField::create('renderCache', [
        'choices.status.no' => ['value' => false, 'colors' => [
          'backgroundHighlight' => 'var(--color-2-10)',
          'colorChecked' => 'var(--color-2-md)',
          'colorHover' => 'var(--color-2-md)',
        ]],
        'choices.status.yes' => ['value' => true, 'colors' => [
          'backgroundHighlight' => 'var(--others-info-succes-lg)',
          'colorChecked' => 'var(--others-info-succes-sg)',
          'colorHover' => 'var(--others-info-succes-sg)',
        ]],
      ], [
        'label' => 'content_block.editor_component.fields.render_cache',
        'helper' => 'content_block.editor_component.helpers.render_cache',
      ]));

    $general = $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add($this->translatedName())
      ->add(TextField::create('cssClass', ['label' => 'content_block.editor.css_class']));
    if (null !== $this->graphicItemPicto)
    {
      $general->add($this->graphicItemPicto->field('graphicItem', ['label' => 'fields.graphicItem.entitled', 'helper' => 'content_block.editor_component.helpers.graphic_item']));
    }
    $mapper->addFieldset('restrictions', 'content_block.editor_component.fields.restrictions')
      ->setCollapse(true)
      ->setVisible($isRoot)
      ->add($this->restrictions());
    $mapper->addFieldset('content', 'content_block.editor.fieldset')
      ->add(ContentBlockField::create(ComponentsInterface::DEFAULT_AREA));
    if (!$event->isCreate())
    {
      $mapper->addFieldset('usedBy', 'content_block.editor_component.fieldsets.used_by')->setCollapse(true)
        ->add(TemplateField::create('usedByList', EditorComponentAdmin::USED_BY_TEMPLATE, [], ['usages' => $this->usageFinder->owners($library)]));
    }
  }

  /**
   * restrictions
   * Where the library can be placed as a block (RestrictionModel, as the restrictions of an EditorComponent).
   *
   * @return CollectionEmbedField
   */
  private function restrictions(): CollectionEmbedField
  {
    return CollectionEmbedField::create('restrictions', [
      'label' => false,
      'helper' => 'content_block.editor_component.helpers.restrictions',
      'button' => 'content_block.editor_component.actions.add_restriction',
      'entry' => ['mapper' => $this->restrictionMapper->create()],
      'allow' => ['add' => true, 'delete' => true],
      'prototype' => ['name' => '__restrictions__'],
      'form_options' => ['by_reference' => false],
      'getter' => static fn (LibraryInterface $library): array => RestrictionModel::fromArray($library->getRestrictions()),
      'setter' => static function (LibraryInterface $library, mixed $models): void {
        $library->setRestrictions(RestrictionModel::toArray(\is_iterable($models) ? $models : []));
      },
    ]);
  }
}
