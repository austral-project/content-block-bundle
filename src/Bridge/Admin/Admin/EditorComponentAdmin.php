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
use Austral\ContentBlockBundle\Bridge\Admin\Model\VariantModel;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Bridge\Admin\Usage\UsageFinder;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemPicto;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;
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
 *   the allowed content (what a container accepts: shown for a container), the restrictions (where the component can
 *   be placed), data provider, render cache, and the tree of the fields (EditorComponentType: name, keyname, type
 *   among the registered field types and the settings of its type, required, variants when the component has some,
 *   the fields of a list or a group), each one with the number of its values (deleted with the field). A field is
 *   added by the panel of the field types (the buttons "add" of the root and of each group or list open it; component
 *   editor-component-fields of assets/). A group lays out its children in a row or a column (block editor) and can
 *   receive blocks: it is a slot of a layout block (keyname unique in the component, not in a list), with what it
 *   accepts. "Used by": the owners of its blocks, their area and a link to their edit page.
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
   * Prefix of the name of the elements shown by the switch "can receive blocks" of a group (data-toggle of
   * design-bundle), followed by the depth of the field: the toggle of an entry does not reach the entries of its
   * children.
   */
  public const string SLOT_ACCEPTS_TOGGLE = 'content-block-slot-accepts-';

  /**
   * Template of the panel of the field types.
   */
  public const string FIELD_TYPES_TEMPLATE = '@AustralContentBlock/admin/field-types/field-types.html.twig';

  /**
   * Families of the field types in the panel "add a field" (the other registered types: family "other").
   */
  public const array FIELD_TYPE_FAMILIES = [
    'text' => ['title', 'text', 'textarea', 'wysiwyg'],
    'link' => ['button', 'url', 'email', 'phone', 'address'],
    'media' => ['image', 'file', 'video', 'embed', 'graphicItem'],
    'choice' => ['choice', 'switch', 'number', 'color'],
    'date' => ['date', 'time', 'datetime', 'period'],
    'object' => ['object', 'objects'],
    'structure' => ['group', 'list', 'separate'],
  ];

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
    'direction' => ['group'],
    'slot' => ['group'],
    'accepts' => ['group'],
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
    self::addAccepted($mapper, $componentKeynames);
    self::addRestrictions($mapper);
    $this->addFields($mapper, $component, $event->isCreate(), $componentKeynames);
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
      $label = \is_string($category['label'] ?? null) && '' !== $category['label'] ? $category['label'] : (string) $name;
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
   * addAccepted
   * The allowed content: what a container accepts, shown when "isContainer" is "yes" (data-toggle of design-bundle,
   * ACCEPTS_TOGGLE). A slot of a layout block has its own (settings of its group field).
   *
   * @param FormMapper            $mapper
   * @param array<string, string> $componentKeynames
   *
   * @return void
   */
  private static function addAccepted(FormMapper $mapper, array $componentKeynames): void
  {
    $fieldset = $mapper->addFieldset('accepts', 'content_block.editor_component.fieldsets.accepts')->setCollapse(true)
      ->setAttr(['data-toggle-element' => self::ACCEPTS_TOGGLE]);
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
        'getter' => static fn (EditorComponentInterface $component): string => implode(', ', GroupType::names((array) ($component->getAccepts()['categories'] ?? []))),
        'setter' => static function (EditorComponentInterface $component, mixed $categories): void {
          $component->setAccepts(['categories' => GroupType::names(explode(',', \is_scalar($categories) ? (string) $categories : ''))] + $component->getAccepts());
        },
      ]))
      ->add(SelectField::create('acceptsComponents', $componentKeynames, [
        'label' => 'content_block.editor_component.fields.accepts_components',
        'form_options' => ['multiple' => true, 'choice_translation_domain' => false],
        'getter' => static fn (EditorComponentInterface $component): array => GroupType::names((array) ($component->getAccepts()['components'] ?? [])),
        'setter' => static function (EditorComponentInterface $component, mixed $keynames): void {
          $component->setAccepts(['components' => GroupType::names(\is_array($keynames) ? $keynames : [])] + $component->getAccepts());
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
   * variants (as saved); the panel of the field types (component editor-component-fields of assets/, on the fieldset).
   *
   * @param FormMapper               $mapper
   * @param EditorComponentInterface $component
   * @param bool                     $create
   * @param array<string, string>    $componentKeynames choices of the components accepted by a slot
   *
   * @return void
   */
  private function addFields(FormMapper $mapper, EditorComponentInterface $component, bool $create, array $componentKeynames): void
  {
    $valueCounts = $create ? [] : $this->usageFinder->valuesByField($component);
    $hasVariants = [] !== $component->getVariants();
    $mapper->addFieldset('fields', 'content_block.editor_component.fieldsets.fields')
      ->setAttr(['data-content-block-field-tree' => ''])
      ->add($this->fieldsCollection('fields', 1, $valueCounts, $hasVariants, $componentKeynames, [
        'getter' => static fn (EditorComponentInterface $component): array => $component->getRootFields(),
        'setter' => static function (EditorComponentInterface $component, mixed $fields): void {
          self::setFields($component, null, \is_iterable($fields) ? $fields : []);
        },
        'constraints' => [new Callback(self::validateFields(...)), new Callback(self::validateSlots(...))],
      ]))
      ->add(TemplateField::create('fieldTypes', self::FIELD_TYPES_TEMPLATE, [], ['families' => self::fieldTypeFamilies($this->fieldTypes->getNames())]));
  }

  /**
   * fieldTypeFamilies
   * The registered field types by family (FIELD_TYPE_FAMILIES), the others in the family "other"; the empty families
   * are left out.
   *
   * @param list<string> $types names of the registered field types
   *
   * @return array<string, list<string>>
   */
  public static function fieldTypeFamilies(array $types): array
  {
    $families = [];
    $placed = [];
    foreach (self::FIELD_TYPE_FAMILIES as $family => $members)
    {
      $found = array_values(array_intersect($members, $types));
      if ([] !== $found)
      {
        $families[$family] = $found;
        $placed = array_merge($placed, $found);
      }
    }
    $others = array_values(array_diff($types, $placed));
    if ([] !== $others)
    {
      $families['other'] = $others;
    }

    return $families;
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
   * @param string                $name
   * @param int                   $depth             1 for the first level
   * @param array<string, int>    $valueCounts       number of values by field
   * @param bool                  $hasVariants       the component has variants
   * @param array<string, string> $componentKeynames choices of the components accepted by a slot
   * @param array<string, mixed>  $options
   *
   * @return CollectionEmbedField
   */
  private function fieldsCollection(string $name, int $depth, array $valueCounts, bool $hasVariants, array $componentKeynames, array $options): CollectionEmbedField
  {
    return self::collection($name, $this->fieldMapper($depth, $valueCounts, $hasVariants, $componentKeynames), 'content_block.editor_component.actions.add_field', $options + [
      'label' => 1 === $depth ? false : 'content_block.editor_component.fields.children',
      'prototype' => ['name' => "__field{$depth}__"],
    ]);
  }

  /**
   * fieldMapper
   * The form of a field of an EditorComponent; the variants showing the field only when the component has variants
   * (without the input, the variants of the field are kept); the settings of its type only (component
   * editor-component-fields of assets/).
   *
   * @param int                   $depth
   * @param array<string, int>    $valueCounts
   * @param bool                  $hasVariants
   * @param array<string, string> $componentKeynames
   *
   * @return FormMapper
   */
  private function fieldMapper(int $depth, array $valueCounts, bool $hasVariants, array $componentKeynames): FormMapper
  {
    $class = $this->entityManager->getClassMetadata(EditorComponentTypeInterface::class)->getName();
    $mapper = new FormMapper('field', $class);
    $mapper->add(self::positionField())
      ->add(TextField::create('name', [
        'required' => true,
        'label' => 'content_block.editor_component.fields.field_name',
        'helper' => 'content_block.editor_component.helpers.field_name',
        'constraints' => [new NotBlank(message: 'errors.required')],
      ]))
      ->add(TextField::create('keyname', [
        'required' => true,
        'label' => 'content_block.editor_component.fields.field_keyname',
        'helper' => 'content_block.editor_component.helpers.field_keyname',
        'constraints' => [new NotBlank(message: 'errors.required')],
      ]))
      ->add($this->typeField())
      ->add(SwitchField::create('isRequired', ['label' => 'content_block.editor_component.fields.is_required', 'helper' => 'content_block.editor_component.helpers.is_required']))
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
    $this->addGroupFields($mapper, $depth, $componentKeynames);
    if ($depth < self::FIELDS_DEPTH)
    {
      $mapper->add($this->childrenCollection($depth, $valueCounts, $hasVariants, $componentKeynames));
    }

    return $mapper;
  }

  /**
   * typeField
   * The type of a field among the registered field types (chosen in the panel of the field types when the field is
   * added); it shows the settings of its type (data-content-block-field-type, component editor-component-fields: the
   * settings of the entry only, not those of its children).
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

    return SelectField::create('type', $types, [
      'label' => 'content_block.editor_component.fields.type',
      'helper' => 'content_block.editor_component.helpers.type',
      'required' => true,
      'constraints' => [new NotBlank(message: 'errors.required')],
      'attr' => ['data-content-block-field-type' => ''],
    ]);
  }

  /**
   * childrenCollection
   * The fields of a list or a group (next level of the tree).
   *
   * @param int                   $depth             depth of the list or the group
   * @param array<string, int>    $valueCounts
   * @param bool                  $hasVariants
   * @param array<string, string> $componentKeynames
   *
   * @return CollectionEmbedField
   */
  private function childrenCollection(int $depth, array $valueCounts, bool $hasVariants, array $componentKeynames): CollectionEmbedField
  {
    return $this->fieldsCollection('children', $depth + 1, $valueCounts, $hasVariants, $componentKeynames, [
      'helper' => 'content_block.editor_component.helpers.children',
      'row_attr' => self::optionRowAttr(['list', 'group']),
      'getter' => static function (EditorComponentTypeInterface $field): array {
        $children = array_values($field->getChildren()->toArray());
        usort($children, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());

        return $children;
      },
      // A new list or group is not in the component yet: its children are added to it with it (setFields())
      'setter' => static function (EditorComponentTypeInterface $field, mixed $children): void {
        self::setFields($field->getEditorComponent(), $field, \is_iterable($children) ? $children : []);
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
    $prefix = 'content_block.editor_component.options.';
    $helper = 'content_block.editor_component.helpers.';
    $mapper
      ->add(TextField::create('optionTags', self::option('tags', $prefix.'tags', $helper.'tags', static fn (mixed $tags): ?array => [] === ($list = Keyname::list($tags)) ? null : $list, static fn (mixed $tags): string => implode(', ', \is_array($tags) ? array_map('strval', $tags) : []))))
      ->add(TextareaField::create('optionChoices', TextareaField::HEIGHT_MIDDLE, self::option('choices', $prefix.'choices', $helper.'choices', self::parseChoices(...), self::formatChoices(...))))
      ->add(SwitchField::create('optionMultiple', self::option('multiple', $prefix.'multiple', $helper.'multiple', static fn (mixed $value): ?bool => $value ? true : null, static fn (mixed $value): bool => (bool) $value)))
      ->add(SwitchField::create('optionExpanded', self::option('expanded', $prefix.'expanded', $helper.'expanded', static fn (mixed $value): ?bool => $value ? true : null, static fn (mixed $value): bool => (bool) $value)))
      ->add(TextField::create('optionMin', self::option('min', $prefix.'min', $helper.'min', self::parseNumber(...), self::formatNumber(...))))
      ->add(TextField::create('optionMax', self::option('max', $prefix.'max', $helper.'max', self::parseNumber(...), self::formatNumber(...))))
      ->add(TextField::create('optionStep', self::option('step', $prefix.'step', $helper.'step', self::parseNumber(...), self::formatNumber(...))))
      ->add(TextField::create('optionRatio', self::option('ratio', $prefix.'ratio', $helper.'ratio', Keyname::normalize(...), static fn (mixed $value): ?string => \is_string($value) ? $value : null)))
      ->add(TextField::create('optionPalette', self::option('palette', $prefix.'palette', $helper.'palette', static fn (mixed $palette): ?array => [] === ($list = Keyname::list($palette)) ? null : $list, static fn (mixed $palette): string => implode(', ', \is_array($palette) ? array_map('strval', array_is_list($palette) ? $palette : array_keys($palette)) : []))))
      ->add(SelectField::create('optionEntityClass', array_flip($this->targetChoices->objectTargets()), self::option('entityClass', $prefix.'entity_class', $helper.'entity_class', static fn (mixed $class): ?string => \is_string($class) && '' !== $class ? $class : null, static fn (mixed $class): ?string => \is_string($class) ? $class : null) + [
        'placeholder' => 'content_block.editor_component.options.all_targets',
        'form_options' => ['choice_translation_domain' => false],
      ]));
  }

  /**
   * addGroupFields
   * The settings of a group: the layout of its children in the block editor, "can receive blocks" (a slot of a layout
   * block) and, shown when it is on (data-toggle of design-bundle, SLOT_ACCEPTS_TOGGLE + depth), what the slot
   * accepts: categories, components, layout blocks, libraries (GroupType::OPTION_ACCEPTS).
   *
   * @param FormMapper            $mapper
   * @param int                   $depth
   * @param array<string, string> $componentKeynames
   *
   * @return void
   */
  private function addGroupFields(FormMapper $mapper, int $depth, array $componentKeynames): void
  {
    $prefix = 'content_block.editor_component.options.';
    $helper = 'content_block.editor_component.helpers.';
    $toggle = self::SLOT_ACCEPTS_TOGGLE.$depth;
    $acceptsRow = ['data-toggle-element' => $toggle];
    $mapper
      // Required: no empty choice (column by default)
      ->add(SelectField::create('optionDirection', [
        'content_block.editor_component.directions.col' => GroupType::DIRECTION_COL,
        'content_block.editor_component.directions.row' => GroupType::DIRECTION_ROW,
      ], array_replace(self::option(GroupType::OPTION_DIRECTION, $prefix.'direction', $helper.'direction', static fn (mixed $direction): ?string => GroupType::DIRECTION_ROW === $direction ? GroupType::DIRECTION_ROW : null, static fn (mixed $direction): string => GroupType::DIRECTION_ROW === $direction ? GroupType::DIRECTION_ROW : GroupType::DIRECTION_COL), ['required' => true])))
      ->add(SwitchField::create('optionSlot', self::option(GroupType::OPTION_SLOT, $prefix.'slot', $helper.'slot', static fn (mixed $value): ?bool => $value ? true : null, static fn (mixed $value): bool => (bool) $value) + [
        'attr' => ['data-toggle' => (string) json_encode(['name' => $toggle, 'view' => '1', 'hide' => '0'])],
      ]))
      ->add(SelectField::create('optionAcceptsCategories', self::categoryChoices($this->categories), self::acceptsOption('categories', $prefix.'slot_categories', $helper.'slot_categories', static fn (mixed $names): array => GroupType::names($names), $acceptsRow) + [
        'form_options' => ['multiple' => true],
      ]))
      ->add(SelectField::create('optionAcceptsComponents', $componentKeynames, self::acceptsOption('components', $prefix.'slot_components', $helper.'slot_components', static fn (mixed $names): array => GroupType::names($names), $acceptsRow) + [
        'form_options' => ['multiple' => true, 'choice_translation_domain' => false],
      ]))
      ->add(SwitchField::create('optionAcceptsLayout', self::acceptsOption('layout', $prefix.'slot_layout', $helper.'slot_layout', static fn (mixed $value): bool => (bool) $value, $acceptsRow)))
      ->add(SwitchField::create('optionAcceptsLibraries', self::acceptsOption('libraries', $prefix.'slot_libraries', $helper.'slot_libraries', static fn (mixed $value): bool => (bool) $value, $acceptsRow)));
  }

  /**
   * acceptsOption
   * The options of the input of a key of what a slot group accepts (GroupType::OPTION_ACCEPTS), read normalised by
   * GroupType::slotAccepts(); removed when the group is not a slot.
   *
   * @param string                $key    categories, components, layout or libraries
   * @param string                $label
   * @param string                $helper
   * @param callable              $parse  value of the input => value of the key
   * @param array<string, string> $rowAttr
   *
   * @return array<string, mixed>
   */
  private static function acceptsOption(string $key, string $label, string $helper, callable $parse, array $rowAttr): array
  {
    return [
      'label' => $label,
      'helper' => $helper,
      'required' => false,
      'auto_constraints' => false,
      'row_attr' => self::optionRowAttr(self::OPTION_TYPES[GroupType::OPTION_ACCEPTS]) + $rowAttr,
      'getter' => static fn (EditorComponentTypeInterface $field): mixed => GroupType::slotAccepts($field)[$key],
      // Written for a slot group only (its switch "slot" is written before): no option "accepts" for the other fields
      'setter' => static function (EditorComponentTypeInterface $field, mixed $value) use ($key, $parse): void {
        $options = $field->getOptions();
        if (GroupType::isSlot($field))
        {
          $options[GroupType::OPTION_ACCEPTS] = [$key => $parse($value)] + GroupType::slotAccepts($field);
        }
        else
        {
          unset($options[GroupType::OPTION_ACCEPTS]);
        }
        $field->setOptions($options);
      },
    ];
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
      'row_attr' => self::optionRowAttr(self::OPTION_TYPES[$option]),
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
   * optionRowAttr
   * The attributes of the row of a setting shown for some types only (component editor-component-fields of assets/).
   *
   * @param list<string> $types
   *
   * @return array<string, string>
   */
  private static function optionRowAttr(array $types): array
  {
    return ['class' => 'content-block-field-option', 'data-content-block-field-types' => implode(' ', $types)];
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
   * The fields of a level of the tree, as submitted, in the order of their positions (written by the page): added,
   * kept (positions) and removed (their values and children are deleted with them, orphanRemoval / cascade). A new
   * list or group is not in the component yet ($component null): its children are added to the component with it.
   *
   * @param EditorComponentInterface|null     $component
   * @param EditorComponentTypeInterface|null $parent    null for the first level
   * @param iterable<mixed>                   $fields
   *
   * @return void
   */
  private static function setFields(?EditorComponentInterface $component, ?EditorComponentTypeInterface $parent, iterable $fields): void
  {
    $submitted = [];
    foreach ($fields as $field)
    {
      if ($field instanceof EditorComponentTypeInterface)
      {
        $submitted[] = $field;
      }
    }
    // Stable: the fields without position keep their order
    usort($submitted, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());
    $kept = [];
    $position = 0;
    foreach ($submitted as $field)
    {
      $field->setPosition($position++);
      if (null !== $parent)
      {
        $parent->addChild($field);
      }
      else
      {
        $field->setParent(null);
      }
      if (null !== $component)
      {
        self::attach($component, $field);
      }
      $kept[spl_object_id($field)] = true;
    }
    $current = null !== $parent ? $parent->getChildren()->toArray() : ($component?->getRootFields() ?? []);
    foreach ($current as $field)
    {
      if (!isset($kept[spl_object_id($field)]))
      {
        $parent?->removeChild($field);
        $component?->removeField($field);
      }
    }
  }

  /**
   * attach
   * A field and the fields below it in the component.
   *
   * @param EditorComponentInterface     $component
   * @param EditorComponentTypeInterface $field
   *
   * @return void
   */
  private static function attach(EditorComponentInterface $component, EditorComponentTypeInterface $field): void
  {
    $component->addField($field);
    foreach ($field->getChildren() as $child)
    {
      self::attach($component, $child);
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
   * validateSlots
   * The groups that can receive blocks (slots of a layout block): their keynames are unique in the component (the
   * blocks of a slot are placed by its keyname, Component::slot) and none is in a list (a list repeats its rows). The
   * messages are translated in the domain of the bundle.
   *
   * @param mixed                     $fields the fields of the first level
   * @param ExecutionContextInterface $context
   *
   * @return void
   */
  public static function validateSlots(mixed $fields, ExecutionContextInterface $context): void
  {
    $keynames = [];
    $walk = static function (iterable $fields, bool $inList) use (&$walk, &$keynames, $context): void {
      foreach ($fields as $field)
      {
        if (!$field instanceof EditorComponentTypeInterface)
        {
          continue;
        }
        if (GroupType::isSlot($field))
        {
          $keyname = (string) $field->getKeyname();
          if ($inList)
          {
            $context->buildViolation('content_block.editor_component.errors.slot_in_list', ['%keyname%' => $keyname])->setTranslationDomain('austral')->addViolation();
          }
          elseif (isset($keynames[$keyname]))
          {
            $context->buildViolation('content_block.editor_component.errors.slot_keyname_unique', ['%keyname%' => $keyname])->setTranslationDomain('austral')->addViolation();
          }
          $keynames[$keyname] = true;
        }
        $walk($field->getChildren()->toArray(), $inList || ListType::getName() === $field->getType());
      }
    };
    $walk(\is_iterable($fields) ? $fields : [], false);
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
