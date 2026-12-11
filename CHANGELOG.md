# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

Rewrite of the bundle for Austral 4.0, in steps. This version: entities, database schema, configuration, Doctrine listener, bridge of domain-bundle, the rendering engine (Twig functions, field types, value objects, data providers, styles, placement rules, internal links), the cache of the blocks and the administration. The 3.1 data is upgraded by `austral/upgrade-bundle`. See [UPGRADE-4.0](UPGRADE-4.0.md).

### Added

- `Entity\Interfaces\ComponentsInterface`: the capability of an entity that carries blocks (moved from entity-bundle), with `DEFAULT_AREA` (`master`), `DEFAULT_CHANNEL` (`web`) and `getContentBlockChannel()`: the render channel of the entity. `EntityComponentsTrait` implements it (channel `web`).
- Entities `Navigation` and `NavigationTranslate` (interfaces, repositories, skeletons, tables `austral_content_block_navigation` and `austral_content_block_navigation_translate`): the navigation menus, translated and by domain like the libraries.
- `Component`: `parent` and `children` (a container or a layout block and its blocks), `slot`, `area`, `variant`, `styles` (JSON), `anchor`, `cssClass`, `isEnabled`; `getStyle($axis, $breakpoint, $breakpoints)` (mobile first, falls back to the base value) and `setStyle($axis, $value, $breakpoint)`; `isLibraryBlock()`, `getRootValues()`, `addChild($child, $slot)`. Index `austral_content_block_component_owner` on `(object_classname, object_id, area)`.
- `ComponentValue`: `parent` and `children` (the values of a `list` or a `group`), `row` (column `row_index`), `data` (JSON) with `getDataValue()` and `setDataValue()`, `getRows()`, `getImageReelname()`, `getImageAlt()`, `getFileReelname()` and their setters.
- `EditorComponent`: `templates` (one template by channel: `getTemplate()`, `setTemplate()`, `hasTemplate()`), `variants` and `getDefaultVariant()`, `styleAxes`, `slots` and `isLayout()`, `accepts`, `restrictions` (JSON), `dataProvider`, `renderCache`; `getFields()`, `getRootFields()`, `addField()`, `removeField()`; constants `DEFAULT_CONTAINER_KEYNAME` (`default`) and `DEFAULT_CONTAINER_TEMPLATE`.
- `EditorComponentType`: `name`, `options`, `variants` and `isVisibleInVariant()`, `isRequired`; `parent` is an association (foreign key `ON DELETE CASCADE`).
- `Library`: `renderCache`; unique constraint `austral_content_block_library_keyname` on `(keyname, domain_id)`.
- Configuration keys `entities`, `channels` (format `html` or `json`), `template_root`, `breakpoints`, `style_axes`, `layout_max_depth`, `cache.enabled` and `embed.allowed_hosts`, exposed as parameters `austral_content_block.*` and `austral.entity.content_block.<name>.class`. The default channels, breakpoints and style axes are merged with the ones of the project; an enabled style axis without values is refused.
- `Entity\ContentBlockEntities`: the names, interfaces and default classes of the nine entities.
- `Listener\DoctrineListener`: deletes the blocks of a deleted entity with blocks; refuses to delete a used `EditorComponent` or `Library`.
- `Exception\ContentBlockInUseException` (abstract, translatable: `getName()`, `getCount()`, `getMessageKey()`), `EditorComponentInUseException`, `LibraryInUseException`.
- `ComponentRepository::countByEditorComponent()`, `countByLibrary()` and `deleteByOwner()`.
- `Entity\Traits\EntityDomainTrait` (column `domain_id`, `FilterByDomainInterface` of contracts) and `Bridge\Domain\DomainFilterListener`: libraries and navigations filtered by domain when domain-bundle is enabled (`config/bridge/domain.yaml`).
- Translations (en, fr) `content_block.default_container.name`, `content_block.channels.*`, `content_block.breakpoints.*`, `content_block.style_axes.*`, `content_block.errors.*`.
- `config/austral_entity_file.yaml`: the upload rule `editor_component`, merged by entity-file-bundle.
- Skeleton of the nine entities in `src/Skeleton/Entity/`.
- Twig functions `austral_content_block(object, area = 'master', options = {})`, `austral_library(keyname, options = {})`, `austral_navigation(keyname, options = {})` (options `channel`, `locale`, `extra`), `austral_content_block_image_url()`, `austral_content_block_object()`, `austral_content_block_objects()`, and the filter `austral_content_block_wysiwyg` (`Twig\ContentBlockExtension`, `Twig\ContentBlockRuntime`).
- `Render\ContentBlockRenderer` (public alias `austral.content_block.renderer`): renders an area of an owner, a library or a navigation on a channel; format `html` with the templates of the components, format `json` (the tree serialised, with the data of the data providers and the wysiwyg texts cleaned). `renderBlock()` and `renderTree()` are separate from the loading, so that the cache wraps them. `Render\RenderContext` (channel, format, locale, owner, request, extra, debug) and `RenderContextFactory`; `Exception\UnknownChannelException` for a channel that is not configured.
- `Render\TemplateResolver`: the template of a component for a channel, relative to `template_root` or `@Namespace/…` when the namespace is in `template_namespaces`; refuses `..`, `\`, `:`, control characters, absolute paths and extensions other than `.twig` (`Exception\InvalidTemplateException`); wrappers `<name>/<name>.<channel>.html.twig` then `<name>/<name>.html.twig`.
- Templates `area/area.html.twig`, `slot/slot.html.twig`, `library/library.html.twig`, `navigation/navigation.html.twig` (`<nav>` with `aria-label`), `fallback/fallback.html.twig` (an HTML comment with `kernel.debug` only) and `container/default.html.twig` (the default container of the upgrade from 3.1), overridable in `templates/bundles/AustralContentBlockBundle/`.
- `Owner\OwnerResolver`: the owner of a render, for a classic entity, a translation, or a master and its translations (the object passed first, its current or referent translation when the master has no block in the area).
- `Loader\ComponentLoader` (public alias `austral.content_block.loader`): the trees of N owners in two queries (three more by level of libraries placed in the blocks), disabled blocks skipped unless asked, libraries placed in themselves ignored. `Loader\LibraryLoader` (public alias `austral.content_block.library_loader`): a library or a navigation by keyname, on demand, by domain then translation. `Domain\DomainProviderInterface`, `Domain\NoDomainProvider` and `Bridge\Domain\DomainProvider` (current domain, then for all domains, then none).
- `ComponentRepository::findForOwners()`, `ComponentValueRepository::findForComponents()`, `LibraryRepository` and `NavigationRepository::findByKeynameWithTranslates()`, `LibraryRepository::loadTranslates()`.
- `Tree\TreeBuilder`, `Tree\ContentBlockTree` and `Tree\Block`: the immutable and serialisable tree of the blocks (no entity), with `Block::style()`, `getClass()`, `isDynamic()` and `isRenderCacheable()`.
- `Field\FieldTypeInterface` (`getName()`, `isDynamic()`, `hasValue()`, `configureOptions()`, `resolve()`, `normalize()`), `Field\AbstractFieldType`, `Field\FieldContext`, `Field\FieldTypeRegistry` (tag `austral_content_block.field_type`, autoconfigured), `Exception\UnknownFieldTypeException`, `Exception\InvalidFieldValueException`; the field types `title`, `text`, `textarea`, `wysiwyg`, `email`, `phone`, `url`, `number`, `date`, `time`, `datetime`, `period`, `color`, `choice`, `switch`, `image`, `file`, `video`, `embed`, `object`, `objects`, `button`, `address`, `list`, `group`, `separate`, and `graphicItem` with graphic-items-bundle (`src/Bridge/GraphicItems/`, `config/bridge/graphic_items.yaml`).
- Value objects `Value\Title`, `RichText`, `Link`, `Image`, `File`, `Video`, `Embed`, `Address`, `Period`, `ObjectRef`, `Color`, `Choice`, and `Bridge\GraphicItems\GraphicItem`.
- `DataProvider\DataProviderInterface` (`getName()`, `provide(Block, RenderContext)`) and `DataProviderRegistry` (tag `austral_content_block.data_provider`, autoconfigured): the data of a dynamic block at each render; an unknown data provider gives `[]` and a warning.
- `Attribute\ContentBlockTarget` (`label`, `object`, `link`, `orderBy`, `orderType`, `repositoryMethod`, `enabledProperty`), read by `Listener\EntityMappingListener` into `Mapping\ContentBlockTargetMapping`; `Target\Target`, `Target\ContentBlockTargets`, `Target\TargetProviderInterface`, `Target\MappingTargetProvider`: the entities that the blocks can load or link to, closed by default.
- `Link\LinkFactory`, `Link\LinkSigner` (HMAC-SHA256 with `kernel.secret`) and `Link\LinkPlaceholderResolver`: internal links as signed placeholders `#INTERNAL_LINK_<Class>:<id>_<signature>#`, replaced in the final HTML or JSON through `Austral\Contracts\Link\LinkResolverInterface`; the links of a navigation resolved in the tree, with `isCurrent`.
- `Object\ObjectResolver`: the entities of the fields `object` and `objects`, only enabled targets with `object: true`.
- `Media\ImageUrlGenerator` (URLs of the sizes of an image, entity-file-bundle), `Video\VideoUrlParser` (YouTube, Vimeo, HLS, file, without network), `Video\OEmbedResolver` (title and thumbnail when a value is saved, fixed endpoints, no private network, no redirection), `Embed\EmbedUrlValidator`, `Html\WysiwygSanitizer` (symfony/html-sanitizer).
- `Style\StyleResolver`: style values and CSS classes, mobile first (`align-center align-lg-left`), unknown axes kept.
- `Placement\PlacementRules`, `ParentContext` and `PlacementDecision`: what can go where (for the admin), with translated reasons.
- `EditorComponent::setTemplate($channel, true)`: a channel of format json without template.
- Configuration keys `template_namespaces` (default `[AustralContentBlock]`) and `wysiwyg.sanitizer` (default `null`: the rule `html` of entity-bundle).
- `DoctrineListener`: deleting a master deletes the blocks of its translations, also when the database deletes the translations.
- Requirements `ext-filter`, `psr/log`, `symfony/html-sanitizer`, `symfony/http-client`, `symfony/http-foundation`, `symfony/options-resolver`, `symfony/twig-bundle`, `twig/twig`…; suggests austral/graphic-items-bundle and austral/seo-bundle.
- Cache of the blocks on austral/cache-bundle (`src/Cache/`, `config/cache.yaml`, loaded when `AustralCacheBundle` is registered; used when `austral_cache.enabled` and `austral_content_block.cache.enabled` are both true and `RenderCache::disable()` was not called): `Cache\ContentBlockCache` (public alias `austral.content_block.cache`), `ContentBlockCacheInterface`, `NoContentBlockCache`. Level 1: the tree of an area of an owner and the library or navigation of a keyname (a missing keyname too), by language and context of cache-bundle. Level 2: the HTML of the blocks whose `isRenderCacheable()` is true, by channel, language and context, rendered with a context without owner nor request (`RenderContext::forRenderCache()`). Never cached: data providers, current link of a navigation, blocks under a navigation, resolution of the internal links, level 2 of a render with `extra` values.
- `Cache\ContentBlockCacheTags` and `Cache\ContentBlockCacheListener` (Doctrine `onFlush` / `postFlush`): invalidation by the tags `austral.content_block.owner.*`, `editor_component.*`, `library.*` and `keyname.*` (old and new keyname), the entity tags of cache-bundle for the objects of the fields `object` / `objects`, and the entity tag of the master of a saved translation.
- `ContentBlockCache::clear()` (every entry of the bundle) and `onRebuild()` (event `austral.cache.rebuild` of `austral:cache:rebuild`).
- `Cache\TreeSerializer`: trees stored with `serialize()`, read with `unserialize()` limited to the value classes (never `true`); a tree with another class is not cached (notice). The format and the keys contain a fingerprint of `kernel.secret`: a rotation of the secret is a cache miss.
- Tag `austral_content_block.value_class` (attribute `class`) and `DependencyInjection\Compiler\ValueClassesPass`: the value classes of the application allowed in the cached trees (parameter `austral_content_block.cache.value_classes`); a class that is not final, defines `__wakeup()`, `__unserialize()` or `__destruct()`, or implements `Serializable` stops the build of the container.
- Render option `cache` (`false`: no cache, for a preview); `RenderContext::withCache()`, `forRenderCache()`; `RenderContextFactory::create(…, $cache)`.
- In the template of a block cached at level 2, `austral_content_block()`, `austral_library()` and `austral_navigation()` render `''` and log a warning.
- `Tree\Block`: owner key and library id of a block, for the tags.
- Requirements `austral/cache-bundle` and `symfony/cache-contracts`.
- Administration (`src/Bridge/Admin/`, `config/bridge/admin.yaml`, loaded when `AustralAdminBundle` is registered): modules `navigation`, `content-block` with `content-block/editor` (`EditorComponentAdmin`), `content-block/library` (`LibraryAdmin`) and the page module `content-block/cache` (`ContentBlockCacheAdmin`), and the page module `content-block-preview` (`ContentBlockPreviewAdmin`), added by `prepend()` (`src/Bridge/Admin/austral_admin.yaml`); public entity managers `austral.entity_manager.content_block.editor_component`, `.library`, `.navigation`.
- `Bridge\Admin\Form\ContentBlockField::create($area, ['owner' => 'auto'|'object'|'translation'])`: the editor of the blocks of one area in the form of an owner, saved with it (`AdminEvents::FORM_SAVE_BEFORE`, `Listener\EditorSaveListener`, `Editor\EditorSaver`) and checked server-side (`Editor\EditorValidator`: placement rules for the blocks added or moved, anchor, CSS class, required values). Form types `ContentBlockEditorType`, `ContentBlockBlockType`, `ContentBlockRowsType`, `ContentBlockRowType`, `ContentBlockStylesType`, `StyleAxesType`, `ContentBlockObjectsType`; form theme `@AustralContentBlock/admin/form/content-block-editor.html.twig` added to `twig.form_themes`.
- Editor: collapsed blocks with a summary; panel "Add a container / a block" filtered by the placement rules, by category, with a search, click or drag and drop, insertion buttons between the blocks; toolbar (move, duplicate, enable, settings, preview, delete); settings panel (style axes with "different on <breakpoint>", anchor, CSS class, state); variants; slots as drop zones; keyboard moves crossing to the neighbour containers and slots, announced in a live region; duplication copies the files at every depth.
- Preview of a saved block (`content-block-preview`): rendered with its disabled blocks and without cache, in a sandboxed frame with its own Content-Security-Policy; needs the role of the module and the right to edit the owner. Twig function `austral_content_block_preview_url()`.
- Form of the `EditorComponent`: templates by channel, variants, style axes with one default value, slots, accepts, restrictions, data provider, render cache (with the rule of the cacheable templates), tree of the fields with the number of their values; "used by" (`Usage\UsageFinder`); deletion of a used component or library refused with a translated message (`Listener\InUseExceptionListener`).
- Button "Clear the cache of the blocks" on the list of the components (POST + CSRF), when the cache is enabled.
- `Bridge\Admin\FieldForm\FieldFormBuilderInterface` (`supports()`, `build(FormMapper, FieldFormContext)`; tag `austral_content_block.field_form_builder`, autoconfigured, by priority: the application 0, the bundle -100), `FieldFormBuilderRegistry`, `FieldFormContext`, `TargetChoices`, and the builders of the field types of the bundle; the tool of the internal links of a wysiwyg field; with graphic-items-bundle, `GraphicItemFieldFormBuilder` and `GraphicItemLinkFieldFormBuilder` (`config/bridge/admin_graphic_items.yaml`).
- `WysiwygType::normalize()` cleans the HTML with the sanitizer of the bundle when the value is saved.
- Assets of the editor (`assets/admin.js`, `assets/components/content-block-editor/`) and `encore.mjs`, detected by admin-bundle; no compiled build in the package.
- Translations (en, fr) of the administration.

