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
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\TargetChoices;
use Austral\ContentBlockBundle\Bridge\Admin\Form\StyleAxesType;
use Austral\ContentBlockBundle\Bridge\Admin\Model\Keyname;
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\Bridge\Admin\Model\SlotModel;
use Austral\ContentBlockBundle\Bridge\Admin\Model\VariantModel;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Bridge\Admin\Usage\UsageFinder;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemPicto;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\Contracts\Action\Action;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\TemplateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Austral Editor Component Admin.
 *
 * Module content-block/editor (key editor-component, route editor): the models of the blocks.
 * - List: picture or picto, name, keyname, category, container / layout flags, number of blocks using it, enabled;
 *   filters by text, category and kind; the button "clear the cache of the blocks" (page module content-block/cache)
 *   when the cache of the blocks is enabled and the user has its role.
 * - Form: name, keyname (optional: made from the name when the component is saved, unique), category (among
 *   austral_content_block.categories), picture, picto (with graphic-items-bundle), flags, a template by render channel
 *   (austral_content_block.channels: a path for a channel of format html, a switch for a channel of format json),
 *   variants (one default), style axes (the axes of the configuration, their values allowed and ONE default value),
 *   the slots of a layout block (with what they accept), the allowed content (what a container accepts: shown for a
 *   container or a block with slots), the restrictions (where the component can be placed), data provider, render
 *   cache, and the tree of the fields (EditorComponentType: name, keyname, type among the registered field types and
 *   its options, required, variants when the component has some, the fields of a list or a group), each one with the
 *   number of its values (deleted with the field). "Used by": the owners of its blocks, their area and a link to their
 *   edit page.
 * - A component still used is not deleted (DoctrineListener, message of InUseExceptionListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EditorComponentAdmin extends Admin
{
  /**
   * Depth of the tree of the fields in the form (the lists and groups of the first level contain fields, which may be
   * lists and groups of fields).
   */
  public const int FIELDS_DEPTH = 3;

  /**
   * Template of the list of the owners using the component.
   */
  public const string USED_BY_TEMPLATE = '@AustralContentBlock/admin/used-by/used-by.html.twig';

  /**
   * Template of the picture of the component in the list.
   */
  public const string PICTURE_TEMPLATE = '@AustralContentBlock/admin/component-picture/component-picture.html.twig';

  /**
   * Name of the elements shown by the field "isContainer" when it is "yes" (data-toggle of design-bundle): the allowed
   * content.
   */
  public const string ACCEPTS_TOGGLE = 'content-block-accepts';

  /**
   * Field types with options, by option of the form (shown by type in the form of a field).
   */
  public const array OPTION_TYPES = [
    'tags' => ['title'],
    'choices' => ['choice'],
    'multiple' => ['choice'],
    'expanded' => ['choice'],
    'min' => ['number', 'list'],
    'max' => ['number', 'list', 'objects'],
    'step' => ['number'],
    'ratio' => ['video', 'embed', 'address'],
    'palette' => ['color'],
    'entityClass' => ['object', 'objects'],
  ];

  /**
   * EditorComponentAdmin constructor
   *
   * @param EntityManagerInterface              $entityManager
   * @param FieldTypeRegistry                   $fieldTypes
   * @param DataProviderRegistry                $dataProviders
   * @param UsageFinder                         $usageFinder
   * @param StyleAxesType                       $styleAxesType
   * @param TargetChoices                       $targetChoices
   * @param ModuleRegistry                      $modules
   * @param ModuleAccess                        $moduleAccess
   * @param AdminUrlGenerator                   $urls
   * @param array<string, array<string, mixed>> $channels         austral_content_block.channels
   * @param bool                                $cacheEnabled     the cache of the content blocks is enabled
   * @param array<string, array<string, mixed>> $categories       austral_content_block.categories
   * @param GraphicItemPicto|null               $graphicItemPicto the selector of pictos (graphic-items-bundle)
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly FieldTypeRegistry $fieldTypes,
    private readonly DataProviderRegistry $dataProviders,
    private readonly UsageFinder $usageFinder,
    private readonly StyleAxesType $styleAxesType,
    private readonly TargetChoices $targetChoices,
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $urls,
    private readonly array $channels,
    private readonly bool $cacheEnabled = false,
    private readonly array $categories = [],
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
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $alias = $event->getRootAlias();
      $event->getQueryBuilder()->orderBy("{$alias}.category", 'ASC')->addOrderBy("{$alias}.position", 'ASC')->addOrderBy("{$alias}.name", 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $counts = $this->usageFinder->countsByEditorComponent();
    $mapper = $event->getMapper()
      ->add(new TemplateColumn('picture', ['template' => self::PICTURE_TEMPLATE, 'label' => 'fields.picture.entitled', 'getter' => static fn (EditorComponentInterface $component): ?string => $component->getGraphicItem()]))
      ->add(new ValueColumn('name'))
      ->add(new ValueColumn('keyname'))
      ->add(new ValueColumn('category'))
      ->add(new ValueColumn('kind', [
        'label' => 'content_block.editor_component.fields.kind',
        'getter' => static fn (EditorComponentInterface $component): string => $component->getIsContainer() ? 'content_block.editor_component.kinds.container' : ($component->isLayout() ? 'content_block.editor_component.kinds.layout' : 'content_block.editor_component.kinds.block'),
        'translate_value' => true,
      ]))
      ->add(new ValueColumn('usedBy', [
        'label' => 'content_block.editor_component.fields.used_by',
        'getter' => static fn (EditorComponentInterface $component): int => $counts[$component->getId()] ?? 0,
        'align' => ValueColumn::ALIGN_RIGHT,
      ]));
    $toggle = $event->toggle('isEnabled');
    $mapper->add(new SwitchColumn('isEnabled', ['url' => $toggle['url'], 'granted' => $toggle['granted']]));
    $cacheModule = AdminModules::byAdmin($this->modules, ContentBlockCacheAdmin::class);
    if ($this->cacheEnabled && null !== $cacheModule && $this->moduleAccess->isGranted($cacheModule, ModuleAction::LIST))
    {
      $mapper->addAction(new Action('cache_clear', [
        'label' => 'content_block.cache.clear',
        'url' => $this->urls->definition($cacheModule),
        'picto' => 'austral-picto/refresh',
        'attr' => ['data-method' => 'post', 'data-confirm' => 'content_block.cache.confirm'],
      ]));
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['properties' => ['name', 'keyname', 'category']]))
      ->add(new ChoiceFilter('isContainer', ['choices' => ['content_block.editor_component.kinds.container' => true, 'content_block.editor_component.kinds.block' => false]]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $mapper = $event->getMapper();
    $component = $event->getObject();
    if (!$component instanceof EditorComponentInterface)
    {
      return;
    }
    $this->addGeneral($mapper, $component, $event->isCreate());
    $this->addTemplates($mapper);
    $this->addDynamic($mapper);
    self::addVariants($mapper);
    $this->addStyles($mapper);
    $componentKeynames = $this->componentKeynames();
    self::addSlots($mapper, $componentKeynames);
    self::addAccepted($mapper, $component, $componentKeynames);
    self::addRestrictions($mapper);
    $this->addFields($mapper, $component, $event->isCreate());
    if (!$event->isCreate())
    {
      $mapper->addFieldset('usedBy', 'content_block.editor_component.fieldsets.used_by')->setCollapse(true)
        ->add(TemplateField::create('usedByList', self::USED_BY_TEMPLATE, [], ['usages' => $this->usageFinder->owners($component)]));
    }
  }

  /**
   * addGeneral
   * State, name, keyname, category, picture and picto of the component. The field "isContainer" shows the allowed
   * content (data-toggle of design-bundle, see addAccepted()).
   *
   * @param FormMapper               $mapper
   * @param EditorComponentInterface $component
   * @param bool                     $create
   *
   * @return void
   */
  private function addGeneral(FormMapper $mapper, EditorComponentInterface $component, bool $create): void
  {
    $acceptsToggle = (string) json_encode(['name' => self::ACCEPTS_TOGGLE, 'view' => '1', 'hide' => '0']);
    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(ChoiceField::create('isEnabled', [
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
      ], ['direction' => ChoiceField::DIRECTION_VERTICAL]))
      ->add(ChoiceField::create('isContainer', [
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
        'direction' => ChoiceField::DIRECTION_VERTICAL,
        'label' => 'content_block.editor_component.fields.is_container',
        'helper' => 'content_block.editor_component.helpers.is_container',
        // The attributes of the radios (the switcher of design-bundle renders them): the first one carries data-toggle
        'form_options' => ['choice_attr' => static fn (mixed $value, string|int $label): array => [
          'class' => 'field_'.str_replace(['.', ' '], '_', strtolower((string) $label)),
          'autocomplete' => 'off',
          'data-toggle' => $acceptsToggle,
        ]],
      ]))
      ->add(ChoiceField::create('renderCache', [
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
        'direction' => ChoiceField::DIRECTION_VERTICAL,
        'label' => 'content_block.editor_component.fields.render_cache',
        'helper' => 'content_block.editor_component.helpers.render_cache',
      ]));

    $fieldset = $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', ['required' => true, 'constraints' => [new NotBlank(message: 'errors.required')]]))
      ->add(TextField::create('keyname', [
        'helper' => 'content_block.editor_component.helpers.keyname',
        'constraints' => [new Regex(pattern: '/^[A-Za-z0-9_-]{1,255}\z/', message: 'content_block.editor_component.errors.keyname')],
      ]))
      ->add($this->categoryField($component, $create))
      ->add(UploadField::create('image', ['label' => 'fields.picture.entitled']));
    if (null !== $this->graphicItemPicto)
    {
      $fieldset->add($this->graphicItemPicto->field('graphicItem', ['label' => 'fields.graphicItem.entitled', 'helper' => 'content_block.editor_component.helpers.graphic_item']));
    }
  }

  /**
   * categoryField
   * The category among the categories of the configuration; the category of an existing component that is not one of
   * them stays a choice (saved unchanged).
   *
   * @param EditorComponentInterface $component
   * @param bool                     $create
   *
   * @return SelectField
   */
  private function categoryField(EditorComponentInterface $component, bool $create): SelectField
  {
    $choices = self::categoryChoices($this->categories, $create ? null : $component->getCategory());

    return SelectField::create('category', $choices, [
      'required' => true,
      'helper' => 'content_block.editor_component.helpers.category',
      'constraints' => [new NotBlank(message: 'errors.required')],
      'form_options' => \in_array($component->getCategory(), $choices, true) ? [] : ['placeholder' => 'content_block.editor.choose'],
      // No category chosen: refused by NotBlank, the component keeps its category (not null)
      'setter' => static function (EditorComponentInterface $component, mixed $category): void {
        if (\is_string($category) && '' !== $category)
        {
          $component->setCategory($category);
        }
      },
    ]);
  }

  /**
   * categoryChoices
   * The choices of the category (label => name), with the current category when it is not configured.
   *
   * @param array<string, array<string, mixed>> $categories austral_content_block.categories
   * @param string|null                         $current    category of an existing component
   *
   * @return array<string, string>
   */
  public static function categoryChoices(array $categories, ?string $current = null): array
  {
    $choices = [];
    foreach ($categories as $name => $category)
    {
      $label = \is_array($category) && \is_string($category['label'] ?? null) && '' !== $category['label'] ? $category['label'] : (string) $name;
      $choices[$label] = (string) $name;
    }
    if (null !== $current && '' !== $current && !\in_array($current, $choices, true))
    {
      $choices[$current] = $current;
    }

    return $choices;
  }

  /**
   * generateKeyname
   * The keyname of a component saved without keyname: made from its name, unique among the EditorComponents
   * (AdminEvents::FORM_SAVE_BEFORE).
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  protected function generateKeyname(FormAdminEvent $event): void
  {
    $component = $event->getObject();
    if (!$component instanceof EditorComponentInterface || (null !== $component->getKeyname() && '' !== $component->getKeyname()))
    {
      return;
    }
    $base = Keyname::slug((string) $component->getName());
    $rows = $this->entityManager->createQueryBuilder()
      ->select('component.keyname AS keyname')
      ->from($this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), 'component')
      ->where('component.keyname = :base OR component.keyname LIKE :prefix')
      ->andWhere('component.id != :id')
      ->setParameter('base', $base)
      // "_" of the keyname is a wildcard of LIKE: more rows, the exact keynames are compared by Keyname::unique()
      ->setParameter('prefix', $base.'-%')
      ->setParameter('id', (string) $component->getId())
      ->getQuery()
      ->getArrayResult();
    $component->setKeyname(Keyname::unique($base, array_map(static fn (array $row): string => (string) $row['keyname'], $rows)));
  }

  /**
   * addDynamic
   * The data provider of a dynamic block, when the application has some.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private function addDynamic(FormMapper $mapper): void
  {
    if ([] !== $this->dataProviders->getNames())
    {
      $mapper->addFieldset('dynamic', 'content_block.editor_component.fieldsets.dynamic')
        ->add(SelectField::create('dataProvider', array_combine($this->dataProviders->getNames(), $this->dataProviders->getNames()), [
          'label' => 'content_block.editor_component.fields.data_provider',
          'helper' => 'content_block.editor_component.helpers.data_provider',
          'placeholder' => 'content_block.editor_component.fields.no_data_provider',
          'form_options' => ['choice_translation_domain' => false],
        ]));
    }
  }

  /**
   * addVariants
   * The variants of the block (one default).
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private static function addVariants(FormMapper $mapper): void
  {
    $mapper->addFieldset('variants', 'content_block.editor_component.fieldsets.variants')->setCollapse(true)
      ->add(self::collection('variants', self::variantMapper(), 'content_block.editor_component.actions.add_variant', [
        'getter' => static fn (EditorComponentInterface $component): array => VariantModel::fromArray($component->getVariants()),
        'setter' => static function (EditorComponentInterface $component, mixed $models): void {
          $component->setVariants(VariantModel::toArray(\is_iterable($models) ? $models : []));
        },
        'helper' => 'content_block.editor_component.helpers.variants',
      ]));
  }

  /**
   * addStyles
   * The style axes used, their values and one default value.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private function addStyles(FormMapper $mapper): void
  {
    $styleAxesType = $this->styleAxesType;
    $mapper->addFieldset('styles', 'content_block.editor_component.fieldsets.styles')->setCollapse(true)
      ->add(SymfonyField::create('styleAxes', StyleAxesType::class, [
        'label' => false,
        'helper' => 'content_block.editor_component.helpers.styles',
        'getter' => static fn (EditorComponentInterface $component): array => $styleAxesType->fromStored($component->getStyleAxes()),
        'setter' => static function (EditorComponentInterface $component, mixed $data) use ($styleAxesType): void {
          $component->setStyleAxes($styleAxesType->toStored($data, $component->getStyleAxes()));
        },
      ]));
  }

  /**
   * addSlots
   * The slots of a layout block (with what they accept): for every component, a block becomes a layout block by its
   * slots.
   *
   * @param FormMapper            $mapper
   * @param array<string, string> $componentKeynames
   *
   * @return void
   */
  private static function addSlots(FormMapper $mapper, array $componentKeynames): void
  {
    $mapper->addFieldset('slots', 'content_block.editor_component.fieldsets.slots')->setCollapse(true)
      ->add(self::collection('slots', self::slotMapper($componentKeynames), 'content_block.editor_component.actions.add_slot', [
        'label' => 'content_block.editor_component.fields.slots',
        'helper' => 'content_block.editor_component.helpers.slots',
        'getter' => static fn (EditorComponentInterface $component): array => SlotModel::fromArray($component->getSlots()),
        'setter' => static function (EditorComponentInterface $component, mixed $models): void {
          $component->setSlots(SlotModel::toArray(\is_iterable($models) ? $models : []));
        },
      ]));
  }

  /**
   * addAccepted
   * The allowed content: what a container (or a layout block) accepts. Shown for a container or a block with slots: a
   * component saved with slots always shows it, the others show it when "isContainer" is "yes" (data-toggle of
   * design-bundle, ACCEPTS_TOGGLE).
   *
   * @param FormMapper               $mapper
   * @param EditorComponentInterface $component
   * @param array<string, string>    $componentKeynames
   *
   * @return void
   */
  private static function addAccepted(FormMapper $mapper, EditorComponentInterface $component, array $componentKeynames): void
  {
    $fieldset = $mapper->addFieldset('accepts', 'content_block.editor_component.fieldsets.accepts')->setCollapse(true);
    if (!$component->isLayout())
    {
      $fieldset->setAttr(['data-toggle-element' => self::ACCEPTS_TOGGLE]);
    }
    self::addAccepts($fieldset, $componentKeynames);
  }

  /**
   * addRestrictions
   * Where the component can be placed (owners, areas, containers): for every component.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private static function addRestrictions(FormMapper $mapper): void
  {
    $mapper->addFieldset('restrictions', 'content_block.editor_component.fieldsets.restrictions')->setCollapse(true)
      ->add(self::collection('restrictions', self::restrictionMapper(), 'content_block.editor_component.actions.add_restriction', [
        'label' => 'content_block.editor_component.fields.restrictions',
        'helper' => 'content_block.editor_component.helpers.restrictions',
        'getter' => static fn (EditorComponentInterface $component): array => RestrictionModel::fromArray($component->getRestrictions()),
        'setter' => static function (EditorComponentInterface $component, mixed $models): void {
          $component->setRestrictions(RestrictionModel::toArray(\is_iterable($models) ? $models : []));
        },
      ]));
  }

  /**
   * addAccepts
   * What a container accepts: categories, components, layout blocks, libraries.
   *
   * @param Fieldset              $fieldset
   * @param array<string, string> $componentKeynames
   *
   * @return void
   */
  private static function addAccepts(Fieldset $fieldset, array $componentKeynames): void
  {
    $fieldset
      ->add(TextField::create('acceptsCategories', [
        'label' => 'content_block.editor_component.fields.accepts_categories',
        'helper' => 'content_block.editor_component.helpers.accepts',
        'getter' => static fn (EditorComponentInterface $component): string => implode(', ', SlotModel::names((array) ($component->getAccepts()['categories'] ?? []))),
        'setter' => static function (EditorComponentInterface $component, mixed $categories): void {
          $component->setAccepts(['categories' => SlotModel::names(explode(',', \is_scalar($categories) ? (string) $categories : ''))] + $component->getAccepts());
        },
      ]))
      ->add(SelectField::create('acceptsComponents', $componentKeynames, [
        'label' => 'content_block.editor_component.fields.accepts_components',
        'form_options' => ['multiple' => true, 'choice_translation_domain' => false],
        'getter' => static fn (EditorComponentInterface $component): array => SlotModel::names((array) ($component->getAccepts()['components'] ?? [])),
        'setter' => static function (EditorComponentInterface $component, mixed $keynames): void {
          $component->setAccepts(['components' => SlotModel::names(\is_array($keynames) ? $keynames : [])] + $component->getAccepts());
        },
      ]))
      ->add(SwitchField::create('acceptsLayout', [
        'label' => 'content_block.editor_component.fields.accepts_layout',
        'getter' => static fn (EditorComponentInterface $component): bool => (bool) ($component->getAccepts()['layout'] ?? true),
        'setter' => static function (EditorComponentInterface $component, mixed $layout): void {
          $component->setAccepts(['layout' => (bool) $layout] + $component->getAccepts());
        },
      ]))
      ->add(SwitchField::create('acceptsLibraries', [
        'label' => 'content_block.editor_component.fields.accepts_libraries',
        'getter' => static fn (EditorComponentInterface $component): bool => (bool) ($component->getAccepts()['libraries'] ?? true),
        'setter' => static function (EditorComponentInterface $component, mixed $libraries): void {
          $component->setAccepts(['libraries' => (bool) $libraries] + $component->getAccepts());
        },
      ]));
  }

  /**
   * addFields
   * The tree of the fields, with the number of values of each field; the variants of a field when the component has
   * variants (as saved).
   *
   * @param FormMapper               $mapper
   * @param EditorComponentInterface $component
   * @param bool                     $create
   *
   * @return void
   */
  private function addFields(FormMapper $mapper, EditorComponentInterface $component, bool $create): void
  {
    $valueCounts = $create ? [] : $this->usageFinder->valuesByField($component);
    $hasVariants = [] !== $component->getVariants();
    $mapper->addFieldset('fields', 'content_block.editor_component.fieldsets.fields')
      ->add($this->fieldsCollection('fields', 1, $valueCounts, $hasVariants, [
        'getter' => static fn (EditorComponentInterface $component): array => $component->getRootFields(),
        'setter' => static function (EditorComponentInterface $component, mixed $fields): void {
          self::setFields($component, null, \is_iterable($fields) ? $fields : []);
        },
        'constraints' => [new Callback(self::validateFields(...))],
      ]));
  }

  /**
   * addTemplates
   * A template by render channel: a path for a channel of format html, a switch for a channel of format json.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private function addTemplates(FormMapper $mapper): void
  {
    $fieldset = $mapper->addFieldset('templates', 'content_block.editor_component.fieldsets.templates');
    foreach ($this->channels as $channel => $definition)
    {
      $channel = (string) $channel;
      $label = \is_string($definition['label'] ?? null) ? $definition['label'] : $channel;
      if (Configuration::FORMAT_JSON === ($definition['format'] ?? Configuration::FORMAT_HTML))
      {
        $fieldset->add(SwitchField::create("template_{$channel}", [
          'label' => $label,
          'helper' => 'content_block.editor_component.helpers.template_json',
          'getter' => static fn (EditorComponentInterface $component): bool => $component->hasTemplate($channel),
          'setter' => static function (EditorComponentInterface $component, mixed $enabled) use ($channel): void {
            $component->setTemplate($channel, (bool) $enabled);
          },
        ]));
        continue;
      }
      $fieldset->add(TextField::create("template_{$channel}", [
        'label' => $label,
        'helper' => 'content_block.editor_component.helpers.template',
        'getter' => static fn (EditorComponentInterface $component): ?string => $component->getTemplate($channel),
        'setter' => static function (EditorComponentInterface $component, mixed $template) use ($channel): void {
          $component->setTemplate($channel, \is_string($template) ? trim($template) : null);
        },
        'constraints' => [new Regex(pattern: '/^(?:@[A-Za-z0-9_]+\/)?(?!.*\.\.)[A-Za-z0-9_\/.-]+\.twig\z/', message: 'content_block.editor_component.errors.template')],
      ]));
    }
  }

  /**
   * fieldsCollection
   * The collection of the fields of a level of the tree (EditorComponentType), with the fields of the lists and
   * groups below it.
   *
   * @param string               $name
   * @param int                  $depth       1 for the first level
   * @param array<string, int>   $valueCounts number of values by field
   * @param bool                 $hasVariants the component has variants
   * @param array<string, mixed> $options
   *
   * @return CollectionEmbedField
   */
  private function fieldsCollection(string $name, int $depth, array $valueCounts, bool $hasVariants, array $options): CollectionEmbedField
  {
    return self::collection($name, $this->fieldMapper($depth, $valueCounts, $hasVariants), 'content_block.editor_component.actions.add_field', $options + [
      'label' => 1 === $depth ? false : 'content_block.editor_component.fields.children',
      'prototype' => ['name' => "__field{$depth}__"],
    ]);
  }

  /**
   * fieldMapper
   * The form of a field of an EditorComponent; the variants showing the field only when the component has variants
   * (without the input, the variants of the field are kept).
   *
   * @param int                $depth
   * @param array<string, int> $valueCounts
   * @param bool               $hasVariants
   *
   * @return FormMapper
   */
  private function fieldMapper(int $depth, array $valueCounts, bool $hasVariants): FormMapper
  {
    $class = $this->entityManager->getClassMetadata(EditorComponentTypeInterface::class)->getName();
    $mapper = new FormMapper('field', $class);
    $mapper->add(self::positionField())
      ->add(TextField::create('name', ['required' => true, 'constraints' => [new NotBlank(message: 'errors.required')]]))
      ->add(TextField::create('keyname', [
        'required' => true,
        'helper' => 'content_block.editor_component.helpers.field_keyname',
        'constraints' => [new NotBlank(message: 'errors.required')],
      ]))
      ->add($this->typeField())
      ->add(SwitchField::create('isRequired', ['label' => 'content_block.editor_component.fields.is_required']))
      ->add(TextField::create('fieldVariants', [
        'label' => 'content_block.editor_component.fields.field_variants',
        'helper' => 'content_block.editor_component.helpers.field_variants',
        'visible' => $hasVariants,
        'getter' => static fn (EditorComponentTypeInterface $field): string => implode(', ', array_map('strval', $field->getVariants())),
        'setter' => static function (EditorComponentTypeInterface $field, mixed $variants): void {
          $field->setVariants(Keyname::list($variants));
        },
      ]))
      ->add(TemplateField::create('valuesCount', '@AustralContentBlock/admin/field-values/field-values.html.twig', [], ['counts' => $valueCounts]));
    $this->addOptionFields($mapper);
    if ($depth < self::FIELDS_DEPTH)
    {
      $mapper->add($this->childrenCollection($depth, $valueCounts, $hasVariants));
    }

    return $mapper;
  }

  /**
   * typeField
   * The type of a field among the registered field types; it shows the options of its type (view-by-choices).
   *
   * @return SelectField
   */
  private function typeField(): SelectField
  {
    $types = [];
    foreach ($this->fieldTypes->getNames() as $type)
    {
      $types["content_block.field_types.{$type}"] = $type;
    }
    $views = [];
    foreach ($types as $type)
    {
      $views[$type] = "content-block-field-option-{$type}";
    }

    return SelectField::create('type', $types, [
      'label' => 'content_block.editor_component.fields.type',
      'required' => true,
      'constraints' => [new NotBlank(message: 'errors.required')],
      'attr' => [
        'data-view-by-choices-parent' => '.collection-embed-element',
        'data-view-by-choices-children' => '.content-block-field-option',
        'data-view-by-choices' => (string) json_encode($views),
      ],
    ]);
  }

  /**
   * childrenCollection
   * The fields of a list or a group (next level of the tree).
   *
   * @param int                $depth       depth of the list or the group
   * @param array<string, int> $valueCounts
   * @param bool               $hasVariants
   *
   * @return CollectionEmbedField
   */
  private function childrenCollection(int $depth, array $valueCounts, bool $hasVariants): CollectionEmbedField
  {
    return $this->fieldsCollection('children', $depth + 1, $valueCounts, $hasVariants, [
      'row_attr' => ['class' => self::optionClass(['list', 'group'])],
      'getter' => static function (EditorComponentTypeInterface $field): array {
        $children = array_values($field->getChildren()->toArray());
        usort($children, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());

        return $children;
      },
      'setter' => static function (EditorComponentTypeInterface $field, mixed $children): void {
        $component = $field->getEditorComponent();
        if (null !== $component)
        {
          self::setFields($component, $field, \is_iterable($children) ? $children : []);
        }
      },
    ]);
  }

  /**
   * addOptionFields
   * The options of the field types (EditorComponentType::options), each one shown for its types.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private function addOptionFields(FormMapper $mapper): void
  {
    $mapper
      ->add(TextField::create('optionTags', self::option('tags', 'content_block.editor_component.options.tags', 'content_block.editor_component.helpers.tags', static fn (mixed $tags): ?array => [] === ($list = Keyname::list($tags)) ? null : $list, static fn (mixed $tags): string => implode(', ', \is_array($tags) ? array_map('strval', $tags) : []))))
      ->add(TextareaField::create('optionChoices', TextareaField::HEIGHT_MIDDLE, self::option('choices', 'content_block.editor_component.options.choices', 'content_block.editor_component.helpers.choices', self::parseChoices(...), self::formatChoices(...))))
      ->add(SwitchField::create('optionMultiple', self::option('multiple', 'content_block.editor_component.options.multiple', null, static fn (mixed $value): ?bool => $value ? true : null, static fn (mixed $value): bool => (bool) $value)))
      ->add(SwitchField::create('optionExpanded', self::option('expanded', 'content_block.editor_component.options.expanded', null, static fn (mixed $value): ?bool => $value ? true : null, static fn (mixed $value): bool => (bool) $value)))
      ->add(TextField::create('optionMin', self::option('min', 'content_block.editor_component.options.min', null, self::parseNumber(...), self::formatNumber(...))))
      ->add(TextField::create('optionMax', self::option('max', 'content_block.editor_component.options.max', null, self::parseNumber(...), self::formatNumber(...))))
      ->add(TextField::create('optionStep', self::option('step', 'content_block.editor_component.options.step', null, self::parseNumber(...), self::formatNumber(...))))
      ->add(TextField::create('optionRatio', self::option('ratio', 'content_block.editor_component.options.ratio', 'content_block.editor_component.helpers.ratio', Keyname::normalize(...), static fn (mixed $value): ?string => \is_string($value) ? $value : null)))
      ->add(TextField::create('optionPalette', self::option('palette', 'content_block.editor_component.options.palette', 'content_block.editor_component.helpers.palette', static fn (mixed $palette): ?array => [] === ($list = Keyname::list($palette)) ? null : $list, static fn (mixed $palette): string => implode(', ', \is_array($palette) ? array_map('strval', array_is_list($palette) ? $palette : array_keys($palette)) : []))))
      ->add(SelectField::create('optionEntityClass', array_flip($this->targetChoices->objectTargets()), self::option('entityClass', 'content_block.editor_component.options.entity_class', null, static fn (mixed $class): ?string => \is_string($class) && '' !== $class ? $class : null, static fn (mixed $class): ?string => \is_string($class) ? $class : null) + [
        'placeholder' => 'content_block.editor_component.options.all_targets',
        'form_options' => ['choice_translation_domain' => false],
      ]));
  }

  /**
   * option
   * The options of the input of an option of a field type: shown for its types, read and written in the options of
   * the field.
   *
   * @param string      $option
   * @param string      $label
   * @param string|null $helper
   * @param callable    $parse  value of the input => value of the option (null: no option)
   * @param callable    $format value of the option => value of the input
   *
   * @return array<string, mixed>
   */
  private static function option(string $option, string $label, ?string $helper, callable $parse, callable $format): array
  {
    return [
      'label' => $label,
      'helper' => $helper,
      'required' => false,
      'auto_constraints' => false,
      'row_attr' => ['class' => self::optionClass(self::OPTION_TYPES[$option])],
      'getter' => static fn (EditorComponentTypeInterface $field): mixed => $format($field->getOption($option)),
      'setter' => static function (EditorComponentTypeInterface $field, mixed $value) use ($option, $parse): void {
        $options = $field->getOptions();
        $parsed = $parse($value);
        if (null === $parsed)
        {
          unset($options[$option]);
        }
        else
        {
          $options[$option] = $parsed;
        }
        $field->setOptions($options);
      },
    ];
  }

  /**
   * optionClass
   * The classes of the row of an option shown for some types (view-by-choices of design-bundle).
   *
   * @param list<string> $types
   *
   * @return string
   */
  private static function optionClass(array $types): string
  {
    return 'view-element-by-choices content-block-field-option '.implode(' ', array_map(static fn (string $type): string => "content-block-field-option-{$type}", $types));
  }

  /**
   * parseChoices
   * The choices of a field "choice" written one by line, "value: Label" (or "value").
   *
   * @param mixed $text
   *
   * @return array<string, string>|null
   */
  private static function parseChoices(mixed $text): ?array
  {
    $choices = [];
    foreach (preg_split('/\R/', \is_scalar($text) ? (string) $text : '') ?: [] as $line)
    {
      [$value, $label] = array_pad(array_map('trim', explode(':', $line, 2)), 2, null);
      if (null !== $value && '' !== $value && \strlen($value) <= 255)
      {
        $choices[$value] = null !== $label && '' !== $label ? $label : $value;
      }
    }

    return [] === $choices ? null : $choices;
  }

  /**
   * formatChoices
   *
   * @param mixed $choices
   *
   * @return string
   */
  private static function formatChoices(mixed $choices): string
  {
    $lines = [];
    foreach (\is_array($choices) ? $choices : [] as $value => $label)
    {
      $lines[] = (string) $value === (string) $label ? (string) $value : $value.': '.(\is_scalar($label) ? (string) $label : '');
    }

    return implode("\n", $lines);
  }

  /**
   * parseNumber
   *
   * @param mixed $text
   *
   * @return int|float|null
   */
  private static function parseNumber(mixed $text): int|float|null
  {
    $text = str_replace(',', '.', \is_scalar($text) ? trim((string) $text) : '');
    if (!is_numeric($text))
    {
      return null;
    }

    return str_contains($text, '.') ? (float) $text : (int) $text;
  }

  /**
   * formatNumber
   *
   * @param mixed $number
   *
   * @return string|null
   */
  private static function formatNumber(mixed $number): ?string
  {
    return \is_int($number) || \is_float($number) ? (string) $number : null;
  }

  /**
   * setFields
   * The fields of a level of the tree, as submitted: added, kept (positions) and removed (their values and children
   * are deleted with them, orphanRemoval / cascade).
   *
   * @param EditorComponentInterface          $component
   * @param EditorComponentTypeInterface|null $parent    null for the first level
   * @param iterable<mixed>                   $fields
   *
   * @return void
   */
  private static function setFields(EditorComponentInterface $component, ?EditorComponentTypeInterface $parent, iterable $fields): void
  {
    $kept = [];
    $position = 0;
    foreach ($fields as $field)
    {
      if (!$field instanceof EditorComponentTypeInterface)
      {
        continue;
      }
      $field->setPosition($position++);
      $component->addField($field);
      if (null !== $parent)
      {
        $parent->addChild($field);
      }
      else
      {
        $field->setParent(null);
      }
      $kept[spl_object_id($field)] = true;
    }
    $current = null !== $parent ? $parent->getChildren()->toArray() : $component->getRootFields();
    foreach ($current as $field)
    {
      if (!isset($kept[spl_object_id($field)]))
      {
        $parent?->removeChild($field);
        $component->removeField($field);
      }
    }
  }

  /**
   * validateFields
   * The keynames of the fields are valid and unique in their level, their types are registered.
   *
   * @param mixed                     $fields
   * @param ExecutionContextInterface $context
   *
   * @return void
   */
  public static function validateFields(mixed $fields, ExecutionContextInterface $context): void
  {
    $keynames = [];
    foreach (\is_iterable($fields) ? $fields : [] as $field)
    {
      if (!$field instanceof EditorComponentTypeInterface)
      {
        continue;
      }
      $keyname = (string) $field->getKeyname();
      if (1 !== preg_match('/^[A-Za-z0-9_-]{1,255}\z/', $keyname))
      {
        $context->addViolation('content_block.editor_component.errors.field_keyname', ['%keyname%' => $keyname]);
      }
      elseif (isset($keynames[$keyname]))
      {
        $context->addViolation('content_block.editor_component.errors.field_keyname_unique', ['%keyname%' => $keyname]);
      }
      $keynames[$keyname] = true;
      self::validateFields($field->getChildren()->toArray(), $context);
    }
  }

  /**
   * componentKeynames
   * The keynames of the EditorComponents (choices of the accepted components).
   *
   * @return array<string, string>
   */
  private function componentKeynames(): array
  {
    $rows = $this->entityManager->createQueryBuilder()
      ->select('component.keyname AS keyname', 'component.name AS name')
      ->from($this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), 'component')
      ->where('component.keyname IS NOT NULL')
      ->orderBy('component.name', 'ASC')
      ->getQuery()
      ->getArrayResult();
    $choices = [];
    foreach ($rows as $row)
    {
      $choices["{$row['name']} ({$row['keyname']})"] = (string) $row['keyname'];
    }

    return $choices;
  }

  /**
   * collection
   * A collection of entries (models of the JSON columns, or fields).
   *
   * @param string               $name
   * @param FormMapper           $entry
   * @param string               $button  translation key of the button "add"
   * @param array<string, mixed> $options
   *
   * @return CollectionEmbedField
   */
  private static function collection(string $name, FormMapper $entry, string $button, array $options): CollectionEmbedField
  {
    return CollectionEmbedField::create($name, $options + [
      'button' => $button,
      'entry' => ['mapper' => $entry],
      'allow' => ['add' => true, 'delete' => true],
      'sortable' => ['value' => 'position', 'editable' => false],
      'prototype' => ['name' => "__{$name}__"],
      'form_options' => ['by_reference' => false],
    ]);
  }

  /**
   * positionField
   * The position of an entry of a collection, written by the sortable list of design-bundle.
   *
   * @return SymfonyField
   */
  private static function positionField(): SymfonyField
  {
    return SymfonyField::create('position', HiddenType::class, [
      'attr' => ['data-collection-sortabled' => ''],
      'getter' => static fn (object $entry): string => (string) ($entry instanceof EditorComponentTypeInterface ? $entry->getPosition() : ($entry->position ?? 0)),
      'setter' => static function (object $entry, mixed $position): void {
        $position = is_numeric($position) ? (int) $position : 0;
        if ($entry instanceof EditorComponentTypeInterface)
        {
          $entry->setPosition($position);
        }
        elseif (property_exists($entry, 'position'))
        {
          $entry->position = $position;
        }
      },
    ]);
  }

  /**
   * variantMapper
   *
   * @return FormMapper
   */
  private static function variantMapper(): FormMapper
  {
    return new FormMapper('variant', VariantModel::class)
      ->add(self::positionField())
      ->add(TextField::create('keyname', ['required' => true, 'constraints' => [new Regex(pattern: Keyname::PATTERN, message: 'content_block.editor_component.errors.variant_keyname')]]))
      ->add(TextField::create('label', ['label' => 'content_block.editor_component.fields.label']))
      ->add(SwitchField::create('default', ['label' => 'content_block.editor_component.fields.default_variant']));
  }

  /**
   * slotMapper
   *
   * @param array<string, string> $componentKeynames
   *
   * @return FormMapper
   */
  private static function slotMapper(array $componentKeynames): FormMapper
  {
    return new FormMapper('slot', SlotModel::class)
      ->add(self::positionField())
      ->add(TextField::create('keyname', ['required' => true, 'constraints' => [new Regex(pattern: Keyname::PATTERN, message: 'content_block.editor_component.errors.slot_keyname')]]))
      ->add(TextField::create('label', ['label' => 'content_block.editor_component.fields.label']))
      ->add(TextField::create('categories', ['label' => 'content_block.editor_component.fields.accepts_categories']))
      ->add(SelectField::create('components', $componentKeynames, ['label' => 'content_block.editor_component.fields.accepts_components', 'form_options' => ['multiple' => true, 'choice_translation_domain' => false]]))
      ->add(SwitchField::create('layout', ['label' => 'content_block.editor_component.fields.accepts_layout']))
      ->add(SwitchField::create('libraries', ['label' => 'content_block.editor_component.fields.accepts_libraries']));
  }

  /**
   * restrictionMapper
   *
   * @return FormMapper
   */
  public static function restrictionMapper(): FormMapper
  {
    return new FormMapper('restriction', RestrictionModel::class)
      ->add(SelectField::create('condition', [
        'content_block.editor_component.restrictions.include' => RestrictionModel::INCLUDE,
        'content_block.editor_component.restrictions.exclude' => RestrictionModel::EXCLUDE,
      ], ['label' => 'content_block.editor_component.fields.condition', 'required' => true]))
      ->add(TextField::create('owner', ['label' => 'content_block.editor_component.fields.restriction_owner', 'helper' => 'content_block.editor_component.helpers.restriction_owner']))
      ->add(TextField::create('ownerId', ['label' => 'content_block.editor_component.fields.restriction_owner_id']))
      ->add(TextField::create('area', ['label' => 'content_block.editor_component.fields.restriction_area']))
      ->add(TextField::create('container', ['label' => 'content_block.editor_component.fields.restriction_container']));
  }
}
