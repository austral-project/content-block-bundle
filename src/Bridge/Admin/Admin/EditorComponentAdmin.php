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
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\TargetChoices;
use Austral\ContentBlockBundle\Bridge\Admin\Form\EditorComponentFieldType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\StyleAxesType;
use Austral\ContentBlockBundle\Bridge\Admin\Model\Keyname;
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\Bridge\Admin\Model\VariantModel;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Bridge\Admin\Restriction\RestrictionMapper;
use Austral\ContentBlockBundle\Bridge\Admin\Usage\UsageFinder;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemPicto;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Field\JsonLdRole;
use Austral\ContentBlockBundle\Field\Type\CodeType;
use Austral\ContentBlockBundle\Field\Type\ColorType;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;
use Austral\ContentBlockBundle\Value\Code;
use Austral\Contracts\Action\Action;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\CollectionEmbedField;
use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\ListBundle\Column\SwitchColumn;
use Austral\ListBundle\Column\TemplateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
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
 * - Form: name, keyname (optional: made from the name when the component is saved; unique: the keyname of another
 *   component is refused), category (among austral_content_block.categories), picture, picto (with
 *   graphic-items-bundle), flags, a template by render channel (austral_content_block.channels: a path for a channel
 *   of format html, a switch for a channel of format json),
 *   variants (one default), style axes (the axes of the configuration, their values allowed and ONE default value),
 *   the allowed content (what a container accepts: shown for a container), the restrictions (where the component can
 *   be placed), data provider, render cache, and the tree of the fields (EditorComponentType: name, keyname, type
 *   among the registered field types and the settings of its type, required, variants when the component has some,
 *   its role JSON-LD with seo-bundle, the fields of a list or a group), each one with the number of its values
 *   (deleted with the field). The fields are ONE flat collection: each entry has its parent (hidden: the id of a
 *   field, or the key of a field added in the page) and its position; the page shows them as a tree, the tree is
 *   rebuilt when the component is saved (setTree()). A field is added by the aside of the field types (the buttons
 *   "add" of the root and of each group or list open it; component editor-component-fields of assets/): its type is
 *   fixed (a hidden input, shown in its header) and its form is the one of its type (EditorComponentFieldType: one
 *   prototype by type in the page). A group lays out its children in a row or a column (block editor) and can receive
 *   blocks: it is a slot of a layout block (keyname unique in the component, not in a list), with what it accepts.
 *   "Used by": the owners of its blocks, their area and a link to their edit page.
 * - A component still used is not deleted (DoctrineListener, message of InUseExceptionListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EditorComponentAdmin extends Admin
{
  /**
   * Most levels of the tree of the fields (the lists and groups of the first level contain fields, which may be lists
   * and groups of fields).
   */
  public const int FIELDS_DEPTH = 3;

  /**
   * Pattern of the keyname of a field.
   */
  public const string FIELD_KEYNAME_PATTERN = '/^[A-Za-z0-9_-]{1,255}\z/';

  /**
   * Most characters of the name of a field (its column).
   */
  public const int FIELD_NAME_MAX_LENGTH = 255;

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
   * Toggle of the inputs of the allowed content, shown when the container receives blocks.
   */
  public const string ACCEPTS_BLOCKS_TOGGLE = 'content-block-accepts-blocks';

  /**
   * Template of the panel of the field types.
   */
  public const string FIELD_TYPES_TEMPLATE = '@AustralContentBlock/admin/field-types/field-types.html.twig';

  /**
   * Template of the button "add a field" of the first level of the tree (and of the prototypes of its types).
   */
  public const string FIELD_ADD_TEMPLATE = '@AustralContentBlock/admin/field-types/field-add.html.twig';

  /**
   * Template of the button "collapse all / expand all" of the fields, at the top of the tree.
   */
  public const string FIELD_COLLAPSE_TEMPLATE = '@AustralContentBlock/admin/field-types/field-collapse.html.twig';

  /**
   * Picto of a field type (header of a field, aside of the field types); the others: DEFAULT_FIELD_PICTO.
   */
  public const array FIELD_TYPE_PICTOS = [
    'title' => 'austral-picto/text',
    'text' => 'austral-picto/edit',
    'textarea' => 'austral-picto/paragraph',
    'wysiwyg' => 'austral-picto/file-text',
    'code' => 'austral-picto/code',
    'button' => 'austral-picto/link',
    'url' => 'austral-picto/link-2',
    'email' => 'austral-picto/mail',
    'phone' => 'austral-picto/phone',
    'address' => 'austral-picto/map',
    'image' => 'austral-picto/image',
    'file' => 'austral-picto/file',
    'video' => 'austral-picto/movie',
    'embed' => 'austral-picto/code',
    'graphicItem' => 'austral-picto/star',
    'choice' => 'austral-picto/list',
    'switch' => 'austral-picto/toggle-right',
    'number' => 'austral-picto/hash',
    'color' => 'austral-picto/droplet',
    'date' => 'austral-picto/calendar',
    'time' => 'austral-picto/clock',
    'datetime' => 'austral-picto/calendar-2',
    'period' => 'austral-picto/historic',
    'object' => 'austral-picto/box',
    'objects' => 'austral-picto/layers',
    'group' => 'austral-picto/columns',
    'list' => 'austral-picto/list-ul',
    'separate' => 'austral-picto/minus',
  ];

  /**
   * Picto of a field type without its own.
   */
  public const string DEFAULT_FIELD_PICTO = 'austral-picto/file';

  /**
   * Families of the field types in the panel "add a field" (the other registered types: family "other").
   */
  public const array FIELD_TYPE_FAMILIES = [
    'text' => ['title', 'text', 'textarea', 'wysiwyg', 'code'],
    'link' => ['button', 'url', 'email', 'phone', 'address'],
    'media' => ['image', 'file', 'video', 'embed', 'graphicItem'],
    'choice' => ['choice', 'switch', 'number', 'color'],
    'date' => ['date', 'time', 'datetime', 'period'],
    'object' => ['object', 'objects'],
    'structure' => ['group', 'list', 'separate'],
  ];

  /**
   * Field types with options, by option of the form (only in the form of a field of these types).
   */
  public const array OPTION_TYPES = [
    'tags' => ['title'],
    'languages' => ['code'],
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
   * @param RestrictionMapper                   $restrictionMapper
   * @param EditorTexts                         $texts             texts of the components in the other languages
   * @param array<string, array<string, mixed>> $channels          austral_content_block.channels
   * @param bool                                $cacheEnabled      the cache of the content blocks is enabled
   * @param array<string, array<string, mixed>> $categories        austral_content_block.categories
   * @param GraphicItemPicto|null               $graphicItemPicto  the selector of pictos (graphic-items-bundle)
   * @param list<string>                        $titleTags         austral_content_block.title_tags
   * @param bool                                $jsonLd            seo-bundle is enabled: the role JSON-LD of the fields is offered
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
    private readonly RestrictionMapper $restrictionMapper,
    private readonly EditorTexts $texts,
    private readonly array $channels,
    private readonly bool $cacheEnabled = false,
    private readonly array $categories = [],
    private readonly ?GraphicItemPicto $graphicItemPicto = null,
    private readonly array $titleTags = Configuration::DEFAULT_TITLE_TAGS,
    private readonly bool $jsonLd = false,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [AdminEvents::FORM_SAVE_BEFORE => 'generateKeyname', AdminEvents::DUPLICATE => 'duplicate'];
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
      ->add(new ValueColumn('name', ['getter' => fn (EditorComponentInterface $component): string => $this->texts->name($component)]))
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
    $this->addVariants($mapper);
    $this->addStyles($mapper);
    $componentKeynames = $this->componentKeynames();
    $this->addAccepted($mapper, $componentKeynames);
    $this->addRestrictions($mapper);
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
      ->setTheme(Fieldset::THEME_PRIMARY)
      ->add(SwitcherField::create('isEnabled', [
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
      ]))
      ->add(SwitcherField::create('isContainer', [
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
        'label' => 'content_block.editor_component.fields.is_container',
        'helper' => 'content_block.editor_component.helpers.is_container',
        // The attributes of the radios (the switcher of design-bundle renders them): the first one carries data-toggle
        'form_options' => ['choice_attr' => static fn (mixed $value, string|int $label): array => [
          'class' => 'field_'.str_replace(['.', ' '], '_', strtolower((string) $label)),
          'autocomplete' => 'off',
          'data-toggle' => $acceptsToggle,
        ]],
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

    $fieldset = $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('keyname', [
        'helper' => 'content_block.editor_component.helpers.keyname',
        'constraints' => [
          new Regex(pattern: '/^[A-Za-z0-9_-]{1,255}\z/', message: 'content_block.editor_component.errors.keyname'),
          new Callback($this->uniqueKeynameValidator($component)),
        ],
      ]))
      ->add(TextField::create('name', ['required' => true, 'constraints' => [new NotBlank(message: 'errors.required')]]));
    $this->addNameTranslations($fieldset, 'content_block.editor_component.fields.name_translated');
    $fieldset->add(TextareaField::create('description', TextareaField::HEIGHT_MIDDLE, [
      'label' => 'content_block.editor_component.fields.description',
      'helper' => 'content_block.editor_component.helpers.description',
      'required' => false,
      // The Length below: the one the mapping would give, stated once
      'auto_constraints' => false,
      'constraints' => [$this->descriptionLength()],
    ]));
    $this->addDescriptionTranslations($fieldset);
    $fieldset->add($this->categoryField($component, $create));
    $groupMedia = $fieldset->addGroup('media')->setDirection(Group::DIRECTION_ROW);
    $groupMedia->add(UploadField::create('image', ['label' => 'fields.picture.entitled']));
    if (null !== $this->graphicItemPicto)
    {
      $groupMedia->add($this->graphicItemPicto->field('graphicItem', ['label' => 'fields.graphicItem.entitled', 'helper' => 'content_block.editor_component.helpers.graphic_item']));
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
    $component->setKeyname($this->uniqueKeyname((string) $component->getName(), (string) $component->getId()));
  }

  /**
   * duplicate
   * The copy of a component (its fields are copied by Listener\EntityManagerListener) gets a free keyname, made from the
   * one of its source, and is disabled (AdminEvents::DUPLICATE).
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   */
  protected function duplicate(ObjectAdminEvent $event): void
  {
    $copy = $event->getObject();
    if ($copy instanceof EditorComponentInterface)
    {
      $copy->setKeyname($this->uniqueKeyname($copy->getKeyname() ?: (string) $copy->getName(), (string) $copy->getId()));
      $copy->setIsEnabled(false);
    }
  }

  /**
   * uniqueKeynameValidator
   * The keyname typed is not the keyname of another component (the blocks, the templates and the MCP tools find a
   * component by it). An empty keyname is made from the name when the component is saved (generateKeyname()); the
   * keyname of the component when its form is built is accepted (unchanged). The message is translated in the domain
   * of the bundle.
   *
   * @param EditorComponentInterface $component the component of the form
   *
   * @return \Closure(mixed, ExecutionContextInterface): void
   */
  private function uniqueKeynameValidator(EditorComponentInterface $component): \Closure
  {
    $current = $component->getKeyname();
    $id = (string) $component->getId();

    return function (mixed $keyname, ExecutionContextInterface $context) use ($current, $id): void {
      if (!\is_string($keyname) || '' === $keyname || $keyname === $current)
      {
        return;
      }
      $used = [] !== $this->entityManager->createQueryBuilder()
        ->select('component.id AS id')
        ->from($this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), 'component')
        ->where('component.keyname = :keyname')
        ->andWhere('component.id != :id')
        ->setParameter('keyname', $keyname)
        ->setParameter('id', $id)
        ->setMaxResults(1)
        ->getQuery()
        ->getSingleColumnResult();
      if ($used)
      {
        $context->buildViolation('content_block.editor_component.errors.keyname_used', ['%keyname%' => $keyname])->setTranslationDomain('austral')->addViolation();
      }
    };
  }

  /**
   * uniqueKeyname
   * A keyname made from a name, unique among the EditorComponents except the component itself.
   *
   * @param string $name
   * @param string $id   id of the component itself
   *
   * @return string
   */
  private function uniqueKeyname(string $name, string $id): string
  {
    $base = Keyname::slug($name);
    $rows = $this->entityManager->createQueryBuilder()
      ->select('component.keyname AS keyname')
      ->from($this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), 'component')
      ->where('component.keyname = :base OR component.keyname LIKE :prefix')
      ->andWhere('component.id != :id')
      ->setParameter('base', $base)
      // "_" of the keyname is a wildcard of LIKE: more rows, the exact keynames are compared by Keyname::unique()
      ->setParameter('prefix', $base.'-%')
      ->setParameter('id', $id)
      ->getQuery()
      ->getArrayResult();

    return Keyname::unique($base, array_map(static fn (array $row): string => (string) $row['keyname'], $rows));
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
  private function addVariants(FormMapper $mapper): void
  {
    $mapper->addFieldset('variants', 'content_block.editor_component.fieldsets.variants')
      ->add($this->collection('variants', $this->variantMapper(), 'content_block.editor_component.actions.add_variant', [
        'getter' => static fn (EditorComponentInterface $component): array => VariantModel::fromArray($component->getVariants(), $component->getTranslations()),
        'setter' => function (EditorComponentInterface $component, mixed $models): void {
          $models = \is_iterable($models) ? $models : [];
          $component->setVariants(VariantModel::toArray($models));
          $translations = $component->getTranslations();
          foreach ($this->texts->languages() as $language)
          {
            $translations = EditorTexts::with($translations, $language, 'variants', VariantModel::labels($models, $language));
          }
          $component->setTranslations($translations);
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
    $mapper->addFieldset('styles', 'content_block.editor_component.fieldsets.styles')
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
  private function addAccepted(FormMapper $mapper, array $componentKeynames): void
  {
    $fieldset = $mapper->addFieldset('accepts', 'content_block.editor_component.fieldsets.accepts')
      ->setAttr(['data-toggle-element' => self::ACCEPTS_TOGGLE]);
    $this->addAccepts($fieldset, $componentKeynames);
  }

  /**
   * addRestrictions
   * Where the component can be placed (owners, areas, containers): for every component.
   *
   * @param FormMapper $mapper
   *
   * @return void
   */
  private function addRestrictions(FormMapper $mapper): void
  {
    $mapper->addFieldset('restrictions', 'content_block.editor_component.fieldsets.restrictions')
      ->add($this->collection('restrictions', $this->restrictionMapper->create(), 'content_block.editor_component.actions.add_restriction', [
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
   * What a container accepts: blocks or none (then the other inputs are hidden), categories, components, layout
   * blocks, libraries.
   *
   * @param Fieldset              $fieldset
   * @param array<string, string> $componentKeynames
   *
   * @return void
   */
  private function addAccepts(Fieldset $fieldset, array $componentKeynames): void
  {
    $blocksToggle = (string) json_encode(['name' => self::ACCEPTS_BLOCKS_TOGGLE, 'view' => '1', 'hide' => '0']);
    $shownWithBlocks = ['data-toggle-element' => self::ACCEPTS_BLOCKS_TOGGLE];
    $fieldset
      // "No": a container without blocks (e.g. a banner placed at the root), the other inputs hidden
      ->add(SwitcherField::create('acceptsBlocks', [
        'choices.status.no' => false,
        'choices.status.yes' => true,
      ], [
        'label' => 'content_block.editor_component.fields.accepts_blocks',
        'helper' => 'content_block.editor_component.helpers.accepts_blocks',
        'form_options' => ['choice_attr' => static fn (mixed $value, string|int $label): array => [
          'class' => 'field_'.str_replace(['.', ' '], '_', strtolower((string) $label)),
          'autocomplete' => 'off',
          'data-toggle' => $blocksToggle,
        ]],
        'getter' => static fn (EditorComponentInterface $component): bool => false !== ($component->getAccepts()['blocks'] ?? true),
        // Stored only when the container receives no blocks
        'setter' => static function (EditorComponentInterface $component, mixed $blocks): void {
          $accepts = $component->getAccepts();
          unset($accepts['blocks']);
          $component->setAccepts((bool) $blocks ? $accepts : ['blocks' => false] + $accepts);
        },
      ]))
      ->add(SelectField::create('acceptsCategories', self::categoryChoices($this->categories), [
        'label' => 'content_block.editor_component.fields.accepts_categories',
        'helper' => 'content_block.editor_component.helpers.accepts',
        'row_attr' => $shownWithBlocks,
        'form_options' => ['multiple' => true],
        'getter' => static fn (EditorComponentInterface $component): array => GroupType::names((array) ($component->getAccepts()['categories'] ?? [])),
        'setter' => static function (EditorComponentInterface $component, mixed $categories): void {
          $component->setAccepts(['categories' => GroupType::names(\is_array($categories) ? $categories : [])] + $component->getAccepts());
        },
      ]))
      ->add(SelectField::create('acceptsComponents', $componentKeynames, [
        'label' => 'content_block.editor_component.fields.accepts_components',
        'row_attr' => $shownWithBlocks,
        'form_options' => ['multiple' => true, 'choice_translation_domain' => false],
        'getter' => static fn (EditorComponentInterface $component): array => GroupType::names((array) ($component->getAccepts()['components'] ?? [])),
        'setter' => static function (EditorComponentInterface $component, mixed $keynames): void {
          $component->setAccepts(['components' => GroupType::names(\is_array($keynames) ? $keynames : [])] + $component->getAccepts());
        },
      ]))
      ->add(SwitchField::create('acceptsLayout', [
        'label' => 'content_block.editor_component.fields.accepts_layout',
        'row_attr' => $shownWithBlocks,
        'getter' => static fn (EditorComponentInterface $component): bool => (bool) ($component->getAccepts()['layout'] ?? true),
        'setter' => static function (EditorComponentInterface $component, mixed $layout): void {
          $component->setAccepts(['layout' => (bool) $layout] + $component->getAccepts());
        },
      ]))
      ->add(SwitchField::create('acceptsLibraries', [
        'label' => 'content_block.editor_component.fields.accepts_libraries',
        'row_attr' => $shownWithBlocks,
        'getter' => static fn (EditorComponentInterface $component): bool => (bool) ($component->getAccepts()['libraries'] ?? true),
        'setter' => static function (EditorComponentInterface $component, mixed $libraries): void {
          $component->setAccepts(['libraries' => (bool) $libraries] + $component->getAccepts());
        },
      ]));
  }

  /**
   * addFields
   * The tree of the fields, with the number of values of each field, the button "collapse all / expand all" at its
   * top; the variants of a field when the component has variants (as saved); the button "add a field" of the first
   * level and the aside of the field types (component editor-component-fields of assets/, on the fieldset).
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
    // The parent submitted of each field, and the errors of the tree found when it is rebuilt
    /** @var \WeakMap<EditorComponentTypeInterface, string> $parents */
    $parents = new \WeakMap();
    /** @var \ArrayObject<int, array{string, string}> $errors */
    $errors = new \ArrayObject();
    $mapper->addFieldset('fields', 'content_block.editor_component.fieldsets.fields')
      ->setAttr(['data-content-block-field-tree' => (string) self::FIELDS_DEPTH, 'data-content-block-collapse-all-scope' => ''])
      ->add(TemplateField::create('fieldCollapse', self::FIELD_COLLAPSE_TEMPLATE))
      ->add($this->fieldsCollection($valueCounts, $hasVariants, $componentKeynames, $parents, [
        'getter' => fn (EditorComponentInterface $component): array => $this->treeOrder($component->getRootFields()),
        'setter' => function (EditorComponentInterface $component, mixed $fields) use ($parents, $errors): void {
          $this->setTree($component, \is_iterable($fields) ? $fields : [], $parents, $errors);
        },
        'constraints' => [
          new Callback(static function (mixed $fields, ExecutionContextInterface $context) use ($errors): void {
            foreach ($errors as [$message, $keyname])
            {
              $context->buildViolation($message, ['%keyname%' => $keyname])->setTranslationDomain('austral')->addViolation();
            }
          }),
          new Callback(self::validateFields(...)),
          new Callback(self::validateSlots(...)),
          new Callback(self::validateJsonLdRoles(...)),
        ],
      ]))
      ->add(TemplateField::create('fieldAdd', self::FIELD_ADD_TEMPLATE))
      ->add(TemplateField::create('fieldTypes', self::FIELD_TYPES_TEMPLATE, [], [
        'families' => self::fieldTypeFamilies($this->fieldTypes->getNames()),
        'pictos' => self::FIELD_TYPE_PICTOS,
        'default_picto' => self::DEFAULT_FIELD_PICTO,
      ]));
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
   * The flat collection of the fields of the component: each entry has the form of its type (EditorComponentFieldType,
   * field_mapper); the buttons "add" and the prototypes of the types are rendered by the form theme of the bundle (not
   * by the collection of design-bundle: master_children).
   *
   * @param array<string, int>                             $valueCounts       number of values by field
   * @param bool                                           $hasVariants       the component has variants
   * @param array<string, string>                          $componentKeynames choices of the components accepted by a slot
   * @param \WeakMap<EditorComponentTypeInterface, string> $parents           the parent submitted of each field
   * @param array<string, mixed>                           $options
   *
   * @return CollectionEmbedField
   */
  private function fieldsCollection(array $valueCounts, bool $hasVariants, array $componentKeynames, \WeakMap $parents, array $options): CollectionEmbedField
  {
    $mappers = [];
    $fieldMapper = function (string $type) use (&$mappers, $hasVariants, $componentKeynames, $parents): FormMapper {
      return $mappers[$type] ??= $this->fieldMapper($type, $hasVariants, $componentKeynames, $parents);
    };

    return CollectionEmbedField::create('fields', $options + [
      'label' => false,
      'button' => 'content_block.editor_component.actions.add_field',
      'entry' => ['type' => EditorComponentFieldType::class],
      'allow' => ['add' => true, 'delete' => true],
      'master_children' => true,
      'sortable' => ['value' => 'position', 'editable' => true],
      'prototype' => ['name' => '__field__'],
      'container_class' => 'collection-editor-fields',
      'form_options' => [
        'by_reference' => false,
        'entry_options' => [
          'data_class' => $this->entityManager->getClassMetadata(EditorComponentTypeInterface::class)->getName(),
          'field_mapper' => $fieldMapper,
          'field_types' => $this->fieldTypes->getNames(),
          'type_pictos' => self::FIELD_TYPE_PICTOS,
          'default_picto' => self::DEFAULT_FIELD_PICTO,
          'value_counts' => $valueCounts,
        ],
      ],
    ]);
  }

  /**
   * fieldMapper
   * The form of a field of a type: its position and parent (hidden), its type (fixed, hidden), name, keyname,
   * required, the variants showing the field only when the component has variants (without the input, the variants of
   * the field are kept), the settings of its type only and, with seo-bundle, its role JSON-LD when its type can have
   * one (jsonLdRoleField()).
   *
   * @param string                                         $type
   * @param bool                                           $hasVariants
   * @param array<string, string>                          $componentKeynames
   * @param \WeakMap<EditorComponentTypeInterface, string> $parents
   *
   * @return FormMapper
   */
  private function fieldMapper(string $type, bool $hasVariants, array $componentKeynames, \WeakMap $parents): FormMapper
  {
    $class = $this->entityManager->getClassMetadata(EditorComponentTypeInterface::class)->getName();
    $mapper = new FormMapper('field', $class);
    $mapper->add($this->positionField())
      ->add($this->parentField($parents))
      ->add($this->typeField())
      ->add(TextField::create('fieldVariants', [
        'label' => 'content_block.editor_component.fields.field_variants',
        'helper' => 'content_block.editor_component.helpers.field_variants',
        'visible' => $hasVariants,
        'label_position' => 'default',
        'getter' => static fn (EditorComponentTypeInterface $field): string => implode(', ', array_map('strval', $field->getVariants())),
        'setter' => static function (EditorComponentTypeInterface $field, mixed $variants): void {
          $field->setVariants(Keyname::list($variants));
        },
      ]))
      ->addGroup('name_keyname')
        ->setAttr(['class' => 'group-editor-component'])
        ->add(TextField::create('name', [
          'required' => true,
          'label_position' => 'default',
          'label' => 'content_block.editor_component.fields.field_name',
          'helper' => 'content_block.editor_component.helpers.field_name',
          'constraints' => [new NotBlank(message: 'errors.required'), new Length(max: self::FIELD_NAME_MAX_LENGTH, maxMessage: 'errors.length.max')],
        ])->setSize(Group::SIZE_COL_7))
        ->add(TextField::create('keyname', [
          'required' => true,
          'label_position' => 'default',
          'label' => 'content_block.editor_component.fields.field_keyname',
          'helper' => 'content_block.editor_component.helpers.field_keyname',
          'constraints' => [new NotBlank(message: 'errors.required')],
        ]))
      ->end()
    ;
    $this->addNameTranslations($mapper, 'content_block.editor_component.fields.field_name_translated');
    $this->addOptionFields($mapper, $type);
    if (GroupType::getName() === $type)
    {
      $this->addGroupFields($mapper, $componentKeynames);
    }
    $jsonLdRole = $this->jsonLdRoleField($type);
    if (null !== $jsonLdRole)
    {
      $mapper->add($jsonLdRole);
    }
    $mapper->add(SwitchField::create('isRequired', ['label' => 'content_block.editor_component.fields.is_required', 'helper' => 'content_block.editor_component.helpers.is_required']));
    // Stored only when the label is hidden (FieldFormContext::labelShown())
    $mapper->add(SwitchField::create('optionHideLabel', $this->option(FieldFormContext::OPTION_HIDE_LABEL, 'content_block.editor_component.fields.hide_label', 'content_block.editor_component.helpers.hide_label', static fn (mixed $hidden): ?bool => $hidden ? true : null, static fn (mixed $hidden): bool => true === $hidden)));

    return $mapper;
  }

  /**
   * jsonLdRoleField
   * The role JSON-LD of a field (JsonLdRole: question or answer of a FAQ, objects listed by the page), offered with
   * seo-bundle only and to the types that can have a role; a role that the type cannot have is not saved. Without the
   * input (seo-bundle disabled), the role of the field is kept.
   *
   * @param string $type
   *
   * @return SelectField|null
   */
  private function jsonLdRoleField(string $type): ?SelectField
  {
    $choices = JsonLdRole::choices($type);
    if (!$this->jsonLd || [] === $choices)
    {
      return null;
    }

    return SelectField::create('jsonLdRole', $choices, [
      'label' => 'content_block.editor_component.fields.json_ld_role',
      'helper' => 'content_block.editor_component.helpers.json_ld_role',
      'placeholder' => 'content_block.editor_component.json_ld_roles.none',
      'required' => false,
      'label_position' => 'default',
      'auto_constraints' => false,
      'getter' => static fn (EditorComponentTypeInterface $field): ?string => JsonLdRole::forField($field->getJsonLdRole(), $type)?->value,
      'setter' => static function (EditorComponentTypeInterface $field, mixed $role) use ($type): void {
        $field->setJsonLdRole(JsonLdRole::forField($role, $type)?->value);
      },
    ]);
  }

  /**
   * typeField
   * The type of a field (hidden): chosen in the aside of the field types when the field is added (the prototype of
   * its type), fixed after (written for a new field only).
   *
   * @return SymfonyField
   */
  private function typeField(): SymfonyField
  {
    return SymfonyField::create(EditorComponentFieldType::TYPE, HiddenType::class, [
      'label' => false,
      'attr' => ['data-content-block-field-type' => ''],
      'constraints' => [
        new NotBlank(message: 'content_block.editor_component.errors.field_type'),
        new Choice(choices: $this->fieldTypes->getNames(), message: 'content_block.editor_component.errors.field_type'),
      ],
      'getter' => static fn (EditorComponentTypeInterface $field): ?string => $field->getType(),
      'setter' => static function (EditorComponentTypeInterface $field, mixed $type): void {
        if (null === $field->getType() && \is_string($type) && '' !== $type)
        {
          $field->setType($type);
        }
      },
    ]);
  }

  /**
   * parentField
   * The parent of a field (hidden): the id of a field, the key of a field added in the page, empty at the first level.
   * Written by the page; kept until the tree is rebuilt (setTree()).
   *
   * @param \WeakMap<EditorComponentTypeInterface, string> $parents
   *
   * @return SymfonyField
   */
  private function parentField(\WeakMap $parents): SymfonyField
  {
    return SymfonyField::create('parent', HiddenType::class, [
      'label' => false,
      'attr' => ['data-content-block-field-parent' => ''],
      'getter' => static fn (EditorComponentTypeInterface $field): string => $parents[$field] ?? (string) $field->getParent()?->getId(),
      'setter' => static function (EditorComponentTypeInterface $field, mixed $parent) use ($parents): void {
        $parents[$field] = \is_string($parent) ? $parent : '';
      },
    ]);
  }

  /**
   * addOptionFields
   * The options of a field type (EditorComponentType::options): only those of its type (OPTION_TYPES).
   *
   * @param FormMapper $mapper
   * @param string     $type
   *
   * @return void
   */
  private function addOptionFields(FormMapper $mapper, string $type): void
  {
    $prefix = 'content_block.editor_component.options.';
    $helper = 'content_block.editor_component.helpers.';
    /** @var array<string, \Closure(): Field|array<string, \Closure(): Field>> $fields */
    $fields = [
      // Checkboxes of the tags of the configuration (austral_content_block.title_tags), kept in its order
      'tags' => fn (): Field => ChoiceField::create('optionTags', array_combine($this->titleTags, $this->titleTags), $this->option('tags', $prefix.'tags', $helper.'tags', $this->parseTags(...), static fn (mixed $tags): array => \is_array($tags) ? array_values(array_map('strval', $tags)) : []) + [
        'multiple' => true,
        'form_options' => ['choice_translation_domain' => false],
      ]),
      // Languages of the code editor, kept in the order of Code::LANGUAGES
      'languages' => fn (): Field => SelectField::create('optionLanguages', $this->codeLanguages(), $this->option('languages', $prefix.'languages', $helper.'languages', static fn (mixed $languages): ?array => CodeType::languages($languages) ?: null, CodeType::languages(...)) + [
        'form_options' => ['multiple' => true],
      ]),
      'choices' => fn (): Field => TextareaField::create('optionChoices', TextareaField::HEIGHT_MIDDLE, $this->option('choices', $prefix.'choices', $helper.'choices', $this->parseChoices(...), self::formatChoices(...))),
      'multiple' => fn (): Field => SwitchField::create('optionMultiple', $this->option('multiple', $prefix.'multiple', $helper.'multiple', static fn (mixed $value): ?bool => $value ? true : null, static fn (mixed $value): bool => (bool) $value)),
      'expanded' => fn (): Field => SwitchField::create('optionExpanded', $this->option('expanded', $prefix.'expanded', $helper.'expanded', static fn (mixed $value): ?bool => $value ? true : null, static fn (mixed $value): bool => (bool) $value)),
      'minMax' => [
        'min' => fn (): Field => NumberField::create('optionMin', $this->option('min', $prefix.'min', $helper.'min', $this->parseNumber(...), $this->formatNumber(...))),
        'max' => fn (): Field => NumberField::create('optionMax', $this->option('max', $prefix.'max', $helper.'max', $this->parseNumber(...), $this->formatNumber(...))),
      ],
      'step' => fn (): Field => TextField::create('optionStep', $this->option('step', $prefix.'step', $helper.'step', $this->parseNumber(...), $this->formatNumber(...))),
      'ratio' => fn (): Field => TextField::create('optionRatio', $this->option('ratio', $prefix.'ratio', $helper.'ratio', Keyname::normalize(...), static fn (mixed $value): ?string => \is_string($value) ? $value : null)),
      'palette' => fn (): Field => TextField::create('optionPalette', $this->option('palette', $prefix.'palette', $helper.'palette', static fn (mixed $palette): ?array => [] === ($colors = ColorType::palette($palette)) ? null : $colors, static fn (mixed $palette): string => implode(', ', ColorType::palette($palette)))),
      'entityClass' => fn (): Field => SelectField::create('optionEntityClass', array_flip($this->targetChoices->objectTargets()), $this->option('entityClass', $prefix.'entity_class', $helper.'entity_class', static fn (mixed $class): ?string => \is_string($class) && '' !== $class ? $class : null, static fn (mixed $class): ?string => \is_string($class) ? $class : null) + [
        'placeholder' => 'content_block.editor_component.options.all_targets',
        'form_options' => ['choice_translation_domain' => false],
      ]),
    ];
    foreach ($fields as $option => $field)
    {
      if (is_array($field))
      {
        $group = $mapper->addGroup($option);
        foreach ($field as $subOption => $subField)
        {
          if (\in_array($type, self::OPTION_TYPES[$subOption], true))
          {
            $group->add($subField());
          }
        }
      }
      else
      {
        if (\in_array($type, self::OPTION_TYPES[$option], true))
        {
          $mapper->add($field());
        }
      }
    }
    // The labels of the choices in the other languages of the interface, after the choices
    if (\in_array($type, self::OPTION_TYPES['choices'], true))
    {
      foreach ($this->choicesTranslations() as $field)
      {
        $mapper->add($field);
      }
    }
  }

  /**
   * addGroupFields
   * The settings of a group: the layout of its children in the block editor, "can receive blocks" (a slot of a layout
   * block) and, shown when it is on (component editor-component-fields: data-content-block-slot-*), what the slot
   * accepts: categories, components, layout blocks, libraries (GroupType::OPTION_ACCEPTS).
   *
   * @param FormMapper            $mapper
   * @param array<string, string> $componentKeynames
   *
   * @return void
   */
  private function addGroupFields(FormMapper $mapper, array $componentKeynames): void
  {
    $prefix = 'content_block.editor_component.options.';
    $helper = 'content_block.editor_component.helpers.';
    $acceptsRow = ['data-content-block-slot-accepts' => ''];
    $mapper
      // Required: no empty choice (column by default)
      ->add(ChoiceField::create('optionDirection', [
        'content_block.editor_component.directions.col' => GroupType::DIRECTION_COL,
        'content_block.editor_component.directions.row' => GroupType::DIRECTION_ROW,
      ], array_replace($this->option(GroupType::OPTION_DIRECTION, $prefix.'direction', $helper.'direction', static fn (mixed $direction): ?string => GroupType::DIRECTION_ROW === $direction ? GroupType::DIRECTION_ROW : null, static fn (mixed $direction): string => GroupType::DIRECTION_ROW === $direction ? GroupType::DIRECTION_ROW : GroupType::DIRECTION_COL), ['required' => true])))
      ->add(SwitchField::create('optionSlot', $this->option(GroupType::OPTION_SLOT, $prefix.'slot', $helper.'slot', static fn (mixed $value): ?bool => $value ? true : null, static fn (mixed $value): bool => (bool) $value) + [
        'attr' => ['data-content-block-slot-switch' => ''],
      ]))
      ->add(SelectField::create('optionAcceptsCategories', self::categoryChoices($this->categories), $this->acceptsOption('categories', $prefix.'slot_categories', $helper.'slot_categories', static fn (mixed $names): array => GroupType::names($names), $acceptsRow) + [
        'form_options' => ['multiple' => true],
      ]))
      ->add(SelectField::create('optionAcceptsComponents', $componentKeynames, $this->acceptsOption('components', $prefix.'slot_components', $helper.'slot_components', static fn (mixed $names): array => GroupType::names($names), $acceptsRow) + [
        'form_options' => ['multiple' => true, 'choice_translation_domain' => false],
      ]))
      ->add(SwitchField::create('optionAcceptsLayout', $this->acceptsOption('layout', $prefix.'slot_layout', $helper.'slot_layout', static fn (mixed $value): bool => (bool) $value, $acceptsRow)))
      ->add(SwitchField::create('optionAcceptsLibraries', $this->acceptsOption('libraries', $prefix.'slot_libraries', $helper.'slot_libraries', static fn (mixed $value): bool => (bool) $value, $acceptsRow)));
  }

  /**
   * acceptsOption
   * The options of the input of a key of what a slot group accepts (GroupType::OPTION_ACCEPTS), read normalised by
   * GroupType::slotAccepts(); removed when the group is not a slot.
   *
   * @param string                $key     categories, components, layout or libraries
   * @param string                $label
   * @param string                $helper
   * @param callable              $parse   value of the input => value of the key
   * @param array<string, string> $rowAttr
   *
   * @return array<string, mixed>
   */
  private function acceptsOption(string $key, string $label, string $helper, callable $parse, array $rowAttr): array
  {
    return [
      'label' => $label,
      'helper' => $helper,
      'required' => false,
      'auto_constraints' => false,
      'row_attr' => $rowAttr,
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
   * The options of the input of an option of a field type, read and written in the options of the field.
   *
   * @param string      $option
   * @param string      $label
   * @param string|null $helper
   * @param callable    $parse         value of the input => value of the option (null: no option)
   * @param callable    $format        value of the option => value of the input
   * @param string      $labelPosition
   *
   * @return array<string, mixed>
   */
  private function option(string $option, string $label, ?string $helper, callable $parse, callable $format, string $labelPosition = 'external'): array
  {
    return [
      'label' => $label,
      'helper' => $helper,
      'required' => false,
      'label_position' => $labelPosition,
      'auto_constraints' => false,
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
   * addNameTranslations
   * The name of a component or of a field in the other languages of the interface (EditorTexts), in a group: one input
   * by language, its code before the value.
   *
   * @param FormMapper|Fieldset $node
   * @param string              $label
   *
   * @return void
   */
  private function addNameTranslations(FormMapper|Fieldset $node, string $label): void
  {
    if ([] === $this->texts->languages())
    {
      return;
    }
    $group = $node->addGroup('name_translations')->setDirection(Group::DIRECTION_ROW);
    foreach ($this->texts->languages() as $language)
    {
      $group->add(TextField::create("name_{$language}", $this->translatedOptions($label, $language) + [
        'getter' => static fn (EditorComponentInterface|EditorComponentTypeInterface $model): ?string => $model->getTranslations()[$language]['name'] ?? null,
        'setter' => static function (EditorComponentInterface|EditorComponentTypeInterface $model, mixed $name) use ($language): void {
          $model->setTranslations(EditorTexts::with($model->getTranslations(), $language, 'name', \is_scalar($name) ? (string) $name : null));
        },
      ]));
    }
  }

  /**
   * addDescriptionTranslations
   * The description of the component in the other languages of the interface (EditorTexts), in a group: one textarea
   * by language, its code before the value.
   *
   * @param Fieldset $fieldset
   *
   * @return void
   */
  private function addDescriptionTranslations(Fieldset $fieldset): void
  {
    if ([] === $this->texts->languages())
    {
      return;
    }
    $group = $fieldset->addGroup('description_translations')->setDirection(Group::DIRECTION_ROW);
    foreach ($this->texts->languages() as $language)
    {
      $group->add(TextareaField::create("description_{$language}", TextareaField::HEIGHT_MIDDLE, $this->translatedOptions('content_block.editor_component.fields.description_translated', $language) + [
        'constraints' => [$this->descriptionLength()],
        'getter' => static fn (EditorComponentInterface $component): ?string => $component->getTranslations()[$language]['description'] ?? null,
        'setter' => static function (EditorComponentInterface $component, mixed $description) use ($language): void {
          $component->setTranslations(EditorTexts::with($component->getTranslations(), $language, 'description', \is_scalar($description) ? (string) $description : null));
        },
      ]));
    }
  }

  /**
   * descriptionLength
   * The length of a description, in every language: at most EditorComponentInterface::DESCRIPTION_MAX_LENGTH.
   *
   * @return Length
   */
  private function descriptionLength(): Length
  {
    return new Length(max: EditorComponentInterface::DESCRIPTION_MAX_LENGTH, maxMessage: 'errors.length.max');
  }

  /**
   * choicesTranslations
   * The labels of the choices of a field "choice" in the other languages of the interface: one textarea by language,
   * "value: Label" by line (the values of the field), its code before the value.
   *
   * @return array<string, Field>
   */
  private function choicesTranslations(): array
  {
    $fields = [];
    foreach ($this->texts->languages() as $language)
    {
      // The label above the textarea, as the choices
      $fields[$language] = TextareaField::create("optionChoices_{$language}", TextareaField::HEIGHT_MIDDLE, ['label_position' => 'external'] + $this->translatedOptions('content_block.editor_component.options.choices_translated', $language) + [
        'helper' => 'content_block.editor_component.helpers.choices_translated',
        'getter' => fn (EditorComponentTypeInterface $field): string => self::formatChoices($field->getTranslations()[$language]['choices'] ?? []),
        'setter' => function (EditorComponentTypeInterface $field, mixed $text) use ($language): void {
          $values = array_map('strval', array_keys((array) $field->getOption('choices', [])));
          $labels = array_intersect_key($this->parseChoices($text) ?? [], array_flip($values));
          // A line without label ("value") is not a translation
          $labels = array_filter($labels, static fn (string $label, string|int $value): bool => $label !== (string) $value, \ARRAY_FILTER_USE_BOTH);
          $field->setTranslations(EditorTexts::with($field->getTranslations(), $language, 'choices', $labels));
        },
      ]);
    }

    return $fields;
  }

  /**
   * translatedOptions
   * The options of an input of a text in another language of the interface: not required, its code before the value.
   *
   * @param string $label
   * @param string $language
   *
   * @return array<string, mixed>
   */
  private function translatedOptions(string $label, string $language): array
  {
    return [
      'label' => $label,
      'required' => false,
      'label_position' => 'default',
      'auto_constraints' => false,
      'before' => strtoupper($language),
      'before_background' => true,
    ];
  }

  /**
   * parseTags
   * The tags checked of a field "title", in the order of austral_content_block.title_tags (the first one is the tag by
   * default); none checked: the default tags of the field type (TitleType::DEFAULT_TAGS).
   *
   * @param mixed $tags
   *
   * @return list<string>|null
   */
  private function parseTags(mixed $tags): ?array
  {
    $checked = \is_array($tags) ? array_map('strval', $tags) : [];
    $tags = array_values(array_intersect($this->titleTags, $checked));

    return [] === $tags ? null : $tags;
  }

  /**
   * codeLanguages
   * The languages of the code editor: translation key of their name => language.
   *
   * @return array<string, string>
   */
  private function codeLanguages(): array
  {
    return array_combine(array_map(static fn (string $language): string => 'content_block.code_languages.'.$language, Code::LANGUAGES), Code::LANGUAGES);
  }

  /**
   * parseChoices
   * The choices of a field "choice" written one by line, "value: Label" (or "value").
   *
   * @param mixed $text
   *
   * @return array<string, string>|null
   */
  private function parseChoices(mixed $text): ?array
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
   * Choices as the input writes them: "value: label" (or "value" when the label is the value), one by line.
   *
   * @param mixed $choices
   *
   * @return string
   */
  public static function formatChoices(mixed $choices): string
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
  private function parseNumber(mixed $text): int|float|null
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
  private function formatNumber(mixed $number): ?string
  {
    return \is_int($number) || \is_float($number) ? (string) $number : null;
  }

  /**
   * treeOrder
   * The fields of a level and the fields below them, each one before its children, by position (the order of the flat
   * collection).
   *
   * @param array<int, EditorComponentTypeInterface> $fields
   *
   * @return list<EditorComponentTypeInterface>
   */
  private function treeOrder(array $fields): array
  {
    usort($fields, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());
    $ordered = [];
    foreach ($fields as $field)
    {
      $ordered[] = $field;
      array_push($ordered, ...$this->treeOrder($field->getChildren()->toArray()));
    }

    return $ordered;
  }

  /**
   * setTree
   * The tree of the fields rebuilt from the flat collection submitted (by its keys): the parent of each field (its
   * reference: the id of a field or the key of a field added in the page) and its position among its siblings. A
   * parent must be a group or a list of the collection, without cycle, within FIELDS_DEPTH: else the field stays at the
   * first level and the error is reported ($errors, validated with the collection). The fields not submitted are
   * removed (their values and children with them, orphanRemoval / cascade).
   *
   * @param EditorComponentInterface                       $component
   * @param iterable<mixed>                                $fields
   * @param \WeakMap<EditorComponentTypeInterface, string> $parents
   * @param \ArrayObject<int, array{string, string}>       $errors
   *
   * @return void
   */
  private function setTree(EditorComponentInterface $component, iterable $fields, \WeakMap $parents, \ArrayObject $errors): void
  {
    $submitted = [];
    $byReference = [];
    foreach ($fields as $key => $field)
    {
      if ($field instanceof EditorComponentTypeInterface)
      {
        $submitted[spl_object_id($field)] = $field;
        $byReference[(string) $key] = $field;
        $byReference[$field->getId()] = $field;
      }
    }
    $parentOf = [];
    foreach ($submitted as $id => $field)
    {
      $reference = $parents[$field] ?? '';
      $parent = '' === $reference ? null : ($byReference[$reference] ?? null);
      if ('' !== $reference && (null === $parent || !\in_array($parent->getType(), [GroupType::getName(), ListType::getName()], true)))
      {
        $errors[] = ['content_block.editor_component.errors.field_parent', (string) $field->getKeyname()];
        $parent = null;
      }
      $parentOf[$id] = $parent;
    }
    foreach ($submitted as $id => $field)
    {
      $depth = 1;
      $seen = [$id => true];
      for ($parent = $parentOf[$id]; null !== $parent; $parent = $parentOf[spl_object_id($parent)])
      {
        if (isset($seen[spl_object_id($parent)]))
        {
          $errors[] = ['content_block.editor_component.errors.field_parent', (string) $field->getKeyname()];
          $parentOf[$id] = null;
          break;
        }
        $seen[spl_object_id($parent)] = true;
        ++$depth;
      }
      if ($depth > self::FIELDS_DEPTH)
      {
        $errors[] = ['content_block.editor_component.errors.field_depth', (string) $field->getKeyname()];
      }
    }
    foreach ($component->getFields()->toArray() as $field)
    {
      if (!isset($submitted[spl_object_id($field)]))
      {
        $field->getParent()?->removeChild($field);
        $component->removeField($field);
      }
    }
    // Stable: the fields keep their order of the page among their siblings
    uasort($submitted, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());
    $positions = [];
    foreach ($submitted as $id => $field)
    {
      $parent = $parentOf[$id];
      if ($field->getParent() !== $parent)
      {
        $field->getParent()?->removeChild($field);
      }
      $component->addField($field);
      if (null !== $parent)
      {
        $parent->addChild($field);
      }
      else
      {
        $field->setParent(null);
      }
      $level = null === $parent ? 0 : spl_object_id($parent);
      $positions[$level] = ($positions[$level] ?? -1) + 1;
      $field->setPosition($positions[$level]);
    }
  }

  /**
   * validateFields
   * The keynames of the fields (the flat collection, its tree rebuilt) are valid and unique among their siblings.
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
      $level = null === $field->getParent() ? 0 : spl_object_id($field->getParent());
      if (1 !== preg_match(self::FIELD_KEYNAME_PATTERN, $keyname))
      {
        $context->addViolation('content_block.editor_component.errors.field_keyname', ['%keyname%' => $keyname]);
      }
      elseif (isset($keynames[$level][$keyname]))
      {
        $context->addViolation('content_block.editor_component.errors.field_keyname_unique', ['%keyname%' => $keyname]);
      }
      $keynames[$level][$keyname] = true;
    }
  }

  /**
   * validateSlots
   * The groups that can receive blocks (slots of a layout block): their keynames are unique in the component (the
   * blocks of a slot are placed by its keyname, Component::slot) and none is in a list (a list repeats its rows). The
   * messages are translated in the domain of the bundle.
   *
   * @param mixed                     $fields  the fields (the flat collection, its tree rebuilt)
   * @param ExecutionContextInterface $context
   *
   * @return void
   */
  public static function validateSlots(mixed $fields, ExecutionContextInterface $context): void
  {
    $keynames = [];
    foreach (\is_iterable($fields) ? $fields : [] as $field)
    {
      if (!$field instanceof EditorComponentTypeInterface || !GroupType::isSlot($field))
      {
        continue;
      }
      $keyname = (string) $field->getKeyname();
      $inList = false;
      for ($parent = $field->getParent(); null !== $parent && !$inList; $parent = $parent->getParent())
      {
        $inList = ListType::getName() === $parent->getType();
      }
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
  }

  /**
   * validateJsonLdRoles
   * The roles of FAQ of the fields (the flat collection, its tree rebuilt): a level of fields (the first level of the
   * block, the fields of a list or a group) has one question and one answer, or none. The messages are translated in
   * the domain of the bundle.
   *
   * @param mixed                     $fields
   * @param ExecutionContextInterface $context
   *
   * @return void
   */
  public static function validateJsonLdRoles(mixed $fields, ExecutionContextInterface $context): void
  {
    /** @var array<int, array{question: int, answer: int, keyname: string}> $levels */
    $levels = [];
    foreach (\is_iterable($fields) ? $fields : [] as $field)
    {
      if (!$field instanceof EditorComponentTypeInterface)
      {
        continue;
      }
      $role = JsonLdRole::forField($field->getJsonLdRole(), $field->getType());
      if (JsonLdRole::FaqQuestion !== $role && JsonLdRole::FaqAnswer !== $role)
      {
        continue;
      }
      $level = null === $field->getParent() ? 0 : spl_object_id($field->getParent());
      $levels[$level] ??= ['question' => 0, 'answer' => 0, 'keyname' => (string) $field->getKeyname()];
      ++$levels[$level][JsonLdRole::FaqQuestion === $role ? 'question' : 'answer'];
    }
    foreach ($levels as $level)
    {
      if (1 !== $level['question'] || 1 !== $level['answer'])
      {
        $context->buildViolation('content_block.editor_component.errors.json_ld_faq', ['%keyname%' => $level['keyname']])->setTranslationDomain('austral')->addViolation();
      }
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
  private function collection(string $name, FormMapper $entry, string $button, array $options): CollectionEmbedField
  {
    return CollectionEmbedField::create($name, $options + [
      'button' => $button,
      'entry' => ['mapper' => $entry],
      'allow' => ['add' => true, 'delete' => true],
      'sortable' => ['value' => 'position', 'editable' => true],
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
  private function positionField(): SymfonyField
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
  private function variantMapper(): FormMapper
  {
    $formMapper = new FormMapper('variant', VariantModel::class);
    $formMapper->add($this->positionField())
      ->addGroup('content_block.editor_component.fields.variant')
        ->add(TextField::create('keyname', ['label_position' => 'default', 'required' => true, 'constraints' => [new Regex(pattern: Keyname::PATTERN, message: 'content_block.editor_component.errors.variant_keyname')]]))
        ->add(TextField::create('label', ['label' => 'content_block.editor_component.fields.label', 'label_position' => 'default']))
        ->add(SwitchField::create('default', ['label' => 'content_block.editor_component.fields.default_variant', 'label_position' => 'default']))
      ->end();
    // The label in the other languages of the interface
    if ([] !== $this->texts->languages())
    {
      $group = $formMapper->addGroup('label_translations')->setDirection(Group::DIRECTION_ROW);
      foreach ($this->texts->languages() as $language)
      {
        $group->add(TextField::create("label_{$language}", $this->translatedOptions('content_block.editor_component.fields.label_translated', $language) + [
          'getter' => static fn (VariantModel $variant): ?string => $variant->labels[$language] ?? null,
          'setter' => static function (VariantModel $variant, mixed $label) use ($language): void {
            $variant->labels[$language] = \is_scalar($label) ? trim((string) $label) : '';
          },
        ]));
      }
    }

    return $formMapper;
  }
}