### Changed

- **BREAKING** Requires PHP 8.4, Symfony 7.4, Doctrine ORM 3, austral/entity-bundle, austral/entity-file-bundle and austral/entity-translate-bundle 4.
- **BREAKING** Requires austral/admin-bundle, austral/design-bundle, austral/form-bundle, austral/list-bundle and austral/filter-bundle 4, symfony/form, symfony/security-core and symfony/validator (the administration).
- **BREAKING** The editor of the blocks is no longer added automatically to the form of an owner (`Listener\FormListener` of 3.1): the Admin of the owner adds `ContentBlockField::create('<area>')` in its `configureFormMapper()`, one by area.
- **BREAKING** Modules of the admin: `navigation` (it edits the `Navigation` entity, no longer the libraries with `isNavigationMenu`), `content-block/editor`, `content-block/library`, `content-block/cache`, `content-block-preview`; their roles follow their paths (`austral:admin:roles`).
- **BREAKING** A field type of the application needs a `FieldFormBuilderInterface` for its admin form; without one, its value is edited as a text.
- **BREAKING** `ComponentValue::content` is no longer cleaned by the HTML sanitizer of entity-bundle for every type (`#[AustralEntitySanitize('html')]` of 3.1): only a `wysiwyg` value is cleaned (when saved and at render); the other values are stored as typed and escaped by Twig.
- **BREAKING** `ComponentsInterface` moved from `Austral\EntityBundle\Entity\Interfaces\` to `Austral\ContentBlockBundle\Entity\Interfaces\`, with a new API: `getComponentsByArea()`, `getComponentsAreas()`, `addComponent()`, `removeComponent()`, `getContentBlockChannel()`; `setComponentsUpdated()` takes a `\DateTimeInterface`; `getComponentsTemplate()`, `getComponentsTemplateByTypes()`, `getComponentsTemplateByContainerName()`, `setComponentsTemplate()` and `setComponentsTemplateByTypes()` are removed.
- **BREAKING** `Component`: `objectContainerName` is renamed `area` (column `area`, `master` by default); `containerId` (`"<id>"` or `"<id>_<column>"`) is replaced by `parent` (foreign key `parent_id`) and `slot`; `themeId`, `optionId`, `sizeId` and `layoutId` are replaced by `styles` and `variant`.
- **BREAKING** `ComponentValue`: the entity `ComponentValues` is removed, `parent` is a `ComponentValue` and `row` gives its row; `component` is set on every value, children included (`component_id` NOT NULL); `options` is renamed `data`, its keys `reelname` and `alt` are renamed `imageReelname` and `imageAlt` (`fileReelname` unchanged); `getImageFilenameRewrite()` and `getFileFilenameRewrite()` are replaced by `getImageReelname()` and `getFileReelname()`. The row index column is `row_index` (`row` is a reserved word in MySQL).
- **BREAKING** `ComponentValue::getLinkType()` returns the stored value. In 3.1 it returned `internal` for `interne`, `external` for `externe`, and `null` for an unknown value; the upgrade converts the stored French types.
- **BREAKING** `EditorComponent`: `templatePath` is replaced by `templates` (one template by channel); `themes`, `options`, `sizes` and `layouts` (serialized PHP objects) are replaced by `styleAxes` and `variants` (JSON); `layoutViewChoice` is replaced by `variants`; `restrictions` is a JSON list of `{value, condition, area}`; `getEditorComponentTypes()` is replaced by `getFields()`.
- **BREAKING** `EditorComponentType`: `entitled` is renamed `name`; `parameters` is replaced by `options`, `variants` and `isRequired`; `cssClass`, `blockDirection` and `canHasLink` are keys of `options`.
- **BREAKING** Field types: `movie` is renamed `video`; a `textarea` with the parameter `isWysiwyg` is the type `wysiwyg`.
- **BREAKING** Styles: the Themes, Options, Sizes and Layouts of a component are replaced by style axes (catalogue `austral_content_block.style_axes`, axes and one default value by `EditorComponent`, values in `Component::styles`) and content variants (the Layouts shown as tabs).
- **BREAKING** Navigation menus: a `Library` with `isNavigationMenu` is a `Navigation` (its translations `NavigationTranslate`, its blocks attached to them); the restriction `LibraryNavigation:all` is `Navigation:all`.
- **BREAKING** Deletion: an `EditorComponent` used by blocks is not deleted (`EditorComponentInUseException`, foreign key `editor_component_id` `ON DELETE RESTRICT`, `CASCADE` in 3.1, which deleted every block of the component); a `Library` placed as a block is not deleted (`LibraryInUseException`, `library_id` `ON DELETE RESTRICT`, `CASCADE` in 3.1); the blocks of a deleted entity with blocks are deleted; the values of a deleted field are deleted (`editor_component_type_id` `ON DELETE CASCADE`, unchanged).
- **BREAKING** The keyname of a `Library` and of a `Navigation` is unique by domain (unique constraints on `(keyname, domain_id)`).
- **BREAKING** Libraries and navigations by domain: `EntityDomainTrait` and the bridge of domain-bundle replace the `DomainFilter` annotation and `FilterByDomainTrait` of http-bundle 3.1.
- **BREAKING** The parameters `austral.entity.<name>.class` are renamed `austral.entity.content_block.<name>.class`; the parameter `austral_content_block` (the whole configuration) is replaced by one parameter by key.
- **BREAKING** Services are defined explicitly (no autowiring, no autoconfiguration), their ids are the class names and they are private. Public: `austral.content_block.renderer`, `austral.content_block.loader`, `austral.content_block.library_loader`, `austral.content_block.cache`, and the entity managers of the admin modules `austral.entity_manager.content_block.*`.
- **BREAKING** Rendering: the templates of the blocks receive value objects (`values`, `data`, `classes`, `styles`, `anchor`, `content`, `slots`, `channel`, `context`) instead of the arrays `componentsTemplate` of 3.1 (`component.values`, `component.vars`, `templatePath`…); the blocks are rendered by the bundle with `austral_content_block()`, the templates of the project only render one block.
- **BREAKING** A wysiwyg value is a `RichText`: it is printed with the filter `|austral_content_block_wysiwyg` (cleaned by the HTML sanitizer), it cannot be printed with `|raw`.
- **BREAKING** The data of a dynamic block comes from a data provider (`DataProviderInterface`) instead of a listener of `ComponentEvent`.
- **BREAKING** The entities loaded by the blocks and the targets of the internal links need the attribute `ContentBlockTarget` (closed by default), which replaces `ObjectContentBlock` / `ObjectContentBlocks`.
- **BREAKING** A template `@Namespace/…` of a component needs its namespace in `template_namespaces` (only `@AustralContentBlock` by default): `@App/…` is refused and rendered with the fallback template.
- **BREAKING** The internal links are resolved through `LinkResolverInterface::resolve(<short class name>, <id>)` of contracts. The keys `UrlParameter:<id>` of 3.1 need seo-bundle 4, which is not migrated yet: until then these links have no URL (`#` in a wysiwyg text).
- **BREAKING** Structure recommended by Symfony: `src/`, `config/` and `translations/` at the root of the package (`AustralContentBlockBundle::getPath()`).
- **BREAKING** Entities: attributes of Doctrine ORM 3 instead of annotations; `$id` is typed `string`; the setters return `static`.
- The column `graphicItem` of `EditorComponent` and `Library` keeps its name (camelCase).

