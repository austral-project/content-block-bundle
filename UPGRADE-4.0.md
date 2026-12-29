# Upgrade from 3.1 to 4.0

The 4.x branch is rewritten in steps. This version contains the entities, the database schema, the configuration, the Doctrine listener, the bridge of domain-bundle, the rendering engine (Twig functions, field types, data providers), the cache of the blocks and the administration.

## Requirements

- PHP 8.4 minimum
- Symfony 7.4
- Doctrine ORM 3
- austral/contracts, austral/entity-bundle, austral/entity-file-bundle, austral/entity-translate-bundle and austral/cache-bundle 4.0
- austral/admin-bundle, austral/design-bundle, austral/form-bundle, austral/list-bundle and austral/filter-bundle 4.0, symfony/form, symfony/security-core and symfony/validator

## Update the dependencies

```diff
- "austral/content-block-bundle": "^3.1"
+ "austral/content-block-bundle": "^4.0"
```

All `austral/*` packages must be upgraded to `^4.0` at the same time.

### New dependency: austral/cache-bundle

content-block-bundle 4.0 requires `austral/cache-bundle` (installed by Composer). The cache of the blocks is used only when `AustralCacheBundle` is registered in `config/bundles.php` (Symfony Flex does it) and both options are enabled:

```yaml
austral_cache:
  enabled: true            # default
austral_content_block:
  cache:
    enabled: true          # default false
```