### Fixed

- Deleting an `EditorComponent` no longer deletes every block of this component on the site.
- Deleting an entity with blocks no longer leaves orphan blocks.
- No more PHP objects serialized in the database: the models are stored in JSON.
- No HTTP call at render: the oEmbed of a video is read when it is saved (3.1 called the API of Vimeo and `unserialize()`d its answer on every page).
- Only the libraries and navigations called by a page are loaded (3.1 loaded and hydrated every library of the domain on every page), and the blocks of a page are loaded in two queries whatever their depth.
- A group gives its first row (3.1 kept the last one); a YouTube URL is detected at any position.
- A placeholder of an internal link written in a text, or a signed placeholder stored in a text, is no longer resolved: only the placeholders signed by the bundle are.

### Removed

- **BREAKING** The administration of 3.1: `Admin\EditorComponentAdmin`, `Admin\GuidelineAdmin`, `Admin\LibraryAdmin`, `Admin\NavigationAdmin`, `Form\Austral\LibraryForm`, `Form\Type\*`, `Field\ContentBlockField`, `Listener\FormListener`, `Listener\DashboardListener`, `Listener\ModuleListener`, the templates `Resources/views/Admin/`, `Resources/config/austral_admin.yaml` and `austral_form.yaml`. Replaced by `src/Bridge/Admin/`.
- **BREAKING** The rendering of 3.1: `EventSubscriber\ContentBlockSubscriber`, `EventSubscriber\GuidelineSubscriber`, `Services\ContentBlockContainer`, `Model\Guideline\GuidelineExtend`, and the arrays `componentsTemplate`: replaced by the renderer and the Twig functions of the bundle.
- **BREAKING** `Event\ComponentEvent`, `Event\ContentBlockEvent`, `Event\GuidelineEvent` and the events `austral.event.content_block.component_init`, `austral.event.content_block.component_hydrate`, `austral.event.content_block.components_init`, `austral.event.content_block.components_hydrate`, `austral.event.guideline.extend`.
- **BREAKING** `Model\Editor\Theme`, `Option`, `Size`, `Layout` and `Restriction`.
- **BREAKING** `Annotation\ObjectContentBlock`, `Annotation\ObjectContentBlocks`, `Attribute\ObjectContentBlock`, `Attribute\ObjectContentBlocks`, `Mapping\ObjectContentBlockMapping`, `Mapping\ObjectContentBlocksMapping`.
- **BREAKING** `EntityManager\*` (the entity managers and their services `austral.entity_manager.component`, `component_value`, `component_values`, `editor_component`, `editor_component_type`, `guideline`, `library`), `Listener\EntityManagerListener`, `Listener\ElasticSearchListener`, `Configuration\ContentBlockConfiguration`, `DependencyInjection\Compiler\DoctrineResolveTargetEntityPass`.
- **BREAKING** The entity `ComponentValues`, `ComponentValuesInterface`, `ComponentValuesRepository`, its skeleton and its table `austral_content_block_component_values`.
- **BREAKING** The configuration keys `restriction_container`, `type_values`, `editor_component` (`image_default`, `categories`), `guideline` (`categories`, `sizes`), `title_tag_values`, `text_type_values`, `navigation` and `container_by_entity`.
- **BREAKING** The service ids of 3.1 `austral.content_block.*` (`content_block_container`, `event_subscriber`, `doctrine.listener`, the listeners, the form types, `config`) and `austral.guideline.event_subscriber`, the parameters `austral.resolve_target_entities.content_block`, `austral.entity.component_values.class`, `austral.admin.class.*` of the bundle, `austral.admin.modules.content_block_bundle.*` and `austral_admin.modules.content_block_bundle`.
- **BREAKING** `Library::isNavigationMenu`, `Library::navigationTheme` and `Library::containerId`; `EditorComponent::autoHydrate`.
- **BREAKING** The guideline, unused in 4.0: the entity `Guideline`, `GuidelineInterface`, `GuidelineRepository`, its skeleton and its table `austral_content_block_guideline`; the key `entities.guideline`; the module `content-block/guideline` and the entity manager `austral.entity_manager.content_block.guideline`; `EditorComponent::isGuidelineView` (column `is_guideline_view`); the blocks without container at the first level of a guideline.

## [3.1.0] - 2022-09-17

- Moving all the Entities interfaces in bundle entity-bundle
- Adding manage Library with multi domain
- Removed entity-seo-bundle
- Adding new bundle seo-bundle
- Added ModuleListener for filter admin list

## [3.0.0] - 2021-02-10

- Created new repository and new branch in to Github
- Changed the project License to the MIT
- Writing and publish documentation
- Add to Packagist Service for installation with composer

## 2.x and 1.x

These versions were not open source and have no public documentation.

[Unreleased]: https://github.com/austral-project/content-block-bundle/compare/v3.1.2...4.x
[3.1.0]: https://github.com/austral-project/content-block-bundle/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/austral-project/content-block-bundle/releases/tag/v3.0.0