3.1 had no cache of the blocks. Before enabling it, check the templates of the blocks whose render cache checkbox is checked (they must not depend on the visitor, the page or the request) and declare the value classes of your field types: see the [README](README.md#cache). After a deployment, run `php bin/console austral:cache:rebuild`.

## Order of the upgrade

The data of 3.1 is converted by the development tool [austral/upgrade-bundle](https://github.com/austral-project/upgrade-bundle) (step `content-block`), **before** the Doctrine migration. The bundle itself contains no code of 3.1.

Before you start:

- The database is on the **latest 3.1 schema** of content-block-bundle. An older site is first upgraded to the latest 3.1 version and its Doctrine migrations run. The command refuses another schema and lists the missing columns.
- **Back up the database.** The upgrade writes in the tables of 3.1 and deletes data (see [What the upgrade converts](#what-the-upgrade-converts)).

Then:

1. Upgrade the dependencies and install the upgrade tool for the time of the upgrade:

   ```bash
   composer require austral/content-block-bundle:^4.0   # with the other austral/* packages
   composer require --dev austral/upgrade-bundle
   ```

   Register it for the `dev` environment only, if Symfony Flex did not:

   ```php
   // config/bundles.php
   Austral\UpgradeBundle\AustralUpgradeBundle::class => ['dev' => true],
   ```

2. Update the code of the application (see [Breaking changes](#breaking-changes)):
   - replace the entities of `App\Entity\Austral\ContentBlockBundle\` by the skeletons of 4.0 (`src/Skeleton/Entity/`), add `Navigation` and `NavigationTranslate`, delete `ComponentValues` and `Guideline` (see [Guideline removed](#guideline-removed));
   - change the entities that carry blocks to the new `ComponentsInterface`;
   - configure the render channels (`austral_content_block.channels`) if the templates of 3.1 are not for the website;
   - add the attribute `ContentBlockTarget` to the entities chosen in the blocks or linked from them, and adapt the templates of the components (see [Rendering](#rendering-componentstemplate-replaced));
   - add the editor of the blocks to the Admin of each entity with blocks (see [Administration](#administration-editor-added-by-the-admin-of-the-owner)), then rebuild the administration (`npm run build`) and create the roles (`php bin/console austral:admin:roles`).

   **Do not run `doctrine:migrations:diff` yet.**

3. Read what the upgrade will do, without writing anything:

   ```bash
   php bin/console austral:upgrade --dry-run
   ```

   It shows the SQL of the schema changes, the counters and the warnings.

4. Upgrade the data:

   ```bash
   php bin/console austral:upgrade --clean-orphans
   ```

   It adds the new columns (nullable) and the new tables, then converts the data. Nothing is dropped. It can be run again: what is converted is skipped. Without `--clean-orphans`, the orphan blocks and values are kept and reported (see [Orphans](#orphans)).

5. Drop the columns of 3.1 and add the constraints of 4.0:

   ```bash
   php bin/console doctrine:migrations:diff
   # read the generated migration
   php bin/console doctrine:migrations:migrate
   ```

6. Remove the upgrade tool:

   ```bash
   composer remove --dev austral/upgrade-bundle
   ```

   and remove its line from `config/bundles.php`.

7. The documents of the blocks are private in 4.0 (see [Files of the blocks: private documents](#files-of-the-blocks-private-documents)). Configure the private storage of entity-file-bundle first (`austral_entity_file.private`: folder, volume, `x_accel_redirect`, see its README), then move the files of the values of the blocks to it, then clear the cache of the blocks:

   ```bash
   php bin/console austral:entity-file:visibility --dry-run
   php bin/console austral:entity-file:visibility
   php bin/console austral:cache:rebuild --render   # or the button "Clear the cache of the blocks" of the admin
   ```

> **Warning:** never run `doctrine:migrations:diff` before step 4. Doctrine does not rename a column: it drops the columns of 3.1 (`object_container_name`, `container_id`, `template_path`, `options`, `entitled`, `parameters`…) and the table `austral_content_block_component_values`, and their data is lost. No column needs to be renamed by hand: the upgrade copies the data into the new columns, and the migration of step 5 only drops the old ones.

> **Warning:** the entities that carry blocks must stay mapped by Doctrine during the upgrade. A block is attached to its owner by the short class name of the owner (`object_classname`, kept as in 3.1) and its id: the blocks of a short class name that no entity has, or that two entities have, are not checked and are reported.

`--channel=<name>` gives the channel of the templates of 3.1 (`web` by default, a channel of `austral_content_block.channels`). `--values-table=<table>` gives the table of the `ComponentValues` entity of 3.1 when the application mapped it on another table (`austral_content_block_component_values` by default). See the README of austral/upgrade-bundle for the other options.

### What the upgrade converts

| 3.1 | 4.0 |
|-----|-----|
| Blocks without container in an area | grouped in containers of the `EditorComponent` `default` (created when missing, name from the translation `content_block.default_container.name`, template `@AustralContentBlock/container/default.html.twig` for the channel); each run of consecutive blocks gets its own container. |
| `Component.object_container_name` | `area` (`master` when empty) |
| `Component.container_id` (`"<id>"` or `"<id>_<column>"`) | `parent_id` and `slot`; an unknown container is counted and left empty |
| `Component.theme_id`, `option_id`, `size_id`, `layout_id` | `styles` (`{"theme": "<keyname>", "option": …}`), or `variant` for the layout of a component with tabs (`layout_view_choice`) |
| `ComponentValue.component_id` (first level only) | set on every value, children included |
| `ComponentValues` (a row of a list or a group) | `ComponentValue.parent_id` (the value of the list or group) and `row_index` (the order of the rows) |
| `ComponentValue.options` | `data`, keys `reelname` → `imageReelname`, `alt` → `imageAlt` |
| `ComponentValue.options.objectId` (field `object`) | `data.objectId`: the id, or `Class:id` (short class name) when the field accepts every class; `App\Entity\Class::id` in 3.1 |
| `EditorComponentType.parameters.entityClass` `Name::Class`, `all` | `options.entityClass` `Class`, removed for `all` |
| `ComponentValue.link_type` `interne`, `externe` | `internal`, `external` |
| `ComponentValue.link_entity_key` `Class::id` | `Class:id` |
| `#INTERNAL_LINK_Class_id#`, `#INTERNAL_LINK_Class::id#` in the texts (wysiwyg) | `#INTERNAL_LINK_Class:id#`, unsigned (signed at render) |
| Video stored as an `<iframe>` | the `src` of the iframe; a YouTube or Vimeo player becomes the URL of the video page |
| `EditorComponent.template_path` | `templates` (`{"<channel>": "<path>"}`) |
| `EditorComponent.themes`, `options`, `sizes`, `layouts` (serialized PHP objects) | style axes `theme`, `option`, `size`, `layout` (values and one default value), or `variants` for the layouts shown as tabs |
| `EditorComponent.restrictions`, `Library.restrictions` (serialized PHP objects) | JSON `[{"value": "Page:all", "condition": "include", "area": "all"}]`; `LibraryNavigation` → `Navigation` |
| `EditorComponentType.entitled` | `name` |
| `EditorComponentType.type` `movie`; `textarea` with `isWysiwyg` | `video`; `wysiwyg` |
| `EditorComponentType.parameters`, `css_class`, `block_direction`, `can_has_link` | `options` (`cssClass`, `blockDirection`, `canHasLink`), `variants` (from `layoutChoiceViewKeyname`), `is_required` (from `isRequired`) |
| `EditorComponentType.parent_id` of another component, or unknown | detached (counted) |
| `Library` with `is_navigation_menu` | `Navigation` (same id), its `LibraryTranslate` → `NavigationTranslate` (same ids), its blocks attached to the `NavigationTranslate` |
| `LibraryTranslate.is_referent` `NULL` | `false` |

The style axes `theme`, `option`, `size` and `layout` made from 3.1 are not in the default catalogue of `austral_content_block.style_axes`: declare them, or rename them in your components after the upgrade.

### Warnings of the upgrade

Read the warnings of `--dry-run` before step 4:

- **Navigation placed as a block**: a navigation menu of 3.1 placed as a block in a page is not a block in 4.0. These blocks are deleted; the warning lists the owners (`Page:<id>`…). Call the navigation from the layout instead: `{{ austral_navigation('<keyname>') }}`.
- **Keyname used several times on a domain**: a library or a navigation whose keyname exists several times on the same domain is renamed `<keyname>-2`, `<keyname>-3`… (the oldest keeps its keyname). Update the code that calls it by keyname.
- **`navigation_theme`**: the theme of a navigation menu is not migrated; set a style on its container.
- **`auto_hydrate`**: an `EditorComponent` not hydrated automatically in 3.1 needs a data provider (see [Data providers](#componentevent-listeners-replaced-by-data-providers)).
- **Video without a valid URL**: a video value without a valid http(s) URL is emptied; its value of 3.1 is kept in `data.legacy_content`. Never render `data.legacy_content`: it is the raw HTML of 3.1.
- **Video host not allowed**: the host of a stored video is not in `austral_content_block.embed.allowed_hosts`.
- **Orphans**: see below.
- **Short class name** of an owner unknown or shared by several entities: its orphan blocks are not checked.
- **Lists and groups deeper than 20 levels** are not converted.
- **SQLite**: the foreign key `component_value.parent_id` → `component_values` cannot be dropped.

The upgrade stops with an error when an `EditorComponent` with the keyname `default` exists and is not a container: rename it and run the command again.

### Orphans

A block whose owner no longer exists (3.1 kept the blocks of a deleted page), and a value attached to no block, are orphans. With `--clean-orphans` they are deleted. Without it, they are counted and reported, and the blocks of the deleted owners are not converted. Delete them before step 5: the values attached to no block have no `component_id`, and the migration of step 5 makes this column `NOT NULL`.

### Database

After step 5, the schema of 4.0:

| Table | Added | Dropped |
|-------|-------|---------|
| `austral_content_block_component` | `area`, `parent_id`, `slot`, `variant`, `styles`, `anchor`, `css_class`, `is_enabled`; index `austral_content_block_component_owner` (`object_classname`, `object_id`, `area`) | `object_container_name`, `container_id`, `theme_id`, `option_id`, `layout_id`, `size_id` |
| `austral_content_block_component_value` | `row_index`, `data` | `options` |
| `austral_content_block_editor_component` | `description`, `templates`, `variants`, `style_axes`, `accepts`, `data_provider`, `render_cache`, `translations` | `template_path`, `themes`, `options`, `layouts`, `sizes`, `layout_view_choice`, `auto_hydrate`, `is_guideline_view` |
| `austral_content_block_editor_component_type` | `name`, `options`, `variants`, `is_required`, `translations`, `json_ld_role` | `entitled`, `parameters`, `css_class`, `block_direction`, `can_has_link` |
| `austral_content_block_library` | `render_cache`; unique `austral_content_block_library_keyname` (`keyname`, `domain_id`) | `is_navigation_menu`, `navigation_theme`, `container_id` |
| `austral_content_block_navigation`, `austral_content_block_navigation_translate` | new tables | |
| `austral_content_block_component_values` | | the whole table |
| `austral_content_block_guideline` | | the whole table (see [Guideline removed](#guideline-removed)) |

Foreign keys:

| Column | 3.1 | 4.0 |
|--------|-----|-----|
| `component.editor_component_id` | `ON DELETE CASCADE` | `ON DELETE RESTRICT` |
| `component.library_id` | `ON DELETE CASCADE` | `ON DELETE RESTRICT` |
| `component.parent_id` | | → `component`, `ON DELETE CASCADE` |
| `component_value.component_id` | nullable | `NOT NULL`, `ON DELETE CASCADE` |
| `component_value.parent_id` | → `component_values` | → `component_value`, `ON DELETE CASCADE` |
| `component_value.editor_component_type_id` | `ON DELETE CASCADE` | unchanged |
| `editor_component_type.parent_id` | a string, no foreign key | → `editor_component_type`, `ON DELETE CASCADE` |

The column `graphicItem` of `austral_content_block_editor_component` and `austral_content_block_library` keeps its name (camelCase).

## Breaking changes

### Guideline removed

The guideline (demonstration pages of the components) is not used in 4.0 and is removed: the entity `Guideline`, `GuidelineInterface`, `GuidelineRepository`, its skeleton, the key `entities.guideline`, the module `content-block/guideline` (its role `ROLE_CONTENT_BLOCK_GUIDELINE`… can be deleted), the entity manager `austral.entity_manager.content_block.guideline`, and `EditorComponent::getIsGuidelineView()` / `setIsGuidelineView()`.

In the application:

1. delete `src/Entity/Austral/ContentBlockBundle/Guideline.php` and the key `guideline` of `austral_content_block.entities`;
2. delete the blocks of the guidelines **before** `doctrine:migrations:diff`: they are no longer read, and their values would stay in the database.

   ```sql
   DELETE FROM austral_content_block_component WHERE object_classname = 'Guideline';
   ```

3. the Doctrine migration drops the table `austral_content_block_guideline` and the column `is_guideline_view` of `austral_content_block_editor_component`.

> **Warning:** the content of the guidelines is lost. Export it first if you need it.

### `ComponentsInterface` moved into the bundle

The capability of an entity that carries blocks is `Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface` (it was in entity-bundle 3.1). `Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait` implements it, with a new API.

```diff
- use Austral\EntityBundle\Entity\Interfaces\ComponentsInterface;
+ use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
  use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
```

```bash
grep -rl 'Austral\\EntityBundle\\Entity\\Interfaces\\ComponentsInterface' src/ \
  | xargs sed -i 's/Austral\\EntityBundle\\Entity\\Interfaces\\ComponentsInterface/Austral\\ContentBlockBundle\\Entity\\Interfaces\\ComponentsInterface/g'
```

| 3.1 | 4.0 |
|-----|-----|
| `getComponentsByContainerName($name)` | `getComponentsByArea($area)` |
| `getComponentsContainerNames()` | `getComponentsAreas()` |
| `addComponents($name, $component)` | `addComponent($area, $component)` |
| `removeComponents($name, $component)` | `removeComponent($area, $component)` |
| `getComponentsTemplate()`, `getComponentsTemplateByTypes()`, `getComponentsTemplateByContainerName()`, `setComponentsTemplate()`, `setComponentsTemplateByTypes()` | removed: `{{ austral_content_block(object, area) }}` (see [Rendering](#rendering-componentstemplate-replaced)) |
| | `getContentBlockChannel()`: `web` in the trait, override it for another channel |

```bash
grep -rlE 'getComponentsByContainerName|getComponentsContainerNames|(add|remove)Components\(' src/ templates/ \
  | xargs sed -i -E 's/getComponentsByContainerName/getComponentsByArea/g; s/getComponentsContainerNames/getComponentsAreas/g; s/(add|remove)Components\(/\1Component(/g'
```

> **Warning:** a class that overrides a method of the trait of 3.1 (`addComponents()`, `getComponentsTemplate()`…) keeps a method that is never called: rename it or remove it.

The interface of 3.1 had no channel and the trait of entity-bundle `EntityTranslateMasterComponentsTrait` does not exist in 4.0. An entity whose blocks are by language implements `ComponentsInterface` on its translation entity, as `LibraryTranslate` and `NavigationTranslate` do: `austral_content_block(master, area)` renders the blocks of its current translation. A master and its translations can both carry blocks, in different areas: when both have blocks in the same area, the master wins (see the README).

### Entities

Replace the entities of the application by the skeletons of `src/Skeleton/Entity/`: the base classes are mapped with the attributes of Doctrine ORM 3, `$id` is a `string`, the setters return `static`.

#### `Component`

| 3.1 | 4.0 |
|-----|-----|
| `getObjectContainerName()`, `setObjectContainerName()` | `getArea()`, `setArea()` |
| `getContainerId()`, `setContainerId()` | `getParent()`, `setParent()`, `getSlot()`, `setSlot()`, `getChildren()`, `addChild($child, $slot)` |
| `getThemeId()`, `getOptionId()`, `getSizeId()`, `getLayoutId()` and their setters, `getTheme()`, `getOption()`, `getSize()`, `getLayout()`, `get…Keyname()` | `getStyles()`, `getStyle($axis, $breakpoint)`, `setStyle($axis, $value, $breakpoint)`, `getVariant()`, `setVariant()` |
| `addComponentValues()`, `removeComponentValues()`, `setComponentValues()`, `getComponentValuesByEditorComponentType()` | `addComponentValue()`, `removeComponentValue()`, `getRootValues()` |
| | `getAnchor()`, `getCssClass()`, `getIsEnabled()`, `isLibraryBlock()` |

```bash
grep -rlE '(get|set)ObjectContainerName' src/ templates/ \
  | xargs sed -i -E 's/getObjectContainerName/getArea/g; s/setObjectContainerName/setArea/g'
```

#### `ComponentValue`

The entity `ComponentValues` (a row of a list or a group) is removed: the values of a list or a group are the children of its value, with a row index.

```diff
- foreach ($value->getChildren() as $componentValues) {       // ComponentValues
-     foreach ($componentValues->getChildren() as $child) {}   // ComponentValue
- }
+ foreach ($value->getRows() as $row => $children) {           // array<int, array<string, ComponentValue>>
+     foreach ($children as $child) {}
+ }
```

| 3.1 | 4.0 |
|-----|-----|
| `getOptions()`, `setOptions()`, `getOptionsByKey($key)`, `setOptionsByKey($key, $value)` | `getData()`, `setData()`, `getDataValue($key)`, `setDataValue($key, $value)` |
| key `reelname`, `getImageFilenameRewrite()` | key `imageReelname`, `getImageReelname()` |
| key `alt` | key `imageAlt`, `getImageAlt()` |
| `getFileFilenameRewrite()` | `getFileReelname()` (key `fileReelname` unchanged) |
| `getParent()`: a `ComponentValues` | `getParent()`: a `ComponentValue`; `getRow()`, `setRow()` |
| `getComponent()`: `null` for a child value | `getComponent()`: the block, for every value (`LogicException` before the value is attached) |

```bash
grep -rlE 'getImageFilenameRewrite|getFileFilenameRewrite|getOptionsByKey|setOptionsByKey' src/ templates/ \
  | xargs sed -i -E 's/getImageFilenameRewrite/getImageReelname/g; s/getFileFilenameRewrite/getFileReelname/g; s/getOptionsByKey/getDataValue/g; s/setOptionsByKey/setDataValue/g'
```

> **Warning:** after this command, `getDataValue('reelname')` and `getDataValue('alt')` return `null`: the keys are `imageReelname` and `imageAlt`. Search for `'reelname'` and `'alt'` and change them by hand.

`getLinkType()` returns the stored value. In 3.1 it returned `internal` for `interne`, `external` for `externe` and `null` for any other value. The upgrade converts the stored values; a value written by the application must be `internal`, `external`, `file`, `phone` or `email`.

The keys of the internal links are `<Class>:<id>` (`UrlParameter::<id>` in some 3.1 versions, converted by the upgrade).

> **Warning:** content-block-bundle 4 reads the keys of 4.0 only. A key of 3.1 left in the database (`Class::id`, or a class in the key of an object whose field has the option `entityClass`) is ignored on the site, with a warning in the logs. Search for the code of the application that writes these keys (installers, imports, fixtures).

#### `EditorComponent`

| 3.1 | 4.0 |
|-----|-----|
| `getTemplatePath()`, `setTemplatePath()`, `getTemplatePathOrDefault()` | `getTemplates()`, `getTemplate($channel)`, `setTemplate($channel, $path)`, `hasTemplate($channel)` |
| `getThemes()`, `getOptions()`, `getSizes()`, `getLayouts()` and `get…ById()` | `getStyleAxes()` (`{axis: {values: {keyname: label}, default: keyname}}`) |
| `getLayoutViewChoice()`, `layoutIsEnabledBYKeyname()` | `getVariants()` (`{keyname: {label, default}}`), `getDefaultVariant()` |
| `getAutoHydrate()` | removed: a data provider (`getDataProvider()`) |
| `getRestrictions()`: `Restriction` objects | `getRestrictions()`: `[{value, condition, area}]` |
| `getEditorComponentTypes()`, `addEditorComponentType()`, `removeEditorComponentType()` | `getFields()`, `addField()`, `removeField()`, `getRootFields()` |
| `getComponents()`, `getGuidelines()` | removed (use the repositories) |
| | `getDescription()`, `setDescription()` (see [Description of the components](#description-of-the-components)) |
| | `getSlots()` and `isLayout()` (read from the group fields with the option `slot`, see [Slots of the layout blocks](#slots-of-the-layout-blocks)), `getAccepts()`, `getRenderCache()` |

```diff
- $editorComponent->getTemplatePath()
+ $editorComponent->getTemplate('web')
```

#### `EditorComponentType`

| 3.1 | 4.0 |
|-----|-----|
| `getEntitled()`, `setEntitled()` | `getName()`, `setName()` |
| `getParameters()`, `getParameterByKey($key)` | `getOptions()`, `getOption($key)` |
| parameter `isRequired` | `getIsRequired()` |
| parameter `layoutChoiceViewKeyname` | `getVariants()`, `isVisibleInVariant($variant)` |
| `getCssClass()`, `getBlockDirection()`, `getCanHasLink()` | options `cssClass`, `blockDirection`, `canHasLink` |
| `getParentId()` | `getParent()` |
| type `movie` | type `video` |
| type `textarea` with parameter `isWysiwyg` | type `wysiwyg` |

```bash
grep -rlE '(get|set)Entitled|getParameterByKey' src/ templates/ \
  | xargs sed -i -E 's/getEntitled\(/getName(/g; s/setEntitled\(/setName(/g; s/getParameterByKey\(/getOption(/g'
```

> **Warning:** `getEntitled` exists in other Austral entities: check the result with `git diff`. The keys `isRequired`, `isWysiwyg` and `layoutChoiceViewKeyname` are no longer in `getOptions()`.

A value of type `movie` written in your code (fixtures, conditions on the type) must be changed to `video`:

```bash
grep -rlE "['\"]movie['\"]" src/ templates/ | xargs sed -i -E "s/(['\"])movie(['\"])/\1video\2/g"
```

> **Warning:** this command changes every `'movie'` string, not only the field types: check the result with `git diff`.

#### Styles: Themes, Options, Sizes, Layouts

The four fixed lists of 3.1 are replaced by named style axes (catalogue `austral_content_block.style_axes`) and content variants:

- a component chooses its axes, their allowed values and one default value by axis (`styleAxes`);
- a block stores its values in `styles` (JSON): `{"align": "center"}`, or by breakpoint `{"align": {"base": "center", "lg": "left"}}`;
- the Layouts shown as tabs (`layoutViewChoice`) are content variants: they show or hide fields (`EditorComponentType::getVariants()`); a block stores its variant in `variant`.

The upgrade copies the Themes, Options, Sizes and Layouts of each component into the axes `theme`, `option`, `size` and `layout`, and the values of each block into `styles`. Declare these axes in the catalogue, or rename them in your components (for example `theme` → `width`).

#### Slots of the layout blocks

A layout block has named slots that hold other blocks. A slot is a field of type `group` of the component with the
option `slot` (the switch "slot" of the group in the form of the component), not in a list: its keyname is the name of
the slot (`Component::getSlot()`), its option `accepts` what it accepts. `EditorComponent::getSlots()` reads them in the
tree of the fields (there is no column `slots` and no `setSlots()`); `isLayout()` is true when the component has one.

The upgrade puts the blocks of a column of 3.1 (`container_id` `"<id>_<column>"`) in the slot `<column>` of their
parent. In the form of the parent component, add a group field with the keyname `<column>` and the switch "slot" on
for each column.

> **Warning:** no error is raised: a block whose slot is not declared by a group of its parent is neither rendered nor
> shown in the editor.

```php
// A slot "left" written by code (EditorComponentType of type group)
$group->setType('group')->setKeyname('left')->setName('Left')
  ->setOptions(['slot' => true, 'direction' => 'col', 'accepts' => ['categories' => [], 'components' => [], 'layout' => false, 'libraries' => true]]);
$editorComponent->addField($group);
```

#### `Library` and `Navigation`

A navigation menu is a `Navigation` (with `NavigationTranslate`), no longer a `Library` with `isNavigationMenu`. `getIsNavigationMenu()`, `getNavigationTheme()` and `getContainerId()` are removed from `Library`. A navigation is called from the layout with `{{ austral_navigation('<keyname>') }}`, never placed as a block; a library with `{{ austral_library('<keyname>') }}`.

The restrictions are JSON arrays; the value of a navigation is `Navigation:<scope>`:

```diff
  $editorComponent->setRestrictions([
-   ['value' => 'LibraryNavigation:all', 'condition' => 'exclude', 'area' => 'all'],
+   ['value' => 'Navigation:all', 'condition' => 'exclude', 'area' => 'all'],
  ]);
```

The upgrade converts the stored restrictions. In your code:

```bash
grep -rl 'LibraryNavigation:' src/ templates/ config/ | xargs sed -i 's/LibraryNavigation:/Navigation:/g'
```

The pair (`keyname`, `domain_id`) is unique for the libraries and for the navigations. Libraries and navigations use `EntityDomainTrait` (column `domain_id`, unchanged); with domain-bundle, the bridge of the bundle adds the filter by domain (the `DomainFilter` annotation and the `FilterByDomainTrait` of http-bundle 3.1 are no longer used).

### Deletion

| Deleted | 3.1 | 4.0 |
|---------|-----|-----|
| An `EditorComponent` used by blocks | deleted with every block of this component on the site | refused: `EditorComponentInUseException` |
| A `Library` placed as a block | deleted with these blocks | refused: `LibraryInUseException` |
| An entity with blocks | its blocks stay in the database (orphans) | its blocks and their values are deleted in the same flush, their images and files after it |
| A field (`EditorComponentType`) | its values are deleted | unchanged |

Catch `Austral\ContentBlockBundle\Exception\ContentBlockInUseException` where your code deletes a component or a library. It is translatable (`$exception->trans($translator)`, domain `austral`); `getName()` and `getCount()` give the object and the number of blocks.

### Configuration and parameters

#### Keys removed

| 3.1 | 4.0 |
|-----|-----|
| `restriction_container` | removed: a container is mandatory in an area |
| `type_values` | removed: the field types are services (`FieldTypeInterface`) |
| `editor_component.image_default` | removed |
| `editor_component.categories` (a list: `[default, custom]`) | `categories`, a map with a label: `{<name>: {label: <translation key or text>}}` |
| `guideline.categories`, `guideline.sizes` | removed |
| `title_tag_values`, `text_type_values` | removed |
| `navigation` (themes) | removed: styles on the container of the navigation |
| `container_by_entity` | `areas`: the areas of the content blocks by short class name of the owner, `master` always declared |

Remove these keys from `config/packages/austral_content_block.yaml`: an unknown key is refused.

Declare every area other than `master` that an Admin gives to `ContentBlockField::create()`: with `kernel.debug`, the editor of an area that is not declared throws a `\LogicException`; otherwise a warning is logged. The page "Configuration status" lists the areas that have blocks but are not declared.

```yaml
austral_content_block:
  areas:
    Page: [sidebar, footer]
```

#### Keys added

`entities`, `channels`, `template_root`, `template_namespaces`, `breakpoints`, `categories`, `style_axes`, `layout_max_depth`, `cache.enabled`, `embed.allowed_hosts`, `wysiwyg.sanitizer`, `areas`: see the [README](README.md#configuration). The default channels, breakpoints, categories and style axes are merged with the ones of the project; remove a default style axis with `enabled: false`. An enabled style axis without values is refused.

#### Parameters

| 3.1 | 4.0 |
|-----|-----|
| `austral.entity.<name>.class` (`component`, `library`…) | `austral.entity.content_block.<name>.class` |
| `austral.entity.component_values.class` | removed |
| `austral_content_block` (the whole configuration) | one parameter by key: `austral_content_block.channels`, `.template_root`, `.breakpoints`, `.categories`, `.style_axes`, `.layout_max_depth`, `.cache.enabled`, `.embed.allowed_hosts`, `.areas` |
| `austral.resolve_target_entities.content_block` | removed: `resolve_target_entities` is added by `prepend()` |
| `austral.admin.class.editor_component.class`, `.library.class`, `.navigation.class`, `.guideline.class`, `austral.admin.modules.content_block_bundle.*`, `austral_admin.modules.content_block_bundle` | removed (the admin comes later) |

```bash
grep -rlE 'austral\.entity\.(component|component_value|editor_component|editor_component_type|library|library_translate)\.class' src/ config/ \
  | xargs sed -i -E 's/austral\.entity\.(component|component_value|editor_component|editor_component_type|library|library_translate)\.class/austral.entity.content_block.\1.class/g'
```

### Files of the blocks: private documents

The file of a value (`ComponentValue::file`, the documents) no longer uses the rule `default_file`: it uses the rule `content_block_file` of the bundle (100M, the MIME types of `default_file`), with `visibility: private`. The image of a value keeps the public rule `default_image`.

- The documents are stored in `austral_entity_file.private.path` (default `%kernel.project_dir%/storage`) and sent by entity-file-bundle after a vote on `AUSTRAL_FILE_ACCESS`. Configure the private storage of entity-file-bundle (folder, volume, `x_accel_redirect`): see its README.
- With seo-bundle (voter `AUSTRAL_FILE_ACCESS`), a document of a block is open to everyone when the page that carries the block has a published and public URL; when this URL is protected, the rules of the page apply (its role, or its password once unlocked); for a draft, an unpublished URL or a page without URL, only the users with the role `austral_entity_file.private.access_role` of entity-file-bundle open it. A translation is judged on the URL of its own language. A document of a library or a navigation is open to everyone, even when the library or the navigation is placed on a protected page. Without seo-bundle or a voter of the application, only the users with `austral_entity_file.private.access_role` open them: set `austral_entity_file.uploads.content_block_file.visibility: public` to keep them public.
- A change of `default_file` in the application no longer applies to the documents of the blocks: change `austral_entity_file.uploads.content_block_file`.
- The files already sent are in the public folder: configure the private storage, then run `php bin/console austral:entity-file:visibility` (step 7). Until then, a document is not found: entity-file-bundle answers 404 and logs an error, and the value of the field `file` is `null` in the template of the block. Clear the cache of the blocks after the move (`php bin/console austral:cache:rebuild --render`): a block cached before it keeps its document without link.

### Services

The services are defined explicitly (no autowiring, no autoconfiguration). Their ids are the class names, private. Public aliases: `austral.content_block.renderer` (`ContentBlockRenderer`), `austral.content_block.loader` (`ComponentLoader`), `austral.content_block.library_loader` (`LibraryLoader`).

| 3.1 | 4.0 |
|-----|-----|
| `austral.entity_manager.component`, `component_value`, `component_values`, `editor_component_type` | removed: use the repositories (`ComponentRepository`…) or the Doctrine entity manager |
| `austral.entity_manager.editor_component`, `library` | `austral.entity_manager.content_block.editor_component`, `.library` (public, the modules of the admin); new: `austral.entity_manager.content_block.navigation` |
| `austral.entity_manager.guideline` | removed (see [Guideline removed](#guideline-removed)) |
| `austral.content_block.content_block_container` | removed: `austral.content_block.renderer`, `austral.content_block.loader` |
| `austral.content_block.event_subscriber`, `austral.guideline.event_subscriber` | removed |
| `austral.content_block.doctrine.listener` | `Austral\ContentBlockBundle\Listener\DoctrineListener` (private) |
| `austral.content_block.entity_manager.listener`, `elastic_search.listener`, `form.listener`, `dashboard.listener`, `module.listener`, `config` | removed |
| `austral.content_block.*_form_type` | removed |

### Events

The events `austral.event.content_block.components_init`, `components_hydrate`, `component_init`, `component_hydrate` and `austral.event.guideline.extend`, and their classes `Event\ContentBlockEvent`, `Event\ComponentEvent` and `Event\GuidelineEvent`, are removed. A listener of `ComponentEvent` that adds data to a block becomes a data provider of its component (see below).

### Classes removed

| 3.1 | 4.0 |
|-----|-----|
| `Admin\*` | `Bridge\Admin\Admin\*` (API of admin-bundle 4) |
| `Field\ContentBlockField`, `Form\*`, `Listener\FormListener` | `Bridge\Admin\Form\ContentBlockField`, added by the Admin of the owner |
| `Listener\DashboardListener`, `Listener\ModuleListener` | removed |
| `EventSubscriber\ContentBlockSubscriber`, `EventSubscriber\GuidelineSubscriber`, `Services\ContentBlockContainer`, `Model\Guideline\GuidelineExtend` | `Render\ContentBlockRenderer` and the Twig functions |
| `Model\Editor\Theme`, `Option`, `Size`, `Layout`, `Restriction` | JSON arrays (style axes, variants, restrictions) |
| `Annotation\ObjectContentBlock(s)`, `Attribute\ObjectContentBlock(s)`, `Mapping\ObjectContentBlock(s)Mapping` | `Attribute\ContentBlockTarget`, `Mapping\ContentBlockTargetMapping` |
| `EntityManager\*`, `Listener\EntityManagerListener` | removed |
| `Listener\ElasticSearchListener` | removed |
| `Configuration\ContentBlockConfiguration` | the parameters `austral_content_block.*` |
| `DependencyInjection\Compiler\DoctrineResolveTargetEntityPass` | `AustralContentBlockExtension::prepend()` |
| `Entity\ComponentValues`, `ComponentValuesInterface`, `ComponentValuesRepository` | `ComponentValue::getParent()`, `getRow()`, `getRows()` |

### Rendering: `componentsTemplate` replaced

In 3.1, `ContentBlockSubscriber` built arrays (`componentsTemplate`) that the templates of the project rendered (`Austral:Blocks:Section`…): `component.templatePath`, `component.values`, `component.vars`, `component.children`, the keynames of the theme, option, size and layout. In 4.0 the bundle renders the blocks; the project gives one template by component and by channel, which receives value objects.

```diff
- {% include "Front/Components/_components.html.twig" with {templateName: "master", componentsTemplate: page.componentsTemplate["master"]} %}
+ {{ austral_content_block(page, 'master') }}
```

In the template of a component:

| 3.1 | 4.0 |
|-----|-----|
| `component.values.<keyname>.value`, `.tag`, `.object`… (arrays) | `values.<keyname>` (value objects: `Title`, `Link`, `Image`, `Video`…; see the README) |
| `component.values.<keyname>.object` (entity loaded by the subscriber) | `austral_content_block_object(values.<keyname>)` |
| `component.vars` (listener of `ComponentEvent`) | `data` (data provider) |
| `component.theme`, `component.option`, `component.size` | `classes`, `styles`, `block.style('<axis>')` (axes `theme`, `option`, `size` after the upgrade) |
| `component.layout` (tabs) | `block.variant` |
| `component.children` | `content` (the HTML of the blocks of a container) and `slots.<name>` (a layout block) |
| an image path built in the template | `austral_content_block_image_url(values.image, 'original', 'resize', 800)` |
| a movie (`<iframe>` stored) | `values.video` (`Video`: `provider`, `embedUrl`, `url`, `thumbnail`) |

```diff
- <{{ component.values.title.tag }}>{{ component.values.title.value }}</{{ component.values.title.tag }}>
- {{ component.values.text.value|raw }}
+ {% if values.title %}<{{ values.title.tag }}>{{ values.title.text }}</{{ values.title.tag }}>{% endif %}
+ {{ values.text|austral_content_block_wysiwyg }}
```

The template of a component is `templates/content-block/<path>` (`template_root`), or `@Namespace/<path>`. The value of `template_path` of 3.1 is copied as is by the upgrade.

> **Warning:** a template `@App/…` (or any namespace other than `@AustralContentBlock`) is refused unless its namespace is in `template_namespaces`. The block is then rendered with the fallback template: an HTML comment with `kernel.debug`, **nothing in production**, and a container rendered with the fallback template drops all its blocks. Add the namespaces you use:
>
> ```yaml
> austral_content_block:
>   template_namespaces: [App]
> ```
>
> Check the logs (`Content block: the template … does not exist` or `… is rendered with the fallback template`) after the upgrade.

Every field of a component has its key in `values` (`null` without value), so that the templates work with `strict_variables`. A field of type `movie` is a `video` after the upgrade: a template that tests the type `movie` no longer matches.

### Wysiwyg: filter mandatory

A wysiwyg value is a `RichText`, not a string: `|raw` prints nothing useful and is never needed. Print it with the filter of the bundle, which cleans it with the HTML sanitizer (`wysiwyg.sanitizer`, the rule `html` of entity-bundle by default) and resolves its internal links:

```diff
- {{ component.values.text.value|raw }}
+ {{ values.text|austral_content_block_wysiwyg }}
```

```bash
grep -rn '|raw' templates/content-block/
```

> **Warning:** HTML that the sanitizer does not allow (scripts, styles, unknown attributes) is removed at render, even if 3.1 displayed it.

### `ComponentEvent` listeners replaced by data providers

A listener of `ComponentEvent` that added `vars` to some components (a chain of `if` on the keyname) becomes one data provider by component:

```diff
- public function componentHydrate(ComponentEvent $event): void
- {
-   if ('list-services' === $event->getComponent()->getEditorComponent()->getKeyname()) {
-     $event->addVars('services', $this->services->findAll());
-   }
- }
+ final class ServicesProvider implements DataProviderInterface
+ {
+   public static function getName(): string { return 'list-services'; }
+
+   public function provide(Block $block, RenderContext $context): array
+   {
+     return ['services' => $this->services->findLatest((int) ($block->values['nb_element'] ?? 3))];
+   }
+ }
```

Then set the data provider of the component: `EditorComponent::setDataProvider('list-services')` (column `data_provider`). The template reads `data.services` instead of `component.vars.services`. A data provider is called at every render; `$context->owner` is the entity of the page, `$context->request` its request (`null` for an email). An `EditorComponent` reported by the upgrade warning `auto_hydrate` needs one.

### `ObjectContentBlock` replaced by `ContentBlockTarget`

The entities chosen in the fields `object` / `objects` and the targets of the internal links are opted in with the attribute `Austral\ContentBlockBundle\Attribute\ContentBlockTarget`. Closed by default: an entity without it is never loaded by a block nor resolved as a link.

```diff
- use Austral\ContentBlockBundle\Attribute\ObjectContentBlock;
+ use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;

- #[ObjectContentBlock(name: 'Page', orderBy: 'root.position', orderType: 'ASC')]
+ #[ContentBlockTarget(label: 'pages.name', object: true, link: true, orderBy: 'position', orderType: 'ASC', enabledProperty: 'isPublished')]
  class Page extends Entity implements …
```

| 3.1 | 4.0 |
|-----|-----|
| `name` | `label` (translation key, domain `austral`) |
| `orderBy` (`root.id` by default) | `orderBy` (a property, `null` by default) |
| `orderType` | `orderType` |
| `repositoryFunction` | `repositoryMethod` |
| `ObjectContentBlocks` (several) | removed: one attribute by class |
| | `object`, `link` (both `true` by default), `enabledProperty` |

- A translated entity carries the attribute on its master.
- `enabledProperty` must be readable (`get<Property>()`, `is<Property>()` or `<property>()` on the entity or on its translation): otherwise a `LogicException` is thrown when the targets are read.
- The entities linked from the wysiwyg texts and the buttons need `link: true`; without the attribute, the links have no URL (`#` in a wysiwyg text).

### Internal links

The internal links are stored unsigned: `link_entity_key` `<Class>:<id>` and `#INTERNAL_LINK_<Class>:<id>#` in the wysiwyg texts (the upgrade normalises `Class_id` and `Class::id`). At render they are signed with `kernel.secret` and resolved by the `LinkResolverInterface` of the application. A placeholder written by hand in a text, or returned by a data provider, is no longer resolved.

> **Warning:** the internal links of 3.1 are mostly `UrlParameter:<id>` (seo-bundle). seo-bundle 4 is not migrated yet: until it resolves these keys, these links have no URL (`#` in a wysiwyg text).

In a template, print a link with `{{ link.href }}` (default escaping): `|url_encode` or the `js` / `url` escaping strategies break the placeholder.

### Thumbnails

entity-file-bundle renders a new thumbnail only for a signed address (section "Thumbnails" of its UPGRADE-4.0). `austral_content_block_image_url()` and `values.<image>.url` are signed: nothing to change in a template that uses them.

- A URL built by hand from `Image::$urlPattern`, or whose size is replaced, must be given by `austral_content_block_image_url()`.
- `APP_SECRET` is mandatory, and must be the same on every server of the site.
- At the deployment, clear the HTML renders of the blocks (`php bin/console austral:cache:rebuild --render`) and the HTTP cache: the HTML they hold has URLs without signature. The cached trees are built again without action (format `v3`). Delete `public/thumbnail` only after that.
- An `ImageUrlGenerator` created by hand, or declared again in your services, needs the new last argument `$thumbnailSigner` (`'@Austral\EntityFileBundle\File\Link\ThumbnailSigner'`): without it, the URLs of the sizes have no valid signature.

### Videos and embeds

A video is a URL (YouTube, Vimeo, HLS or file), never HTML: the upgrade keeps the `src` of the iframes of 3.1. An HLS stream or a video file is a path of the site or an https URL on a host of `embed.allowed_hosts`: add the host of your media or CDN, or these videos are `null`. An embed is an https URL on a host of `embed.allowed_hosts`.

### Administration: editor added by the Admin of the owner

In 3.1, `Listener\FormListener` added the editor of the blocks to the form of every entity with blocks. In 4.0 the Admin of the entity adds one editor by area, where it wants it:

```diff
  public function configureFormMapper(FormMapper $formMapper): void
  {
    $formMapper->add(TextField::create('name'));
+   $formMapper->addFieldset('content', 'fieldset.content')
+     ->add(ContentBlockField::create('master'));
  }
```

```php
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
```

> **Warning:** without `ContentBlockField`, the form of the entity has no editor: nothing fails, the blocks cannot be edited. List the entities that implement `ComponentsInterface` and check each Admin.

For a translated entity, the option `owner` chooses whose blocks are edited: `auto` (default: the object when it carries blocks, else its current translation), `object`, `translation` (see the README).

The modules keep the paths of 3.1: `navigation`, `content-block/editor`, `content-block/library` (`content-block/guideline` is removed). The module `navigation` edits the `Navigation` entity (it listed the libraries with `isNavigationMenu`). Two page modules are new: `content-block/cache` (button "Clear the cache of the blocks") and `content-block-preview` (preview of a block). Create the roles and give them to the groups:

```bash
php bin/console austral:admin:roles --dry-run
php bin/console austral:admin:roles
```

The modules are changed or disabled in `austral_admin.modules` (the parameters `austral.admin.modules.content_block_bundle.*` are removed).

A field type of the application needs a `FieldFormBuilderInterface` for its admin form, otherwise its value is edited as a text (see the README, "Field forms").

Only a `wysiwyg` value is cleaned by the HTML sanitizer when it is saved. In 3.1 every value (`content`) was cleaned, so a URL or a text could be stored with HTML entities (`&amp;`); the values of 4.0 are stored as typed and escaped by Twig.

The scripts of the editor are built with the administration: run `npm run build` (the `encore.mjs` of the bundle is detected by admin-bundle).

The category of a component is chosen among `austral_content_block.categories`. The categories of 3.1 (`default`,
`custom` by default) are not in the default list: a component keeps its category (it stays a choice of its form and is
saved unchanged), but the panel "add a block" shows its raw name. Declare them with a label, or change the category of
the components:

```diff
  # config/packages/austral_content_block.yaml
  austral_content_block:
-   editor_component:
-     categories: [default, custom]
+   categories:
+     default: { label: Default }
+     custom: { label: Custom }
```

The keyname of a component, a library or a navigation is optional in the admin: without keyname, it is made from the
name when the entity is saved, unique among the entities of its class (`-2`, `-3`…).

#### From an earlier 4.x-dev

| Earlier 4.x-dev | 4.0 |
|-----------------|-----|
| JSON channels: a date is `{"date": "2026-05-01 00:00:00.000000", "timezone_type": 3, "timezone": "UTC"}` | `"2026-05-01T00:00:00+00:00"` (`DATE_ATOM`): change the clients of the API |
| `breakpoints`: `lg` always the first | the order of the project when it writes `lg`; `xs`, `sm`, `md` before the default `lg` otherwise. Any other name smaller than `lg`: write `lg` after it |
| `/austral-admin/navigation/new` with domain-bundle | `/austral-admin/navigation/{domain}/new` (libraries too); the attribute `DomainFilter` on `Library` and `Navigation` is no longer needed |
| `duplicate()` copies an entity without its blocks | with its blocks: remove the code that copied them |
| `EditorComponent::setSlots()`, column `slots` | a group field with the option `slot` by slot (see [Slots of the layout blocks](#slots-of-the-layout-blocks)); the Doctrine migration drops the column |
| `Bridge\Admin\Model\SlotModel` | removed |
| `ValueFormFactory::addForms(FormBuilderInterface $builder, $fields, $block, $state, $parent, $row)` | `addFields(FormMapper $mapper, $fields, $block, $state, $parent, $row)`, then `listen(FormBuilderInterface $builder, $fields)` on the form built from the mapper |
| `ContentBlockBlockType`, `ContentBlockRowType`, `ContentBlockStylesType`, `StyleAxesType`: children added to the Symfony builder | parent `AustralFormType`, children from the option `mapper` (a `FormMapper`) |
| the values of a block: a `FormType` child `values` | an `AustralFormType` child `values` (block prefix `austral_content_block_values`); styles, anchor and CSS class in the fieldset `settings` (position `right`) |
| icon buttons `<button class="content-block-icon-button">` with an `Austral:Picto` | macro `icon_button(label, picto_name, attrs, color)` of the form theme: an icon-only `Austral:Button` |
| the panels and the blocks of the editor: markup of the bundle (`hidden` panels) | `Austral:Aside`, `Austral:Card`, `Austral:Tiles`, `Austral:Tag`, `Austral:Button` of design-bundle |
| `Library` and `Navigation`: keyname required (root users) | optional, generated from the name when saved |

```diff
- $this->valueForms->addForms($builder->get('values'), $fields, $block, $state);
+ $this->valueForms->addFields($valuesMapper, $fields, $block, $state);
+ // in buildForm(), once the form is built from the mapper:
+ $this->valueForms->listen($builder->get('values'), $fields);
```

> **Warning:** an override of `@AustralContentBlock/admin/form/content-block-editor.html.twig` written for an earlier
> 4.x-dev does not fail: the editor loses its markup read by `content-block-editor.js`. Start again from the template of
> the bundle.

> **Note for the CI of a fork:** PHPStan on the test suite of the bundle may need more memory: `vendor/bin/phpstan analyse --memory-limit=1G`.

### Administration: phone of a link

The phone of a link (field `button`) is a `PhoneField` of form-bundle: update austral/form-bundle and
austral/design-bundle with it. The number typed stays in `link_phone`; the international number (E.164) and its country
(iso2) are stored in the data of the value (`phoneFull`, `phoneCountry`): no migration. The `tel:` of a link uses the
international number when it matches the number typed; the links saved before keep the number typed until they are
saved again. A builder of the application that extends `LinkFieldFormBuilder` must not add fields named `phoneFull` or
`phoneCountry` to the form of a value (`LogicException`).

### Administration: name and alternative text of the files

The name of the file and the alternative text of the image of a value (`imageReelname`, `imageAlt`, `fileReelname`,
stored in its data) are no longer added by `MediaFieldFormBuilder` and `LinkFieldFormBuilder`: entity-file-bundle adds
them to the modal of the editor of the file from `#[UploadParameters]` of `ComponentValue` (`virtualNameField`,
`altField`), and design-bundle shows them in the modal of the upload field. A builder of the application that extends
them and added these inputs or the modal `popup-editor-<field>` can remove them (an input kept is not duplicated).

### Structured data (seo-bundle)

With seo-bundle, a field of a component has a role in the structured data (JSON-LD) of its page: see the README,
"Structured data (seo-bundle)".

- `EditorComponentTypeInterface` gets `getJsonLdRole(): ?string` and `setJsonLdRole(?string $jsonLdRole): static`. A
  class of the application that extends `EditorComponentType` has nothing to do; a class that implements the interface
  without extending it must add the two methods and the column.
- The column `json_ld_role` (`VARCHAR(32) NULL`) is added to `austral_content_block_editor_component_type` (mapped
  superclass: the skeleton of the application does not change). The bundle has no migration: generate it in the
  application.

```bash
php bin/console doctrine:migrations:diff
# check the migration: one ALTER TABLE ... ADD json_ld_role VARCHAR(32) DEFAULT NULL
php bin/console doctrine:migrations:migrate
```

### Description of the components

A component has a description: what it is for, in a few sentences (500 characters at most). It is typed in the form of
the component (with its translations in the other languages of the interface of the admin, in the column
`translations`), shown to the editors in the panel "add a block" and given to the AI by the MCP catalogue
(`content_block_components`). See the README, "The components".

- `EditorComponentInterface` gets `getDescription(): ?string`, `setDescription(?string $description): static` and the
  constant `DESCRIPTION_MAX_LENGTH`. A class of the application that extends `EditorComponent` has nothing to do; a
  class that implements the interface without extending it must add the two methods and the column.
- The column `description` (`VARCHAR(500) NULL`) is added to `austral_content_block_editor_component` (mapped
  superclass: the skeleton of the application and the recipe do not change). The bundle has no migration: generate it
  in the application. The existing components have no description (`NULL`): write one for each component.

```bash
php bin/console doctrine:migrations:diff
# check the migration: one ALTER TABLE ... ADD description VARCHAR(500) DEFAULT NULL
php bin/console doctrine:migrations:migrate
```

### Structure of the bundle

The bundle follows the structure recommended by Symfony: `src/`, `config/` and `translations/` at the root of the package (`AustralContentBlockBundle::getPath()`). The `Resources/` folder is removed. A template of the bundle overridden in `templates/bundles/AustralContentBlockBundle/` for 3.1 (`Admin/…`) is no longer used.

> **Warning:** an override of a template or a class of 3.1 does not fail: it is silently ignored. Search your project for `AustralContentBlockBundle/` in `templates/bundles/` and for the classes removed above.

## Protected helper methods are no longer static

These protected methods are now instance methods:

- `AbstractFieldType::text()`, `stringData()` and `immutableDate()`
- `AbstractFieldFormBuilder::options()`, `subOptions()`, `dataAccessors()` and `dataValueAccessors()`

A subclass that overrides one of them must declare it without `static` (PHP refuses a static method that overrides a non-static one). A call through `self::` or `static::` from an instance method still works; prefer `$this->`.

```php
// Before
protected static function viewBox(string $path): string

// After
protected function viewBox(string $path): string
```
