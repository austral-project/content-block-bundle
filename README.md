# Austral Content Block

[![Version](https://img.shields.io/packagist/v/austral/content-block-bundle?label=version)](https://packagist.org/packages/austral/content-block-bundle)
[![CI](https://github.com/austral-project/content-block-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/content-block-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/content-block-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/content-block-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/content-block-bundle)](LICENSE)

Content blocks for the pages of an Austral site. An entity (a page, a service…) carries blocks in named areas (`master`, `description`…). Each area holds containers; a container holds blocks, libraries and layout blocks; a layout block has named slots that hold other blocks. A block is an instance of a component model (`EditorComponent`) with its values. A library is a reusable fragment placed by reference; a navigation is a menu called from the layout. The bundle renders the blocks with the Twig templates of the project, on several channels (website, email…), or as JSON.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

> **Rewrite in progress.** The 4.x branch is rewritten in steps. This version contains the entities, the database schema, the configuration, the rendering engine (Twig functions, field types, data providers, styles, placement rules), the cache of the blocks and the administration. The hookup in website-bundle is not done yet.

## Requirements

- PHP 8.4 or higher, with the `filter` extension
- Symfony 7.4, with TwigBundle
- Doctrine ORM 3
- austral/contracts, austral/entity-bundle, austral/entity-file-bundle, austral/entity-translate-bundle and austral/cache-bundle 4 (register `AustralCacheBundle` to use the cache of the blocks)
- austral/admin-bundle, austral/design-bundle, austral/form-bundle, austral/list-bundle and austral/filter-bundle 4, symfony/form, symfony/security-core and symfony/validator (the administration, `src/Bridge/Admin/`, loaded when `AustralAdminBundle` is registered)
- Node.js and Webpack Encore to build the administration (see admin-bundle)
- Optional:
  - austral/domain-bundle 4: libraries and navigations by domain;
  - austral/graphic-items-bundle 4: the field type `graphicItem` and the picto of a component;
  - austral/seo-bundle 4: the internal links (an implementation of `Austral\Contracts\Link\LinkResolverInterface`) and
    the structured data (JSON-LD) of the blocks (see [Structured data (seo-bundle)](#structured-data-seo-bundle)).;
  - austral/mcp-bundle 4, with the administration: the MCP tools of the blocks, and of the component models (option
    `mcp.models`), for the AI of the user (see [MCP tools (mcp-bundle)](#mcp-tools-mcp-bundle)).

## Installation

```bash
composer require austral/content-block-bundle
```

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\ContentBlockBundle\AustralContentBlockBundle::class => ['all' => true],
];
```

Create the eight entities of the application from the skeletons of `src/Skeleton/Entity/` (namespace `App\Entity\Austral\ContentBlockBundle\`):

| Entity | Table |
|--------|-------|
| `Component` | `austral_content_block_component` |
| `ComponentValue` | `austral_content_block_component_value` |
| `EditorComponent` | `austral_content_block_editor_component` |
| `EditorComponentType` | `austral_content_block_editor_component_type` |
| `Library` | `austral_content_block_library` |
| `LibraryTranslate` | `austral_content_block_library_translate` |
| `Navigation` | `austral_content_block_navigation` |
| `NavigationTranslate` | `austral_content_block_navigation_translate` |

Keep `auto_mapping: true` in `doctrine.orm` (the default of the recipe of Doctrine): without it, Doctrine does not read the index of the blocks (owner, area) and the unique index (keyname, domain) of the libraries and the navigations, and they are missing in the migration.

Then update the database schema:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

To upgrade a 3.1 site, do not run these commands first: follow [UPGRADE-4.0](UPGRADE-4.0.md). The data is converted by [austral/upgrade-bundle](https://github.com/austral-project/upgrade-bundle) before the Doctrine migration.

## Configuration

All the keys are optional. The values below are the defaults, except the `email` channel, the `App` namespace, the `border` axis, the areas and the sanitizer, given as examples:

```yaml
# config/packages/austral_content_block.yaml
austral_content_block:
  entities:                       # classes of the application, by name
    component: App\Entity\Austral\ContentBlockBundle\Component
    # component_value, editor_component, editor_component_type, library, library_translate,
    # navigation, navigation_translate
  channels:                       # render channels, by name; "web" is always there
    web: { format: html, label: content_block.channels.web }
    email: { format: html, label: Email }
  template_root: content-block/   # folder of the templates of the components, relative to templates/
  template_namespaces: [App]      # Twig namespaces allowed in the templates of the components (AustralContentBlock always)
  breakpoints:                    # from the smallest to the largest, names used by the CSS classes; the widths stay in the SCSS
    lg: { label: content_block.breakpoints.lg }
  categories:                     # categories of the EditorComponents, by name
    container: { label: content_block.categories.container }
    slider: { label: Sliders }    # (example) a category of the project
  title_tags: [h1, h2, h3, h4, h5, h6, p, span]  # tags offered for the option "tags" of a field "title"
  areas:                          # areas of the content blocks by short class name of the owner; "master" always
    Page:
      sidebar: ~                  # without limits (a list of names also works: Page: [sidebar, footer])
      hero: { containers: [hero-banner], max: 1, auto: hero-banner }
  style_axes:                     # catalogue of the style axes
    align: { responsive: true, values: [left, center, right] }
    border: { responsive: false, values: [none, thin] }
    visibility: { enabled: false }
  layout_max_depth: 2             # maximum depth of the layout blocks placed in each other
  cache:
    enabled: false                # cache of the blocks (also needs austral_cache.enabled); the Flex recipe writes true
  embed:
    allowed_hosts:                # hosts of the field types "embed" and "video"
      - www.youtube.com
      - vimeo.com
  wysiwyg:
    sanitizer: html_sanitizer.sanitizer.app.content   # null: the rule "html" of entity-bundle
  mcp:
    models: false                 # the MCP tools of the component models (with mcp-bundle and admin-bundle)
```

- `entities`: the interfaces of the bundle (`ComponentInterface`, `LibraryInterface`…) are resolved to these classes (`resolve_target_entities`, added by `prepend()`).
- `channels`: a channel has a format, `html` (the Twig templates of the components) or `json` (no template, the tree is serialised), and a label for the admin (a translation key or a text, the name by default). The default `web` channel is always kept; a project adds its own channels or changes `web`. Names: lowercase letters, digits, `_` and `-`, starting with a letter.
- `template_root`: a relative folder without `..`; a trailing `/` is added.
- `template_namespaces`: the Twig namespaces (with or without `@`; letters, digits and `_`) that a template stored in the database may use. `AustralContentBlock` is always allowed. Default: `[AustralContentBlock]`.
- `breakpoints`: merged with the default `lg` ("Desktop"). Their order is the one of the cascade, from the smallest to the largest: a project that writes `lg` gives the order (`{ tablet: ~, lg: ~, wide: ~ }`); otherwise `xs`, `sm` and `md` are put before `lg`, the other names after it. A name cannot be `base`: `base` is the key of the value for every width.
- `categories`: the categories of the components (lowercase letters, digits, `_` and `-`), with a label for the admin (a translation key of the domain `austral` or a text, the name by default). Merged with the defaults `container`, `text`, `media`, `layout`, `other` (labels `content_block.categories.<name>`): a project adds a category or changes a label. They are the choices of the category of a component, the groups of the panel "add a block" of the editor and the choices of the categories accepted by a slot.
- `title_tags`: the HTML tags offered in the admin for the option `tags` of a field `title`, as checkboxes, in this order (default `h1` to `h6`, `p`, `span`). Each one is a tag of `Title::TAGS` (`h1` to `h6`, `p`, `span`, `div`, `strong`); the list of the project replaces the default one. The tags checked are saved in this order and the first one is the tag by default; none checked: `h2` to `h6`, `p` and `span`.
- `areas`: the areas other than `master` (always declared) that the Admins give to `ContentBlockField::create()`, by short class name of the owner (letters, digits, `_` and `-`); the lists of several files are added together. They are the choices of the area of a restriction. With `kernel.debug`, the editor of an area that is not declared for its owner (or for its master class, for a translation) throws a `\LogicException`; otherwise a warning is logged and the editor is shown. The page "Configuration status" lists the declared areas and warns about the areas that have blocks but are not declared.
  An area can limit its first level: `containers`, the keynames of the containers it accepts (every container by default; the list of a later file replaces the one of an earlier file), and `max`, their maximum number (no maximum by default). The editor offers only these containers and hides its buttons "add" and "duplicate" when the area is full; the server checks a container added or moved again. The containers already in the area are not checked: a limit added later does not block the save. `containers` does not reserve a container to the area: to refuse it in the other areas, add a restriction to its component (see [Placement rules](#placement-rules)).
  `auto` is the keyname of a container that the editor adds to the area when it has none (one of its `containers` when they are given): a new block, first, saved with the owner, when the component exists, can be placed there and the area is not full. This block cannot be removed, moved or duplicated (the server refuses a submission without it); it can still be disabled, and its content edited. The first container of this keyname at the first level of the area is this block.
- `style_axes`: merged with the default axes, key by key. A project adds an axis, changes the values of a default axis (the other keys are kept), or removes a default axis with `enabled: false`. An enabled axis without values is refused (`values: []` included). The default axes:

  | Axis | Responsive | Values |
  |------|------------|--------|
  | `appearance` | no | `solid`, `outline`, `link` |
  | `color` | no | `primary`, `secondary`, `tertiary` |
  | `size` | yes | `xs`, `sm`, `md`, `lg`, `xl` |
  | `align` | yes | `left`, `center`, `right` |
  | `spacing` | yes | `none`, `xs`, `sm`, `md`, `lg`, `xl` |
  | `width` | yes | `content`, `full-content`, `full-screen` |
  | `background` | no | `transparent`, `color`, `image` |
  | `ratio` | yes | `square`, `landscape`, `widescreen`, `portrait`, `story` |
  | `fit` | yes | `cover`, `contain` |
  | `orientation` | yes | `horizontal`, `vertical` |
  | `visibility` | yes | `visible`, `hidden` |

- `layout_max_depth`: 1 minimum.
- `cache.enabled`: the cache of the blocks (see [Cache](#cache)). It is used only when `austral_cache.enabled` is also `true` and `AustralCacheBundle` is registered.
- `embed.allowed_hosts`: host names only (no scheme, path, port or wildcard). The list replaces the default one: `www.youtube.com`, `youtube.com`, `youtu.be`, `www.youtube-nocookie.com`, `youtube-nocookie.com`, `vimeo.com`, `player.vimeo.com`, `www.google.com`, `www.openstreetmap.org`. It is also the list of the hosts of the HLS streams and video files given by an https URL: add the host of your media or of your CDN.
- `mcp.models`: `true` adds the MCP tools that read, create and change the component models (see [Component models](#component-models)). Used only when `AustralMcpBundle` and `AustralAdminBundle` are registered. Default `false`: no tool of the models.
- `wysiwyg.sanitizer`: the service id of a `Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface` (for example one of `framework.html_sanitizer.sanitizers`) used to clean the wysiwyg texts at render. Default `null`: the rule `html` of entity-bundle.

The values are exposed as container parameters: `austral_content_block.channels`, `.template_root`, `.template_namespaces`, `.breakpoints`, `.categories`, `.title_tags`, `.areas` (names of the areas), `.area_limits` (the areas that have limits), `.style_axes`, `.layout_max_depth`, `.cache.enabled`, `.embed.allowed_hosts`, and `austral.entity.content_block.<name>.class` for each entity.

The images of the `EditorComponent` and `LibraryTranslate` entities use the upload rule `editor_component` of entity-file-bundle (8M, JPEG, PNG, GIF, SVG): change it in `austral_entity_file.uploads.editor_component`. The image of a value (`ComponentValue`) uses the default rule `default_image` of entity-file-bundle: public. The file of a value (the documents) uses the rule `content_block_file` of the bundle (100M, the MIME types of `default_file`), **private**: it is stored in `austral_entity_file.private.path` and sent by entity-file-bundle after a vote on `AUSTRAL_FILE_ACCESS`. The bundle answers the event `austral.entity_file.file_owner` with the owner of the block (and its master for a translation). With seo-bundle (voter `AUSTRAL_FILE_ACCESS`), a document of a block is open to everyone when the page that carries the block has a published and public URL; when this URL is protected, the rules of the page apply (its role, or its password once unlocked); for a draft, an unpublished URL or a page without URL, only the users with the role `austral_entity_file.private.access_role` of entity-file-bundle open it. A translation is judged on the URL of its own language. A document of a library or a navigation is open to everyone, even when the library or the navigation is placed on a protected page. Without seo-bundle (or another voter of the application), only the users with `austral_entity_file.private.access_role` can open them: keep the documents public in this case:

```yaml
# config/packages/austral_entity_file.yaml
austral_entity_file:
  uploads:
    content_block_file:
      visibility: public
```

After a change of the visibility, move the files already sent with `php bin/console austral:entity-file:visibility` (see the README of entity-file-bundle).

## Usage

### An entity with blocks

An entity that carries blocks implements `ComponentsInterface` with `EntityComponentsTrait`. Its blocks are attached by its short class name and its id (no foreign key), grouped by area:

```php
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;

class Page extends Entity implements ComponentsInterface
{
  use EntityComponentsTrait;

  // Optional: the render channel of the entity, "web" by default
  public function getContentBlockChannel(): string
  {
    return 'email';
  }
}
```

The trait adds the column `components_updated`. The blocks are not a Doctrine association of the entity: they are read by the loader of the bundle (`austral.content_block.loader`) when they are rendered.

Three cases:

1. A classic entity implements `ComponentsInterface`: its blocks.
2. A translation entity (`TranslateChildInterface`) implements it: blocks by language. A translation passed to the render is used as is. A master (`TranslateMasterInterface`) that is not itself an owner renders the blocks of its current translation (`getTranslateCurrent()`; the referent translation when there is no current one, or when the current one is a new translation not saved yet).
3. The master and its translations both implement it: blocks shared by the languages on the master, blocks by language on the translations. Give them different area names. When both have blocks in the same area, the object passed wins (the master first): its translation is used only when the master has no block in this area.

The blocks are attached to the exact entity, never copied between a master and its translations. Deleting an entity deletes its blocks, and deleting a master deletes the blocks of its translations.

### Rendering

```twig
{{ austral_content_block(page) }}                              {# area "master" #}
{{ austral_content_block(page, 'description') }}
{{ austral_content_block(emailTemplate, 'master', {channel: 'email', locale: 'fr', extra: {recipient: user}}) }}
{{ austral_library('footer-contact') }}
{{ austral_navigation('header') }}
```

- `austral_content_block(object, area = 'master', options = {})`: the blocks of an area of an object, in its containers. Nothing when the object is `null` or has no block in the area.
- `austral_library(keyname, options = {})` and `austral_navigation(keyname, options = {})`: a library or a navigation called from a layout, loaded on demand. The one of the current domain is chosen (with domain-bundle), then the one of its site for the domain of a language, then the one shared by all the domains, then the one without domain; then its translation in the language of the render (the referent one without it). Nothing (and a notice in the logs) when it does not exist. A library called from a layout does not need `accessibleInContent` (that flag is for the libraries placed in the content).
- Options: `channel` (the channel of the owner by default, `web` for a library or a navigation; a channel that is not configured throws an `UnknownChannelException`), `locale` (the one of the request by default, the default locale of the kernel without request), `extra` (values given to the templates and to the data providers: the recipient of an email…), `cache` (`false`: the cache of the blocks is not used, for a preview).

The links of a navigation have `isCurrent` set when their URL is the one of the current request (same host, path without query nor fragment): print `aria-current="page"` in their templates.

From PHP, the public service `austral.content_block.renderer` (`ContentBlockRenderer`) has `renderObject()`, `renderLibrary()` and `renderNavigation()` with the same arguments. `austral.content_block.loader` (`ComponentLoader`) loads the trees of the blocks of several owners in two queries; `austral.content_block.library_loader` (`LibraryLoader`) loads a library or a navigation by keyname.

The other Twig helpers:

| Helper | |
|--------|---|
| `austral_content_block_image_url(image, type = 'original', mode = 'resize', width = null, height = null)` | URL of a size of an image (`Image` value): type `original` or the name of a cropper, mode `resize` or `crop`; the URL of the original when the type or the mode is not valid |
| `austral_content_block_object(reference)` | the entity of a field `object` (`ObjectRef`), `null` when it is not an enabled target |
| `austral_content_block_objects(references)` | the entities of a field `objects`, in their order |
| `\|austral_content_block_wysiwyg` | a wysiwyg text cleaned by the HTML sanitizer, its internal links resolved |

`austral_content_block_image_url()` signs each URL: entity-file-bundle renders a new thumbnail only for a signed address (see "Signed thumbnails" in its README). Do not replace the size in a URL already given, and do not build a URL from `image.urlPattern`.

> **Warning:** never give to `austral_content_block_image_url()` a type, a mode or a size read from the request without checking it against a closed list: the site would sign any size asked by a visitor.

### Templates

The template of a component is set on its `EditorComponent`, one by channel:

```php
$model->setTemplate('web', 'title/title.html.twig');              // templates/content-block/title/title.html.twig
$model->setTemplate('email', 'title/title.email.html.twig');
$model->setTemplate('web', '@App/blocks/title.html.twig');        // needs App in template_namespaces
$model->setTemplate('app', true);                                 // a channel of format json: no template
```

- A block is rendered on a channel only when its component has a template (or `true`) for this channel: the template is the permission. The blocks of a library or a navigation are filtered the same way.
- A path without namespace is relative to `template_root` (`templates/content-block/` by default). A path `@Namespace/…` is used as is when its namespace is in `template_namespaces`.
- Refused before Twig looks for it: a namespace not allowed, `..`, `\`, `:`, a null byte or a control character, an absolute path, an extension other than `.twig`. The template of a `Library` or a `Navigation` (its `templatePath`) follows the same rules; without it, the wrapper of the bundle is used.
- A missing or refused template renders the fallback template, and the error is logged. The fallback template prints an HTML comment with `kernel.debug`, and nothing otherwise. A container whose template is missing therefore drops its blocks outside debug.

The bundle ships only wrappers and the default container, in `templates/`:

| Template | Variables |
|----------|-----------|
| `area/area.html.twig` | `tree`, `area`, `content`, `channel`, `context` |
| `slot/slot.html.twig` | `block` (the layout block), `slot`, `content`, `channel`, `context` |
| `library/library.html.twig`, `navigation/navigation.html.twig` | the variables of a block |
| `container/default.html.twig` | the variables of a block (the default container created by the upgrade from 3.1) |
| `fallback/fallback.html.twig` | the variables of a block |

For each wrapper, `<name>/<name>.<channel>.html.twig` is used when it exists (a table for an email…), then `<name>/<name>.html.twig`. Override them in `templates/bundles/AustralContentBlockBundle/` (for example `templates/bundles/AustralContentBlockBundle/area/area.email.html.twig`).

Variables of the template of a block:

| Variable | |
|----------|---|
| `block` | the block (`Tree\Block`): `id`, `type`, `keyname`, `name`, `variant`, `values`, `styles`, `anchor`, `cssClass`, `block.style('align', 'lg')`… |
| `values` | the values of its fields, by keyname of the field: every field has its key, `null` without value |
| `data` | the result of its data provider, `[]` without |
| `classes` | the classes of its styles and its free CSS class, in one string |
| `styles` | its style values by axis, then by breakpoint (`{align: {base: 'center', lg: 'left'}}`) |
| `anchor` | its `id` attribute, or `null` |
| `content` | the HTML of the blocks it contains (container, library, navigation), safe |
| `slots` | the HTML of each slot of a layout block, by name of the slot, safe |
| `channel` | the channel of the render |
| `context` | the `RenderContext`: `channel`, `format`, `locale`, `owner`, `request` (null for an email), `extra`, `debug`, `getRecipient()` |

```twig
{# templates/content-block/title/title.html.twig #}
<div{% if anchor %} id="{{ anchor }}"{% endif %} class="block-title {{ classes }}">
  {% if values.title %}<{{ values.title.tag }}>{{ values.title.text }}</{{ values.title.tag }}>{% endif %}
  {{ values.text|austral_content_block_wysiwyg }}
  {% if values.link and values.link.href %}
    <a href="{{ values.link.href }}"{% if values.link.target %} target="{{ values.link.target }}" rel="{{ values.link.rel }}"{% endif %}>{{ values.link.label }}</a>
  {% endif %}
</div>
```

```twig
{# a layout block #}
<div class="grid {{ classes }}"><div>{{ slots.left ?? '' }}</div><div>{{ slots.right ?? '' }}</div></div>
```

On a channel of format `json`, the functions return the tree as JSON (safe in an HTML page): for each block `id`, `type`, `keyname`, `variant`, `values` (the wysiwyg texts cleaned), `data` (the data of the provider), `styles`, `classes`, `anchor`, `cssClass`, `blocks`, `slots`. Every date of `values` and `data` is in ISO 8601 (`DATE_ATOM`: `2026-05-01T00:00:00+00:00`), as `start` and `end` of a `period`.

### Field types and values

The type of a field (`EditorComponentType::getType()`) gives the value of `values.<keyname>`:

| Type | Value | Options |
|------|-------|---------|
| `title` | `Value\Title` (`text`, `tag`) | `tags` (default `h2` … `h6`, `p`, `span`; a stored tag out of the list becomes the first one) |
| `text` | string | |
| `textarea` | string (print it with `\|nl2br` after escaping) | |
| `wysiwyg` | `Value\RichText` (print it with `\|austral_content_block_wysiwyg`) | |
| `code` | `Value\Code` (`code`, kept as it is typed, `language`): `<pre><code class="language-{{ values.code.language }}">{{ values.code.code }}</code></pre>` | `languages` (default: all of `Value\Code::LANGUAGES`; a stored language out of the list becomes the first one) |
| `email` | `Value\Link` of type `email` (`mailto:`), `null` when the address is not valid | |
| `phone` | `Value\Link` of type `phone` (`tel:`, `label` the number typed) | |
| `url` | `Value\Link` of type `external` | |
| `number` | int or float, `null` out of `min` / `max` | `min`, `max`, `step` |
| `date`, `time`, `datetime` | `\DateTimeImmutable` | |
| `period` | `Value\Period` (`start`, `end`) | |
| `color` | `Value\Color` (`hex`, its hexadecimal code, also when printed: `style="color: {{ values.color }}"`) | `palette` (hexadecimal codes offered first by the color picker) |
| `choice` | `Value\Choice` (`values`, `labels`, `value`, `label`, `has()`); a value out of the choices is ignored | `choices`, `multiple`, `expanded` |
| `switch` | bool, `false` without value | |
| `image` | `Value\Image` (`url`, `alt`, `name`, `extension`, `isSvg()`) | |
| `file` | `Value\File` (`url`, `name`, `extension`) | |
| `video` | `Value\Video` (`provider` youtube, vimeo, hls or file, `url`, `id`, `embedUrl`, `thumbnail`, `title`, `ratio`, `isEmbedded()`) | `ratio` |
| `embed` | `Value\Embed` (`url`, `host`, `title`, `ratio`) | `ratio` |
| `object` | `Value\ObjectRef` (`class`, `id`): load it with `austral_content_block_object()` | `entityClass` |
| `objects` | list of `Value\ObjectRef`, each once, in the order of the choices of the editor | `entityClass`, `max` |
| `button` | `Value\Link` (`type`, `href`, `label`, `target`, `rel`, `title`, `anchor`, `picto`) | |
| `address` | `Value\Address` (`street`, `complement`, `postcode`, `city`, `country`, `latitude`, `longitude`, `ratio`, `getLines()`, `hasCoordinates()`) | `ratio` |
| `list` | list of rows, each row the values of the child fields by keyname | `min`, `max` |
| `group` | the values of the child fields by keyname (its first row) | `direction` (`row` or `col`: the layout of its children in the editor of the admin), `slot`, `accepts` (a slot of a layout block, see [Placement rules](#placement-rules)) |
| `separate` | no value, no key (a title in the editor of the admin) | |
| `graphicItem` | `Bridge\GraphicItems\GraphicItem` (`keyname`): `<twig:Austral:GraphicItem keyname="{{ values.picto.keyname }}"/>` (with graphic-items-bundle) | |

- A field hidden by the variant of the block, a field of an unknown type, or a field with invalid options gives `null` (logged). Options that a type does not define are ignored.
- Link types are a closed list: `internal`, `external`, `file`, `phone`, `email`. An unknown type gives no link. An external URL is http(s), protocol relative (made https), a path or an anchor, never `javascript:` or `data:`. A phone link is `tel:` and the international number of the value (data `phoneFull`, E.164) when it is the number typed (its digits end with the digits typed, without the leading zeros), otherwise the digits of the number typed (a leading `+` kept). `target` is only `_blank`, with `rel="noopener noreferrer"`.
- `title`, `text` and the other strings are printed with the escaping of Twig. Never use `|raw` on a value.

#### A field type of the application

A field type implements `Austral\ContentBlockBundle\Field\FieldTypeInterface`, or extends `AbstractFieldType`:

```php
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class RatingType extends AbstractFieldType
{
  public static function getName(): string
  {
    return 'rating';                                     // stored in EditorComponentType::type
  }

  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('max', 5)->setAllowedTypes('max', 'int');
  }

  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): mixed
  {
    return min((int) $value->getContent(), $context->option('max'));
  }
}
```

- With `autoconfigure: true` (the default of the services of Symfony), the class is tagged `austral_content_block.field_type`; otherwise add the tag. A type is found by its name.
- `resolve()` returns a scalar, a `\DateTimeImmutable`, a value object, an array of them or `null`: never an entity nor a service (the tree is serialisable), no HTTP call, no query.
- `isDynamic()`: `true` when the value depends on the request; `hasValue()`: `false` for an element of the admin only; `normalize()`: normalises a value before it is saved (called by the admin when the form is submitted), throws `InvalidFieldValueException`. Its admin form is given by a `FieldFormBuilderInterface` (see [Field forms](#field-forms)); without one, the value is edited as a text.

### Data providers

A dynamic block (latest articles, contact form, list of the members…) gets data at each render from a data provider. Its component names it (`EditorComponent::setDataProvider('list-services')`); its values are the parameters of the provider; the result is the variable `data` of its template.

```php
use Austral\ContentBlockBundle\DataProvider\DataProviderInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;

final class ServicesProvider implements DataProviderInterface
{
  public function __construct(private readonly ServiceRepository $services) {}

  public static function getName(): string
  {
    return 'list-services';
  }

  public function provide(Block $block, RenderContext $context): array
  {
    return ['services' => $this->services->findLatest((int) ($block->values['nb_element'] ?? 3), $context->owner)];
  }
}
```

- With `autoconfigure: true`, the class is tagged `austral_content_block.data_provider`; otherwise add the tag.
- It is called at every render, never cached. `RenderContext` gives the channel, the format, the language, the owner of the blocks (`null` for a library or a navigation), the request (`null` for an email or the command line) and the `extra` values of the caller.
- An unknown data provider gives `data = []` and a warning in the logs.

A data provider that lists objects (latest articles, events of a category…) can also give them **without rendering** the block, for the structured data of the page (the `ItemList` of seo-bundle, written in the `<head>`, before the blocks are rendered). It implements the optional contract `DataProvider\ItemListDataProviderInterface`:

```php
use Austral\ContentBlockBundle\DataProvider\ItemListDataProviderInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;

final class LatestNewsProvider implements ItemListDataProviderInterface
{
  public function __construct(private readonly NewsRepository $news) {}

  public static function getName(): string
  {
    return 'latest-news';
  }

  public function provide(Block $block, RenderContext $context): array
  {
    return ['news' => $this->items($block, $context, (int) ($block->values['nb_element'] ?? 3))];
  }

  public function items(Block $block, RenderContext $context, int $limit): iterable
  {
    return $this->news->latest($context->locale, min($limit, (int) ($block->values['nb_element'] ?? 3)));
  }
}
```

- `items()` receives what `provide()` receives, and the most objects used (at least 1). It gives the objects the block shows, in the same order, and renders nothing.
- Implementing the contract is the opt-in: every block of the page whose data provider implements it gives its objects. Return an empty iterable for a block that must not count.
- It should not throw: an exception is logged and the block is ignored.
- `DataProviderRegistry::items($block, $context, $limit)` calls it; it returns `null` for a block without data provider, with an unknown one, or with one that does not implement the contract.

### Targets: objects and internal links

An entity is chosen in a field `object` / `objects`, loaded by the templates and resolved as an internal link only when it has the attribute `ContentBlockTarget`. Closed by default: without the attribute, nothing.

```php
use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;

#[ContentBlockTarget(label: 'pages.name', object: true, link: true, orderBy: 'position', orderType: 'ASC', enabledProperty: 'isPublished')]
class Page extends Entity implements …
```

| Option | Default | |
|--------|---------|---|
| `label` | `null` | translation key (domain `austral`) of the entity in the admin |
| `object` | `true` | can be chosen in the fields `object` and `objects` |
| `link` | `true` | can be the target of an internal link |
| `orderBy` | `null` | property sorting the list of the admin |
| `orderType` | `ASC` | `ASC` or `DESC` |
| `repositoryMethod` | `null` | method of the repository giving the list of the admin |
| `enabledProperty` | `null` | bool property of an entity that can be disabled: a disabled entity is neither loaded nor resolved as a link |

- A translated entity carries the attribute on its **master**; its current translation is used at render.
- `enabledProperty` is read with `get<Property>()`, `is<Property>()` or `<property>()` on the entity, then on its current or referent translation. When no such method exists on the class nor on its translation class, a `LogicException` is thrown when the targets are read.
- The key of an object chosen (data `objectId`, each of `objectIds`) is the one that the admin writes: the id alone when the field has the option `entityClass`, `<short class name>:<id>` otherwise. Any other key (`Page:12` in a field of the class `Page`, `Page::12` of 3.x) is ignored, with a warning in the logs: write the same keys in your installers and your fixtures.

In the admin, the entities offered by the fields `object` / `objects` and by the selector of the internal links are
those that the current user may choose: every service tagged `austral_content_block.target_scope`
(`Target\TargetScopeInterface`, automatic for the classes of the application) must allow them. An entity already chosen
stays offered: saving the form does not remove it. The links of the website are not concerned. With domain-bundle, a
user restricted to some domains chooses the entities of his domains and those for all the domains
(`Bridge/Domain/DomainTargetScope`).

```php
use Austral\ContentBlockBundle\Target\TargetScopeInterface;

final class PublishedOnly implements TargetScopeInterface
{
  public function isAllowed(object $entity): bool
  {
    return !$entity instanceof Page || $entity->isPublished();
  }
}
```

### Internal links

An internal link is stored unsigned: `link_entity_key` `<Class>:<id>` for a button, and the placeholder `#INTERNAL_LINK_<Class>:<id>#` in a wysiwyg text. When the tree is built, a link to a target with `link: true` becomes a signed placeholder `#INTERNAL_LINK_<ShortClass>:<id>_<signature>#` (HMAC-SHA256 with `kernel.secret`); a link to another class has no URL (`#` in a wysiwyg text). The final HTML or JSON replaces the signed placeholders by the URLs of the `LinkResolverInterface` of the application (seo-bundle), or by `#` when the entity cannot be resolved, is disabled, or there is no resolver.

- The signature is never stored: changing `kernel.secret` or copying the database does not break the links.
- A placeholder written by an editor or a visitor in a text, or returned by a data provider, is not signed: it stays plain text. A signed placeholder found in a stored text becomes `#`.
- In a template, print `link.href` with the default escaping of Twig (`{{ link.href }}`): it keeps the placeholder intact. `|url_encode` and the `js` or `url` escaping strategies break it.

### The selector of the internal links

The internal link of a `button` field, and the internal link inserted in a `wysiwyg` text (button "Internal link" of the toolbar of the editor: on the selected text, or at the cursor with the label of the item), are chosen in the selector of the admin. Its groups (left column: a site, a type of content…) and their items (right column: the first level with the children of its items open, e.g. the home of a site and its pages, the next levels on demand, and a search) come from the providers `Austral\ContentBlockBundle\Link\Selector\LinkSelectorProviderInterface`, read in JSON from the page module `content-block-link-selector`:

- content-block gives one group by target with `link: true` (its id: the short classname; its label: the label of `ContentBlockTarget`), its enabled entities as a flat list (`TargetLinkSelectorProvider`, priority 0);
- a provider with a higher priority replaces a group with the same id (website-bundle: the pages of each site as a tree, with their URL);
- a provider of the application adds its groups. Its class implementing the interface is tagged `austral_content_block.link_selector_provider` (automatic); give a priority with the tag.

The key of an item is the key of the internal link, `<ShortClass>:<id>` of a target with `link: true`: the other items are dropped. A key that no provider knows (`describe()`) is not stored.

```php
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorGroup;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorItem;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorProviderInterface;

final class ServiceLinkSelectorProvider implements LinkSelectorProviderInterface
{
  public function groups(): iterable
  {
    yield new LinkSelectorGroup('Service', 'Expertises', priority: 10);
  }

  public function items(string $group, ?string $parent = null, ?string $search = null): iterable
  {
    foreach ($this->services->find($search) as $service)
    {
      yield new LinkSelectorItem('Service:'.$service->getId(), $service->getName(), $service->getPath());
    }
  }

  public function describe(string $key): ?LinkSelectorItem
  {
    // The label and the URL of a stored key, null when it is not one of its items
  }
}
```

```yaml
services:
  App\ContentBlock\ServiceLinkSelectorProvider:
    tags:
      - { name: austral_content_block.link_selector_provider, priority: 10 }
```

### Videos and embeds

- `video`: a YouTube URL (`watch?v=`, `youtu.be/`, `embed/`, `shorts/`, played with youtube-nocookie.com) or a Vimeo URL on a host of `embed.allowed_hosts`; an HLS stream (`.m3u8`) or a video file (`.mp4`, `.webm`, `.ogv`, `.ogg`, `.mov`) given by a path of the site (`/media/movie.mp4`) or by an https URL on a host of `embed.allowed_hosts`, without `.` or `..` segment. The URL is parsed again when the tree is built; no HTTP call is made at render. The title and the thumbnail are read with oEmbed when the value is saved (`Video\OEmbedResolver`: fixed YouTube and Vimeo endpoints, no private network, no redirection, short timeouts), and stored in the data of the value: the admin reads it again when the URL of a video changes.
- `embed`: an https URL on a host of `embed.allowed_hosts`, without user, password, port, nor `.` or `..` segment (also percent-encoded). `www.google.com` is limited to `/maps/embed` and `/maps/embed/…`. Checked when the value is saved and again when the tree is built. Never raw HTML.

```twig
{% if values.map %}<iframe src="{{ values.map.url }}" title="{{ values.map.title }}" loading="lazy"></iframe>{% endif %}
```

### Styles

The styles of a block give CSS classes, mobile first: `align-center` for the base value, `align-lg-left` from the breakpoint `lg` when the value differs from the lower one. The template gets them in `classes`, and the values in `block.style('align')` and `block.style('align', 'lg')` (the value of the lower breakpoints, then the base value).

- The default value of an axis of the component applies when the block has none. A value out of the values of the axis falls back on the default value. A value that cannot be a CSS class (other than lowercase letters, digits, `_` and `-`) is ignored.
- An axis that is not in `style_axes` (the axes `theme`, `option`, `size`, `layout` imported from 3.1) is kept: its classes are `<axis>-<value>`.
- No detection of the device on the server: the breakpoints are CSS.

```php
$block->setStyle('align', 'center');                // every width
$block->setStyle('align', 'left', 'lg');            // from the breakpoint "lg"
$block->getStyles();                                // ['align' => ['base' => 'center', 'lg' => 'left']]
```

### Placement rules

`Placement\PlacementRules::canPlace()` tells whether a component or a library can be placed at a place (`ParentContext`), with a reason. It is used by the admin: the render does not apply the restrictions. A block is placed only when both sides accept it:

1. the component is enabled and has a template for the channel of the owner;
2. the first level of an area is a container, a container is only at the first level, a block goes in a container or in a slot of a layout block. A slot is a field of type `group` of the layout component with the option `slot` (not in a list): its keyname is the name of the slot, its option `accepts` what it accepts (`EditorComponent::getSlots()`); a block in a slot that no group declares is not rendered;
3. a library is `accessibleInContent` and does not contain the place;
4. at the first level, the `containers` of the area (`austral_content_block.areas`); below, the `accepts` of the container or of the slot: `{"categories": […], "components": […], "layout": bool, "libraries": bool}`; a slot refuses the layout blocks by default;
5. at most `layout_max_depth` layout blocks in each other;
6. the restrictions of the component: `[{"value": "<owner class>:<all|id>", "condition": "include|exclude", "area": "<area|all>", "container": "<container keyname|all>"}]`; the class of a translation also matches its master.

### Cache

The cache of the blocks uses the render pool of [austral/cache-bundle](https://github.com/austral-project/cache-bundle) (`austral_cache.render`). It is used only when:

- `AustralCacheBundle` is registered (without it the bundle renders without cache);
- `austral_cache.enabled` **and** `austral_content_block.cache.enabled` are `true`:

  ```yaml
  # config/packages/austral_cache.yaml
  austral_cache:
    enabled: true
  # config/packages/austral_content_block.yaml
  austral_content_block:
    cache:
      enabled: true
  ```

- `RenderCache::disable()` of cache-bundle was not called, and the render does not have the option `cache: false` (`{{ austral_content_block(page, 'master', {cache: false}) }}`, for a preview).

The pool must be private to the application: the cached trees and HTML contain the signed placeholders of the internal links.

#### What is cached

| Level | What | Key |
|-------|------|-----|
| 1, hydration | the tree of an area of an owner (`austral_content_block`), and the library or navigation of a keyname (`austral_library`, `austral_navigation`); a keyname that does not exist is cached too | owner, area, language, and the context of cache-bundle (locale, domain with domain-bundle…) / type, keyname, language and context |
| 2, render | the HTML of a block whose `Block::isRenderCacheable()` is true: the render cache checkbox of its component (or library) is checked, it is not a navigation, and neither it nor a block it contains is dynamic (data provider, dynamic field type) | block, channel, language and context |

Never cached, at every render:

- the data providers (the tree keeps their parameters, the values of the block);
- the current link of a navigation, and the blocks under a navigation (level 2 is not used there; the navigation itself is cached at level 1);
- the replacement of the placeholders of the internal links (the cached trees and HTML keep the signed placeholders: a change of the linked page needs no invalidation);
- level 2 for a render with `extra` values (the recipient of an email…).

A page with one library: 5 queries without cache (cold), 0 with a warm cache (also after `EntityManager::clear()`), apart from the data providers.

#### Templates of a cached block

A block cached at level 2 is rendered once for every page, visitor and request. Its template receives a reduced context: `context.owner` and `context.request` are `null`. Its template must not use:

- `app.user`, `app.request`, `app.session`, `csrf_token()`, `context.owner`, `context.request`, or anything about the visitor or the page;
- other entities than its own values and the objects of its fields `object` / `objects`;
- `austral_content_block()`, `austral_library()` and `austral_navigation()`: in a cached block they render `''` and log a warning (their links and current link would be frozen). Place the navigations outside the cached blocks, in the layout.

Never pass request data (query parameters…) to `austral_library()` or `austral_navigation()`: their trees are cached by keyname.

#### Invalidation

After a flush, `Cache\ContentBlockCacheListener` invalidates the entries by tags:

| Entity saved | Invalidated |
|--------------|-------------|
| `Component`, `ComponentValue` | the trees and renders of the owner of the block (tag `austral.content_block.owner.<class>.<id>`) |
| an owner (page, translation of a library or a navigation…) | its owner tag; for a translation of a `Library` or a `Navigation`, also the tags of its master |
| `EditorComponent`, `EditorComponentType` | the trees and renders that use the component (`austral.content_block.editor_component.<id>`) |
| `Library`, `Navigation` | its tag (`austral.content_block.library.<id>`) and the tag of its keyname, the old one and the new one when it changes (`austral.content_block.keyname.<library\|navigation>.<keyname>`): a library created with a keyname that was missing is found |
| an entity of a field `object` / `objects` | the renders that show it (entity tag of cache-bundle, `EntityCacheListener`) |
| any translation (`TranslateChildInterface`) | the entity tag of its master |

Not followed:

- the other entities shown by a cached template (relations of an object);
- a custom picto of graphic-items-bundle changed: the `graphicItem` values are cached by keyname, clear the cache;
- changes made outside Doctrine (DQL, SQL): clear the cache.

Clear every entry of the bundle with the public service `austral.content_block.cache` (`ContentBlockCache::clear()`, the button "Clear the cache of the blocks" of the admin), or with `php bin/console austral:cache:rebuild` (or `--render`) of cache-bundle.

In the admin, the cache of the blocks is cleared by the page module `content-block/cache` (`ContentBlockCacheAdmin`, a POST with the CSRF token of the admin; its role, `ROLE_CONTENT_BLOCK_CACHE`, gives the right to clear), from two buttons:

- "Clear the cache of the blocks" of the list of the components;
- the action `content_block_cache` of the dashboard ("Clear the cache of the blocks (12 entries)", with a confirmation), for the users who can edit the components and have the role of the module of the cache. The number is the entries of the content blocks (the trees of the areas, the libraries and navigations, the renders of the blocks: `DashboardListener::cachePrefixes()`) read by the `CacheInspector` of cache-bundle, without number when the pool cannot be read (the `pool` adapter of cache-bundle…). An invalidated entry is not counted.

After the clear, the user is back on the page of the button. The page of the caches of cache-bundle (`/austral-admin/cache`) lists the entries of the bundle by type: `content_block_tree`, `content_block_keyname` and `content_block_block` (named by the translations `cache.types.<name>`).

The keys contain a fingerprint of `kernel.secret`: after a rotation of the secret, the cache is cold (the signed placeholders and the signed URLs of the images change), nothing is served from the old entries.

#### Value classes of the application

A cached tree is stored with PHP `serialize()` and read with `unserialize()` limited to a list of classes: the value objects of the bundle and of its bridges, and the classes declared by the application. A field type of the application that returns its own value object declares its class with the tag `austral_content_block.value_class`:

```yaml
# config/services.yaml
App\Field\RatingType:
  tags:
    - { name: austral_content_block.field_type }
    - { name: austral_content_block.value_class, class: App\Value\Rating }
```

- The class must be `final`, immutable (`readonly` recommended), hold no entity and no service, and must not define `__wakeup()`, `__unserialize()` nor `__destruct()` nor implement `Serializable`: otherwise the container is not built (`InvalidArgumentException`). A missing or unknown `class` attribute also stops the build.
- A tree that holds an object of a class not declared is not cached: it is built at each request and a notice is logged.

### Deletion

- An entity with blocks is deleted: its blocks and their values are deleted in the same flush; a deleted master deletes the blocks of its translations. Their images and files (private documents included) are deleted from the disk after the flush, except a file that another value uses.
- An `EditorComponent` used by blocks is not deleted: `EditorComponentInUseException`.
- A `Library` placed as a block is not deleted: `LibraryInUseException`.
- A field (`EditorComponentType`) is deleted: its values are deleted.

The two exceptions extend `ContentBlockInUseException` (`getName()`, `getCount()`) and are translatable (domain `austral`, keys `content_block.errors.editor_component_in_use` and `content_block.errors.library_in_use`). `ComponentRepository::countByEditorComponent()` and `countByLibrary()` give the number of blocks before a deletion.

### Duplication

An entity duplicated by its Austral entity manager (`duplicate()`, the action "Duplicate" of the administration) has a copy of its blocks: every area, disabled blocks included, with their values and a copy of their images and files (`Listener\EntityManagerListener`, event `austral.entity_manager.duplicate`). The translations are duplicated with their own blocks; so is the translation created from the reference one by the action "Translate" of the administration. The libraries placed in the content are not copied: the copy places the same ones.

An `EditorComponent` is duplicated with the tree of its fields. In the administration, the copy of a component, a library or a navigation gets a free keyname (`header-2`) and is disabled (every translation of a library or a navigation).

### Libraries and navigations by domain

With [austral/domain-bundle](https://github.com/austral-project/domain-bundle), the libraries and navigations are filtered by domain (`src/Bridge/Domain/`, nothing to configure): one by domain with the same keyname. A `DomainFilter` attribute written on the class of the application is kept. The pair (keyname, domain) is unique for the libraries and for the navigations.

A page uses, in this order:

1. the one of the current domain (a virtual domain uses its master);
2. for the domain of a language, the one of its site;
3. for the main site, the one attached to `master` (saved before the first domain);
4. the one of every domain (`for-all-domains`);
5. the one without domain.

`Domain\DomainProviderInterface` gives this order: replace its service for another rule.

In the administration, the modules "Navigation" and "Library" have a list by domain, as the entities with `#[DomainFilter(autoDomainId: true)]` (`ContentBlockVariantProvider`): `/austral-admin/navigation/{domain}`. The editor of the blocks offers the libraries of the domain of the owner by the same rule (`Domain\OwnerDomainsInterface`); a library of another domain already placed is kept, and rendered.

### Structured data (seo-bundle)

With [austral/seo-bundle](https://github.com/austral-project/seo-bundle), the blocks feed the structured data (JSON-LD) of their page (`src/Bridge/Seo/`, `config/bridge/seo.yaml`, loaded when `AustralSeoBundle` is registered; the parameter `austral_content_block.json_ld` is then `true`). Nothing is rendered: the JSON-LD is written in the `<head>`.

**Role of a field.** In the form of a component, a field has a "Role in the structured data (JSON-LD)" (column `json_ld_role` of `EditorComponentType`, enum `Field\JsonLdRole`). It is set without code, site by site:

| Role | Field types | Effect |
|------|-------------|--------|
| FAQ question (`faq_question`) | `title`, `text`, `textarea` | The question of a FAQ |
| FAQ answer (`faq_answer`) | `text`, `textarea`, `wysiwyg` | The answer of a FAQ |
| Objects listed by the page (`item_list`) | `object`, `objects` | The objects of the list of the page |

A question and an answer of the same level make a question: the first level of the block, or the fields of a list (one question by row). A level has one question and one answer, or none (the form refuses the rest). The roles are copied in the trees of the blocks (`Block::$jsonLdRoles`): they are read without query, and kept in the cache of the trees.

**Automatic FAQ.** The type `content_block_faq_page` ("FAQPage (content blocks, questions and answers)", group "read by Bing and the AI engines") is added to the catalog of seo-bundle. Its `mainEntity` is automatic: one `Question` by question of the blocks of the page, in the order of the page, with its `acceptedAnswer`. The HTML is removed, a question already written is not repeated, 100 questions at most. Without question, no `FAQPage` is written. Add it to a type of page in the module "Structured data" of seo-bundle; disable it with `austral_seo.json_ld.types: { content_block_faq_page: false }`.

**Objects listed by the page.** `Bridge\Seo\ContentBlockItemListResolver` is an `ItemListResolverInterface` of seo-bundle (tag `austral_seo.json_ld_item_list_resolver`). It gives, in the order of the page:

- the objects chosen in the fields with the role "Objects listed by the page";
- the objects of the data providers that implement `ItemListDataProviderInterface` (see [Data providers](#data-providers)). Each one receives the limit left after the objects already read on the page, and is not called when the list is full. At most 1000 values of a data provider are read, duplicates included (`ContentBlockJsonLdReader::ITEMS_READ_MAX`).

It returns `null` when the blocks list no object: seo-bundle then uses the source of list set in the admin. A controller that gives its list to seo-bundle (`JsonLdItemList`) comes first.

**Blocks read.** `Bridge\Seo\ContentBlockJsonLdReader` reads the blocks of the object of the page:

- in every area, chosen as the render chooses them, on the channel of the owner;
- in the language of the context of the URL of the page;
- with the libraries placed in the areas; the navigations are not read;
- through the cache of the trees when it is enabled (the same entries as the render), else in two queries;
- once by request (`kernel.reset`).

> **Note:** a library called by `austral_library()` in a Twig template (a layout, the template of a block) is not in the trees of the page: it is not read by the structured data.

## Administration

With [austral/admin-bundle](https://github.com/austral-project/admin-bundle), the modules are added to the back office (`src/Bridge/Admin/`, added by `prepend()`):

| Module | Path | Role | |
|--------|------|------|---|
| Navigation | `navigation` | `ROLE_NAVIGATION`… | the menus (`Navigation`), by domain and language, and the editor of their links |
| **Content Block** (container) | `content-block` | | |
| Editor Component (sortable) | `content-block/editor` | `ROLE_CONTENT_BLOCK_EDITOR`… | the models of the blocks |
| Library | `content-block/library` | `ROLE_CONTENT_BLOCK_LIBRARY`… | the reusable fragments, by domain and language, and the editor of their blocks |
| Content Block cache (page module, not in the navigation) | `content-block/cache` | `ROLE_CONTENT_BLOCK_CACHE`… | the button "Clear the cache of the blocks" |
| Content Block preview (page module, not in the navigation) | `content-block-preview` | `ROLE_CONTENT_BLOCK_PREVIEW`… | the preview of a block in the editor |
| Content Block restriction choices (page module, not in the navigation) | `content-block-restriction-choices` | `ROLE_CONTENT_BLOCK_RESTRICTION_CHOICES` | the choices of the restrictions of a component or a library for a class (JSON) |
| Content Block link selector (page module, not in the navigation) | `content-block-link-selector` | `ROLE_CONTENT_BLOCK_LINK_SELECTOR` | the selector of the internal links of the fields `button` and `wysiwyg` (JSON) |

The roles follow the paths, as every module of admin-bundle (`ROLE_<PATH>`, then `_CREATE`, `_EDIT`, `_DELETE`… for the actions): `php bin/console austral:admin:roles` creates them. Give the roles of the preview and of the link selector to the groups that edit blocks, the ones of the restriction choices and of the cache to the groups that manage the components. Change or disable a module in the configuration of admin-bundle:

```yaml
austral_admin:
  modules:
    navigation: { enabled: false }
    content-block:
      children:
        library: { enabled: false }
```

The entity managers of the modules are public: `austral.entity_manager.content_block.editor_component`, `.library`, `.navigation`.

The keyname of a library or a navigation (fieldset "Developer configuration", root users only) is optional: without
keyname, it is made from the name of its translation when it is saved, unique among the libraries or the navigations
(`-2`, `-3`…). A keyname already used on the same domain is refused by a message in the form. A new library or navigation gets its translation in the language of the form.

### The editor of the blocks of an entity

The Admin of an entity with blocks adds one editor by area in its `configureFormMapper()`:

```php
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;

public function configureFormMapper(FormMapper $formMapper): void
{
  $formMapper->addFieldset('content', 'fieldset.content')
    ->add(ContentBlockField::create('master'))
    ->add(ContentBlockField::create('description', ['label' => 'fields.description.entitled']));
}
```

Option `owner`, for the [three cases](#an-entity-with-blocks):

| `owner` | Blocks edited |
|---------|---------------|
| `auto` (default) | the object of the form when it carries blocks, else its current translation |
| `object` | the object (a master that carries the blocks shared by its languages) |
| `translation` | its current translation (blocks by language), even when the master carries blocks too |

The field is named `contentBlocks_<area>`. The blocks are saved with the entity, in the same POST (CSRF token of the form) and the same transaction, before its flush. The bundle adds its form theme `@AustralContentBlock/admin/form/content-block-editor.html.twig` to `twig.form_themes`.

In the editor:

- each block is a collapsible card (`Austral:Card` of design-bundle), closed unless it has an error, with its picture or picto, its name, a summary and its state; a click opens it;
- the panel "Add a container" / "Add a block" (an `Austral:Aside` on the left) lists the components and the libraries (`accessibleInContent`) allowed at the place, under the label of their category (`categories`), as tiles (`Austral:Tiles` buttons), with a search: only what the placement rules accept there (parent `accepts`, restrictions, template for the channel of the owner, depth of the layout blocks); click or drag a candidate to its place; the "+" buttons between the blocks insert at a precise position;
- the toolbar of a block, on hover, on focus and always on a touch screen: move up / down, duplicate, enable / disable, settings, preview, delete (with a confirmation);
- the settings panel (an `Austral:Aside` on the right): the style axes of the component (one value, and "different on <breakpoint>" for the responsive axes), the anchor, the CSS class, the state. One panel is open at a time; `Escape` closes it;
- the variants of a component are a choice in the block: they show or hide its fields;
- the fields of a group are side by side or one below the other (option `direction` of the group); a field `separate` is a title;
- the slots of a layout block are drop zones, after the fields of their group: blocks move by drag and drop between containers and slots;
- keyboard: every action is a button; move up / down crosses to the previous or next container or slot at the ends of a list, when the place accepts the block; each change is announced in a live region;
- the preview shows the **saved** block (a change of the form is visible after the save), rendered by the engine with its disabled blocks and without cache, in a sandboxed frame with its own Content-Security-Policy, at the width of a mobile (375 px), a tablet (768 px) or a desktop (1280 px), reduced to the width of the window when it is larger. It needs the role of the preview and the right to edit the owner. Without configuration, it has no style: give the entries of the site to load (`entries`, none by default), from the `entrypoints.json` of a Webpack Encore build (`build`; the one of the administration, `austral_admin.build`, by default):

  ```yaml
  austral_content_block:
      preview:
          build: '%kernel.project_dir%/public/build/site/entrypoints.json'
          entries: [site]  # styles of the site
          scripts: true    # and its scripts (false by default)
  ```

  Without scripts, the frame keeps the origin of the site (sandbox `allow-same-origin`, no script can run). With scripts, it runs them in an origin of its own (`allow-scripts`, without `allow-same-origin`): they cannot reach the administration, its cookies or its forms; the fonts of the site are then cross-origin requests, served with `Access-Control-Allow-Origin: *` (e.g. nginx: `location ~* \.(woff2?|ttf|otf)$ { add_header Access-Control-Allow-Origin *; }`), and a script that calls the server (fetch) does the same. The block is in `<main>` and the wrapper of its area, and what overflows on the right is hidden. For more (a class of the body, another wrapper), override `templates/bundles/AustralContentBlockBundle/admin/preview/preview.html.twig` (blocks `stylesheets` and `javascripts`).

The server checks every block added or moved with the placement rules again, the anchor and the CSS class, and the required fields visible in the variant. A block that did not move is not checked again. A duplicated block gets a copy of the files of its source, at every depth of its lists and groups.

### The components

The form of an `EditorComponent`:

- name; keyname (optional: made from the name when saved, unique among the components, `-2`, `-3`…; a keyname typed that is the keyname of another component is refused, error `content_block.editor_component.errors.keyname_used`); description (optional, 500 characters at most: what the component is for, shown to the editors in the title of its tile in the panel "add a block", where the search also reads it, and given to the AI by the MCP catalogue); category (required, among `categories`; the category of an existing component that is not configured stays a choice); picture; picto (a `GraphicItemField` of graphic-items-bundle, only when it is enabled);
- on the right: the state, "Container" and "Keep the render in cache";
- a template by render channel: a path for a channel of format `html`, a switch for a channel of format `json`;
- the variants, one of them the default;
- the texts in the other languages of the interface of the admin (`austral_admin.languages.interface`): the name, the description, the label of each variant (its code before the input), and in the form of a field its name and the labels of its choices. The texts as typed are in the first language; a text without translation is shown as typed (see [Texts of the components](#texts-of-the-components));
- the style axes: the axes of `style_axes`, their allowed values and **one** default value;
- "Allowed content", what a container accepts (shown when "Container" is "yes"): "Accepts blocks" (no: a container without blocks, e.g. a banner placed at the first level, `accepts.blocks: false`; no button "add a block" in the editor, its zone shown only while it still has blocks), the categories and the components accepted (multiple selects), the layout blocks, the libraries;
- "Where this component can be placed": the restrictions (include / exclude, by owner class, area, container);
- the data provider, among the registered ones;
- the checkbox "Keep the render in cache": only for a template that depends on the values of the block only (see [Templates of a cached block](#templates-of-a-cached-block));
- the tree of the fields (one flat collection shown as a tree, 3 levels, sorted by drag and drop): a field is added by the aside of the field types (by family, with a search), opened by the "add" button of the root or of a group or a list; its type is fixed and only the settings of its type are shown: keyname (filled from the name as it is typed, `Code postal` => `code_postal`, until it is changed by hand), name, required, hide the label (option `hideLabel`: the label of the field is only read by the screen readers in the editor of the blocks, nothing changes on the site), variants (only when the saved component has variants), the role in the structured data (only with seo-bundle, for the field types of a role: see [Structured data (seo-bundle)](#structured-data-seo-bundle)), the options of its type; each field shows the number of its values, deleted with it;
- the slots: a group field with the switch "slot" (not in a list, keyname unique in the component) receives blocks; what it accepts (categories, components, layout blocks, libraries) is shown when the switch is on. A component with a slot is a layout block.

"Used by" lists the owners of its blocks, their area and a link to their edit page. A component (or a library) still used is not deleted: a translated message, and the user goes back to the list.

When the cache of the blocks is enabled and the user has the role of the cache module, the list of the components has the button "Clear the cache of the blocks" (POST and CSRF token; a GET is refused with a 405).

### Texts of the components

The texts of an `EditorComponent` shown in the editor of the blocks (its name, its description, the labels of its variants) and of its fields (their names, the labels of the choices of a field `choice`) follow the language of the interface of the user. They are typed in the first language of `austral_admin.languages.interface`; the other languages are in the JSON column `translations` of the entity (`{"fr": {"name": "Titre", "description": "Un titre de section", "variants": {"wide": "Large"}}}`, `{"fr": {"name": "Alignement", "choices": {"left": "Gauche"}}}`), a text without translation stays as typed. `EditorTexts` (`Bridge\Admin\Editor`) gives them; in Twig, `austral_content_block_name(component or field)`. The site is not concerned: these are texts of the admin.

### Field forms

Each field type has its admin form, built with the fields of form-bundle by a `FieldFormBuilderInterface`:

| Types | Form |
|-------|------|
| `title`, `text`, `email`, `url`, `embed`, `video` | an input (`title`: also its tag among the `tags` of the field; `embed`, `video`: a URL) |
| `phone` | `PhoneField` of form-bundle: the number typed in `content`, the international number and its country in the data of the value (`phoneFull`, `phoneCountry`, `PhoneType::DATA_FULL` / `DATA_COUNTRY`) |
| `number` | `NumberField` of form-bundle and its counter, with the `min`, `max` and `step` of the field (a number out of the bounds is refused) |
| `color` | `ColorField` of form-bundle (color picker), the `palette` of the field offered first, any color accepted; stored as a hexadecimal code |
| `textarea`, `wysiwyg` | a textarea or the wysiwyg editor; `wysiwyg` with the button "Internal link" in its toolbar |
| `code` | the language among the `languages` of the field (no choice when there is only one), then `CodeField` of form-bundle: the code editor, its colors follow the language |
| `date`, `time`, `datetime`, `period` | date inputs |
| `choice`, `switch` | the choices of the field, a switch |
| `image`, `file` | the upload fields of entity-file-bundle (croppers, alternative text, name) |
| `object`, `objects` | a select of the enabled entities of the targets with `object: true`; `objects`: a multiple select (in the order of its choices), at most `max` |
| `button` | the text, the button of its modal after it in its box, and the summary of the link under the box (slot `outside` of form-bundle; cut on one line, the whole summary in its title); in the modal, the type among the closed list (radios) and its target (an internal link chosen in the selector of the internal links, stored `<ShortClass>:<id>`; a URL; a file; a phone: `PhoneField` of form-bundle, the number typed in `link_phone`, the international number and its country in the data of the value, `phoneFull` and `phoneCountry`; an email), anchor, title, new window, picto |
| `address` | the address and its coordinates |
| `list`, `group` | the rows of the child fields (add, remove, sort with buttons) |
| `graphicItem` | the field of a picto of design-bundle (`GraphicItemField` of graphic-items-bundle; also for the picto of a `button`) |

- Selector of the internal links of a `button` field: an Austral:Modal "full" of the editor, with the groups of the providers on the left and the items of the chosen group on the right (search, children of an item). See [The selector of the internal links](#the-selector-of-the-internal-links).
- Button "Internal link" of the toolbar of the editor of a `wysiwyg` field, next to its link (option `linkSelector` of the `WysiwygField` of form-bundle, given only with the role of the selector): it opens the selector of the internal links (event `wysiwyg::link-selector` of design-bundle) and the item chosen is inserted as a link, on the text selected in the editor or at its cursor with the label of the item (event `wysiwyg::link`). Its URL is the placeholder `#INTERNAL_LINK_<Class>:<id>#`, stored unsigned and signed at render.
- The value is normalised by its field type when the form is submitted: an error of `normalize()` is shown on the field. The oEmbed of a video is read again when its URL changes.
- Only the `wysiwyg` values are cleaned by the HTML sanitizer when they are saved (and again at render). The other values are stored as typed and escaped by Twig.

A field type of the application gets its form from a builder of the application; without one, its value is edited as a text:

```php
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormBuilderInterface;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Mapper\FormMapper;

final class RatingFieldFormBuilder implements FieldFormBuilderInterface
{
  public function supports(string $type): bool
  {
    return 'rating' === $type;
  }

  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    // The object of the mapper is the ComponentValue ($context->value): its columns content, date, image, file, link*, data
    $mapper->add(NumberField::create('content', ['label' => $context->label(), 'required' => $context->isRequired()]));
  }
}
```

With `autoconfigure: true`, the class is tagged `austral_content_block.field_form_builder`; otherwise add the tag. The first builder that supports a type builds its form, by priority of the tag: the builders of the application (priority 0) come before the ones of the bundle (-100).

### Assets

The editor of the blocks and the tree of the fields of a component have a script and styles (`assets/components/content-block-editor/`, `assets/components/editor-component-fields/`, and `assets/components/collapse-all/` for their button "Collapse all / Expand all" at the top, and above the children of a container: all the cards closed when one is open, all opened otherwise), which lay out the components of design-bundle; no compiled file is shipped. The `encore.mjs` of the bundle is detected by the `encore.mjs` of admin-bundle (`vendor/austral/*/encore.mjs`), which adds `assets/admin.js` to the entry of the administration: nothing to add to `webpack.config.mjs`. Run `npm run build` after the installation.

## MCP tools (mcp-bundle)

With [austral/mcp-bundle](https://github.com/austral-project/mcp-bundle) and admin-bundle, the AI of the user reads and changes the blocks through the MCP server of the site (`src/Bridge/Mcp/`, `config/bridge/admin_mcp.yaml`, loaded when `AustralMcpBundle` and `AustralAdminBundle` are registered). The blocks are read and changed through the editor of the admin (the form of the module, `FormPage::createForm()`): the same blocks, the same rules of placement and validation, the same save and cache, the same rights.

| Tool | What it does | Right |
|---|---|---|
| `content_block_components` | The catalogue, in two levels (see below). Read only. | `ROLE_ADMIN_ACCESS` |
| `<module>_blocks_get` | The blocks of an area of an entity (`id`, `area`, `language` for a translated module). Read only. | `list` of the module, its rights by object |
| `<module>_blocks_update` | Changes the blocks of an area of an entity by operations (`id`, `area`, `language`, `operations`), all or nothing. | `edit` of the module, its rights by object, scope `mcp:write` |
| `content_block_model_get` | A component model (`keyname` or `id`). Read only. Only with `mcp.models: true`. | `list` of the module of the components, scope `mcp:read` |
| `content_block_model_create` | Creates a whole component model (`model`). Only with `mcp.models: true`. | `create` of the module of the components, scope `mcp:write` |
| `content_block_model_update` | Changes a component model by operations (`keyname` or `id`, `operations`), all or nothing. Only with `mcp.models: true`. | `edit` of the module of the components, scope `mcp:write` |

`<module>_blocks_get` and `<module>_blocks_update` are given by `Bridge\Mcp\McpBlocksActionProvider` (a `McpModuleActionProviderInterface` of mcp-bundle) to the MCP modules (`austral_mcp.modules`) whose entities carry blocks (`ComponentsInterface`), or whose translations carry them, and whose form has at least one editor of blocks (`ContentBlockField`). The values of `area` are the areas of the form (`master` by default), less the ones the MCP module excludes:

```yaml
austral_mcp:
  modules:
    pages:
      admin_module: pages
      fields:
        exclude: [contentBlocks_footer]   # the area "footer" is neither offered, read nor changed
    news:
      admin_module: news
      extra_actions:
        blocks_get: false                 # no tool news_blocks_get
        blocks_update: false              # no tool news_blocks_update
```

Without area left, the module has no tool. `actions: { get: false }` removes `<module>_get` only, never `<module>_blocks_get`; `actions: { update: false }` removes `<module>_update` only, never `<module>_blocks_update`.

Errors (translated for the AI): `content_block.mcp.errors.unknown_area` (an area that is not one of the tool, with its areas), `content_block.mcp.errors.no_blocks` (an area whose editor has no owner of blocks for the entity), `mcp.errors.not_found` (an unknown id, or an entity refused by the rights by object: `list` to read, `edit` to change), `mcp.errors.language_unavailable` and `mcp.errors.no_translation` (a translated entity), `content_block.mcp.errors.unknown_components` (`content_block_components`: a keyname that is not an enabled component), `content_block.mcp.errors.operations` (`<module>_blocks_update`: nothing saved, the errors in the details, see [Changing the blocks](#changing-the-blocks)).

### Format of the blocks

The result of `<module>_blocks_get`:

```json
{
  "id": "0193…", "label": "Accueil", "language": "fr", "languages": ["fr", "en"], "area": "master",
  "blocks": [
    {
      "id": "0193…a1", "component": "section", "enabled": true, "fixed": false, "variant": null, "styles": {},
      "anchor": null, "cssClass": null, "values": {},
      "blocks": [
        {
          "id": "0193…b2", "component": "text", "enabled": true, "fixed": false, "variant": "dark",
          "styles": {"align": {"base": "center", "lg": "left"}}, "anchor": "intro", "cssClass": "is-wide",
          "values": {"title": {"tag": "h2", "content": "Bonjour"}, "body": "<p>Voir <a href=\"#INTERNAL_LINK_Page:12#\">la page</a></p>"}
        },
        {
          "id": "0193…c3", "component": "cards", "enabled": false, "fixed": false, "variant": null, "styles": {},
          "anchor": null, "cssClass": null,
          "values": {"items": [
            {"row": 0, "values": {"label": "First", "picture": {"url": "https://www.austral.test/download/…/first.jpg", "alt": "The first card"}}},
            {"row": 1, "values": {"label": "Second", "picture": null}}
          ]}
        },
        {"id": "0193…d4", "library": "footer", "enabled": true, "fixed": false, "variant": null, "styles": {}, "anchor": null, "cssClass": null}
      ]
    }
  ],
  "allowed": [
    {"parent": null, "slot": null, "components": ["section"], "libraries": []},
    {"parent": "0193…a1", "slot": null, "components": ["cards", "columns", "text"], "libraries": ["footer"]}
  ]
}
```

`language` and `languages` are given for a translated entity only.

- **Blocks**: as the editor loads them, in their order: the disabled blocks included (`enabled: false`; a block is disabled by changing `enabled`, never removed), the container added by the area (`fixed: true`, read only, see `auto` in [Configuration](#configuration); its `id` is the key of a new block while it is not saved). A block of a component has `component` (its keyname) and `values`; a block of a library has `library` (its keyname) and no values.
- **Children**: `blocks` for a container; `slots` for a layout block, the blocks of each slot by keyname of its slot group (`{"left": […], "right": […]}`). A slot group also has its fields in `values` (`values.left`: the fields of the group, `slots.left`: its blocks).
- **Settings**: `variant` (keyname, the default variant of the component when none is stored), `styles` (by axis: a value, `{"align": "left"}`, or the values by breakpoint, `{"align": {"base": "left", "lg": "center"}}`, `base` required; the default value of the axis when none is stored), `anchor` and `cssClass` (`null` when empty).
- **Values**: by keyname of field, the fields without value (separators) aside. The value of a field is read from its form in the editor (the inputs of its field form builder, by name, as the fields of the modules of mcp-bundle): a field with one input is this input (`"body": "<p>…</p>"`), a field with several inputs is an object (`"title": {"tag": "h2", "content": "Hello"}`). Then:
  - list and group: the rows, `[{"row": <number>, "values": {…}}]`, the values of the children by keyname (one row for a group); `row` is the number of the row as stored, never null (absent only in a new row sent later);
  - image: `{"url", "alt"}`, file: `{"url"}`: the URL of the file as uploaded (its download route, never a thumbnail), on the host of the MCP server; `null` without file;
  - object: `"<Class>:<id>"` (short classname of the target, `"Page:12"`), `null` when its class is not a target of the objects; objects: a list of them;
  - button: the inputs of the link (`content`, `linkType`, `title`, `linkUrl`, `linkPhone`, `linkEmail`, `anchor`, `target`), its internal link `linkEntityKey` as `"<Class>:<id>"` and its file `file` as `{"url"}`;
  - wysiwyg: the HTML as stored, its internal links written `#INTERNAL_LINK_<Class>:<id>#` (short classname);
  - the other types: their inputs as strings, numbers or booleans (a date in the format given by the schema of the field, a choice by its value).
- **Allowed**: what can be added at each place of the area, by `parent` (`null` for the first level) and `slot`: the keynames of the `components` and of the `libraries` allowed by the placement rules of the editor; `max` for the maximum of containers of the first level of a limited area.

This format is the one of the values sent to change the blocks (`<module>_blocks_update`): the JSON Schema of the value of each field is given by the detail of `content_block_components` (`Bridge\Mcp\Schema\ValueSchemaFactory`, read from the form of the value with `FieldSchemaFactory` of mcp-bundle). For an image or a file, the URL read keeps the file (the alternative text of an image can be changed alone, or stay `null`), the public URL in `https` of another file replaces it (a new image needs its alternative text), and `null` re### Changing the blocks

`<module>_blocks_update` changes the blocks of an area by `operations`, applied in their order (50 at most, see the limits below), in the format read by `<module>_blocks_get`: read the blocks, send only what changes.

```json
{
  "id": "0193…", "area": "master",
  "operations": [
    {"op": "add", "component": "text", "parent": "0193…a1", "index": 0, "variant": "dark",
     "styles": {"align": {"base": "center", "lg": "left"}},
     "values": {"title": {"tag": "h2", "content": "Hello"}, "body": "<p>See <a href=\"#INTERNAL_LINK_Page:12#\">the page</a></p>"}},
    {"op": "add", "library": "footer", "parent": "0193…a1"},
    {"op": "add", "component": "columns", "parent": "0193…a1",
     "slots": {"left": [{"component": "text", "values": {"title": {"content": "In the left column"}}}]}},
    {"op": "add", "component": "text", "parent": "@2", "slot": "right", "values": {"title": {"content": "In the right column"}}},
    {"op": "update", "id": "0193…c3", "enabled": false, "values": {"items": [
      {"row": 1, "values": {"label": "Second, now first"}},
      {"values": {"label": "New", "picture": {"url": "https://media.austral.test/new.jpg", "alt": "A new card"}}}
    ]}},
    {"op": "move", "id": "0193…b2", "parent": "0193…a1", "index": 2},
    {"op": "duplicate", "id": "0193…a1"},
    {"op": "remove", "id": "0193…d4"}
  ]
}
```

Each operation is an object with `op` and the properties of its operation (the input schema of the tool: one object, `op` among the operations, the properties of all of them, `id` required except for `add`, `parent` required for `move`). A property that is not one of the operation is refused (`content_block.mcp.errors.property`):

| Operation | Properties | What it does |
|---|---|---|
| `add` | `component` or `library` (keyname, one of them), `parent`, `slot`, `index`, the settings and `values` of `update`, `blocks` and `slots` (blocks added inside it) | A new block, from the prototype of the editor, at a place allowed by `allowed`. |
| `update` | `id`, `enabled`, `variant`, `styles`, `anchor`, `cssClass`, `values` (and `component`, `library`, `fixed`, read only) | Only the properties sent; in `values`, only the fields sent. |
| `move` | `id`, `parent` (required, `null` for the first level), `slot`, `index` | The block and its blocks, to another place. |
| `duplicate` | `id`, `parent`, `slot`, `index` | A copy of the block and of its blocks, their values (the files too): after it by default. |
| `remove` | `id` | The block and its blocks. |

- **Blocks**: by their `id` (as read), or `"@<n>"`, the block added or duplicated by the operation `n` of the call (from 0: `"parent": "@2"`). A block added or duplicated by the call can be changed, moved, duplicated or removed by the next operations; a duplicate of a block of the call copies its values as they are then, the files given by URL included (imported for each block). The container added by the area (`fixed: true`) is never removed, moved nor duplicated (its settings and values can change); `fixed`, `component` and `library` of an existing block can be sent as read, never changed (`content_block.mcp.errors.model_read_only`). There is no operation `disable`: `update` with `"enabled": false`.
- **Places**: a place is a container (`slot: null`) or a layout block and one of its slots (`slot` required; `null` for a container and the first level). The placement rules of the editor are checked at each operation (`add`, `move`, `duplicate`), as by `allowed`. `index` from 0 (after the container added by the area) to the number of blocks of the place, at the end by default; another index is refused (`content_block.mcp.errors.index`). A block is never placed into itself or into one of its blocks.
- **A block as read**: a block of `<module>_blocks_get` can be sent again as an `add`, with its `blocks` (a container) and its `slots` (a layout block) added with it; in a new block, `id` is ignored, so is `row` (each row is a new row), and the children have no `op`, `parent`, `slot` nor `index`. Its files are imported again from their URL, as any other URL: the URL of a file of the site can be refused (a local address, refused by `RemoteFileImporter`; a private file, not downloadable by its URL). To copy a block with its files, private documents included, use `duplicate`: the files are copied on the server (`EditorSaver`).
- **Limits** (given in the description of the tool), so that a call stays short and small:
  - 50 operations by call (`BlocksUpdateAction::MAX_OPERATIONS`, `content_block.mcp.errors.operations_max`);
  - 256 KiB of text by call (`BlocksUpdateAction::MAX_TEXT_BYTES`: the bytes of the strings of the operations, the HTML of the wysiwyg values included), checked before anything is read or cleaned (`content_block.mcp.errors.text_max`);
  - an area has 300 blocks at most once the operations are applied (`BlocksWriter::MAX_BLOCKS`, its nested blocks counted): an `add` or a `duplicate` beyond is refused before the block is made (`content_block.mcp.errors.blocks_max`);
  - 500 rows of lists and groups by call (`EditorChanges::MAX_ROWS`), the rows sent, the rows of the rows and the rows copied by a `duplicate`, counted before the form of each row is made (`content_block.mcp.errors.rows_total`); a list has 200 rows at most (`ContentBlockRowsType::MAX_ROWS`, or its option `max`);
  - 20 files imported by call (`EditorChanges::MAX_IMPORTS`, `content_block.mcp.errors.imports_max`).
- **Settings**: `variant` a keyname of the component (`null`: its default variant); `styles` by axis, a value (`{"align": "left"}`), `null` (the default value of the axis) or the values by breakpoint (`{"align": {"base": "left", "lg": "center"}}`, `base` required); the axes not sent keep their value.
- **Values**: by keyname of field, in the format read; a field whose value is the one read is not changed.
  - list and group: the rows sent replace the rows, in their order: `row` for an existing row (its values not sent are kept), no `row` for a new row; the rows of a list not sent are removed;
  - image `{"url", "alt"}` and file `{"url"}`: the URL read keeps the file (the alternative text can change alone); another URL in `https`, of a picture for an image, of a file of a type accepted by the field for a file (documents included), is imported by `RemoteFileImporter` of entity-file-bundle (its checks of the address, the type and the size; the types it never imports: HTML, SVG, scripts, executables); a new image needs `alt`; `null` removes the file (refused for a required file);
  - object, objects, the internal link of a button (`linkEntityKey`) and the links of a wysiwyg (`#INTERNAL_LINK_<Class>:<id>#`, short classname): an enabled entity of a target of the objects, or of the links, that the user may choose in the admin (the scopes of the targets, `TargetScopeInterface`); an entity that does not exist and an entity that cannot be chosen get the same error (`content_block.mcp.errors.reference_unavailable`); a reference already stored in the value is kept as it is, without check;
  - wysiwyg: the HTML is cleaned on the server (`WysiwygSanitizer` of mcp-bundle, then the one of the type), and its internal links are checked on the HTML as it is stored: written otherwise than `#INTERNAL_LINK_<Class>:<id>#` (a full classname, `::`), it is refused (`content_block.mcp.errors.internal_link`);
  - phone number (a field `phone`, the `linkPhone` of a button): its international number (`phoneFull`) is found again from the number sent (`+` or `00` and the country code), else from the country code of the former number.
- **Files**: the files given by URL are imported once the operations are valid, before the validation of the editor: a required image sent with its block is there when the block is validated (an `add` of a block with a required image sends it in the same call; without it, the block is refused on the field). The files imported for a call that is not saved (a validation that fails, a save that fails) are removed by entity-file-bundle at the end of the request (`PendingFileRegistry`).
- **Rules**: the operations are one submission of the editor of the form of the module (method `PATCH`, without CSRF token), with every block of the area: the rules of the editor (placement: accepts, restrictions, limits of the area; anchor and CSS class; required values; the constraints of the forms of the values), the events of form-bundle and of the admin, `EditorSaver` and the cache, as in the admin. A block saved for the first time by the tool is normalised as by the admin (its default variant, the positions from 0, the values of its slot groups).
- **All or nothing**: an error, and nothing is saved: `content_block.mcp.errors.operations`, with the errors in the details, `{"errors": [{"operation": <index> | null, "op": "update" | null, "block": "<id>" | null, "field": "items[1].label" | null, "message": "…"}]}`: `operation` and `op` name the operation that changed the block (`null` for a block not changed by the call), `block` is `null` for a new block (its operation names it), `field` the path of the field in `values` (`null` for the block; `blocks[0].`, `slots.left[0].` before the path of a block added inside another). The errors of the operations (an unknown block, a place, a variant, a reference…) stop the call before any submission; then the refusal of the import of a file (its reason only); then the errors of the validation of the editor. When the save fails, the EntityManager is cleared (a later flush of the request saves nothing of the call) and the services that keep entities are reset (`EditorStateFactory`, `TargetEntities`, `RestrictionChoices`, `ObjectResolver`): a next call of the same request works.
- **Result**: as `<module>_blocks_get` (the blocks read again, `allowed`), with `operations`: `[{"op": "add", "id": "<id of the new block>"}, …]`, the id of the block of each operation as saved (the copy for `duplicate`, `null` for a block added and removed by the call), to be used by the next calls.

The tool needs the right `edit` of the module and on the entity (the rights by object of the module), and the scope `mcp:write` of an OAuth token. The areas excluded by the MCP module are refused.

 refused.

### Catalogue of the components

`content_block_components` has two levels:

- **Summary**, without argument: `components`, each enabled component (in the order of the categories of the configuration) with `keyname`, `name` and `description` (in the language of the interface; `description` is `null` when the component has none), `category`, `container`, `layout` and `fields` (the keynames of its fields with a value); `libraries`, `[{keyname, name}]`, the libraries that can be placed in the content, for the domains of the request with domain-bundle.
- **Detail**, with `components` (20 keynames at most): for each one, the summary and `slots` (a layout block: `{slot: {label, accepts}}`), `accepts` (a container: `blocks`, `categories`, `components`, `layout`, `libraries`, with the defaults of the placement rules), `channels` (the channels that have a template), `variants` (`[{keyname, label}]`) and `defaultVariant`, `styles` (`{axis: {values, default, responsive, breakpoints}}`) and `fields`: `keyname`, `name`, `type`, `required`, `variants` (the variants that show the field, all when empty) and `schema` (JSON Schema of the value, with the bounds of the options of the field: the tags of a title, the choices, the minimum and the maximum of a number, the rows of a list; the fields of a list or a group are in its schema).

Where a block can go is given by `allowed` of `<module>_blocks_get`, for the entity and its area. The texts typed by the administrators (names, descriptions, labels, helps) are given with 500 characters at most. The description of a component is what tells the AI when to use it: write it for each component.

### Component models

With `austral_content_block.mcp.models: true`, the AI of the user reads, creates and changes the component models (`EditorComponent`): `src/Bridge/Mcp/Model/`, `src/Bridge/Mcp/Tool/Model*Tool.php`, `config/bridge/admin_mcp_models.yaml`. The option is `false` by default. A model is saved through the form of the module of the components (`EditorComponentAdmin`): the same rules of validation (keyname, fields, slots, roles JSON-LD), the same save and cache as the admin.

```yaml
# config/packages/austral_content_block.yaml
austral_content_block:
  mcp:
    models: true
```

**Rights.** The module of the components of the admin: `list` for `content_block_model_get`, `create` for `content_block_model_create`, `edit` for `content_block_model_update` (with `list`). Scope `mcp:read` to read, `mcp:write` to create or change. A tool is listed by the role of its action. An action disabled in the module is refused by the call (`content_block.mcp.model_errors.forbidden`), and its tool is not listed; a root user, who has every role, still sees it.

**Read.** `content_block_model_get` takes `keyname` or `id` (the id first). Several models with the same keyname: give the id (`content_block.mcp.model_errors.keyname_twice`). The result is the format that `content_block_model_create` accepts:

```json
{
  "id": "…", "keyname": "text", "name": "Text", "description": "A text.", "category": "text",
  "enabled": true, "container": false, "renderCache": false,
  "templates": {"web": "text.html.twig"},
  "variants": [{"keyname": "dark", "label": "Dark", "default": true, "translations": {}}],
  "styles": {"align": {"values": ["left", "center"], "default": "center"}},
  "accepts": {"blocks": true, "categories": ["text"], "components": [], "layout": false, "libraries": true},
  "restrictions": [{"condition": "exclude", "owner": "WebPage", "ownerId": "all", "area": "hero", "container": "all"}],
  "translations": {"fr": {"name": "Texte", "description": "Un texte."}},
  "fields": [
    {"id": "…", "keyname": "title", "name": "Title", "type": "title", "required": true, "hideLabel": false,
     "variants": [], "jsonLdRole": null, "options": {"tags": ["h2", "h3"]}, "translations": {}, "values": 1}
  ],
  "usage": {"blocks": 2}
}
```

- General properties: `keyname`, `name`, `description` (500 characters at most), `category`, `enabled`, `container`, `renderCache`, `templates` (by channel: a Twig path for a channel of format `html`, `true` or `false` for a channel of format `json`), `dataProvider`, `variants`, `styles` (by axis: the values used and the default value; `null`: the axis is no longer used), `accepts`, `restrictions`, `translations` (the texts in the other languages of the interface of the admin).
- Fields: `keyname`, `name`, `type`, `required`, `hideLabel`, `variants`, `jsonLdRole`, `options` (only those of its type), `translations`, and `fields` for a group or a list. 3 levels at most (`EditorComponentAdmin::FIELDS_DEPTH`).
- Read only, ignored when sent: `id`, `usage` (the number of blocks that use the model), `values` (the number of values of a field).
- The picture and the picto of a model are not handled by the tools: they are kept as they are.

**Create.** `content_block_model_create` takes the whole model (`model`): its general properties and the tree of its fields. Without keyname, the keyname is made from the name. A keyname already used by another model is refused by the form of the admin (`content_block.editor_component.errors.keyname_used`, property `keyname`), as on update. To copy a model read, send it with another keyname: its fields are created again, with new ids. The result: `{"model": {…}, "warnings": […]}`, the model read again. A template path is checked by the form of the admin (a `.twig` path, no `..`).

```json
{"model": {"keyname": "quote", "name": "Quote", "category": "text", "templates": {"web": "@App/blocks/quote.html.twig"},
  "fields": [{"keyname": "text", "name": "Text", "type": "wysiwyg", "required": true},
             {"keyname": "author", "name": "Author", "type": "text"}]}}
```

**Update.** `content_block_model_update` takes `keyname` or `id` and `operations`, applied in their order, in one save, all or nothing:

| `op` | Properties | What it does |
|---|---|---|
| `set` | `properties` | General properties. A list replaces its value, an object is merged by key, `null` removes a key. |
| `field_add` | `field`, `parent`, `index` | Adds a field (with its fields). |
| `field_update` | `field`, `properties` | Changes the properties of a field, not `type` nor `fields`. `options` and `translations` are merged by key. |
| `field_move` | `field`, `parent`, `index` | Moves a field and its fields. Without `parent`: the same parent. `parent: null`: the first level. |
| `field_remove` | `field` | Removes a field, its fields and their values. |

A field is given by its `id` or by the path of its keynames (`grp.num`), as it is when the operation is applied. `parent` is a group or a list (`null`: the first level); `index` starts at 0, at the end by default. The type of a field cannot change (`content_block.mcp.model_errors.type_fixed`): remove it and add another one. The fields not named by an operation keep their id, their place and their values.

```json
{"keyname": "text", "operations": [
  {"op": "set", "properties": {"name": "Text 2", "accepts": {"layout": false}}},
  {"op": "field_add", "field": {"keyname": "box", "name": "Box", "type": "group"}},
  {"op": "field_add", "parent": "box", "field": {"keyname": "body", "name": "Body", "type": "wysiwyg"}},
  {"op": "field_update", "field": "title", "properties": {"keyname": "heading", "options": {"tags": ["h3"]}}},
  {"op": "field_move", "field": "choice", "parent": "grp", "index": 0},
  {"op": "field_remove", "field": "grp.num"}
]}
```

The result: the model read again, the path of the field of each operation as saved, and the warnings:

```json
{"model": {…},
 "operations": [{"op": "set", "field": null}, {"op": "field_add", "field": "box"}, {"op": "field_add", "field": "box.body"},
                {"op": "field_update", "field": "heading"}, {"op": "field_move", "field": "grp.choice"}, {"op": "field_remove", "field": "grp.num"}],
 "warnings": ["The keyname of the field \"title\" changed (\"heading\"): check the templates that use it."]}
```

**A model used by blocks.** These changes are refused, with the number of blocks or values concerned:

- remove a field that has values, or its parent (`content_block.mcp.model_errors.field_removed`);
- move a field that has values to another parent (`field_moved`);
- remove a variant used by blocks (`variant_removed`), or a value of a style axis used by blocks (`style_removed`);
- lose a slot that has blocks: remove it or its parent, change its keyname, turn its option `slot` off, put it in a list (`slot_blocks`);
- change `container`, either way (`container`, with the number of blocks of the model and of the blocks placed in them): a container is placed at the first level of an area, and only there, so the blocks of the model would no longer be shown (a container, a layout block placed at the first level, or a block placed in a container), nor the blocks placed in them. On a model without blocks, `container` can change;
- give a slot to a container without slots that has blocks placed in its blocks (`field_add` of a slot group, `field_update` of `options.slot`…: `container_layout`, with their number): a layout block shows only the blocks of its slots. Without blocks placed in its blocks, the container can get a slot.

**Warnings**, never errors (`content_block.mcp.model_warnings.*`): a keyname changed, of the model or of a field (check the templates and the code that use it); a template that Twig does not find (it is saved; the blocks cannot be rendered until it exists).

**Errors.** Nothing is saved: `content_block.mcp.model_errors.invalid`, with the details `{"errors": [{"operation": <index> | null, "op": "field_update" | null, "field": "items.title" | null, "property": "options.max" | null, "message": "…"}]}`. The errors of the form are named in the same way. When the save fails, the EntityManager is cleared and the services that keep entities are reset, as for `<module>_blocks_update` (`Bridge\Mcp\McpCall::rollback()`).

**Limits:**

- 50 operations by call (`ModelSaver::MAX_OPERATIONS`, `content_block.mcp.model_errors.operations_max`);
- 100 fields by model (`ModelEditor::MAX_FIELDS`, `fields_max`);
- 64 KiB of text by call (`ModelSaver::MAX_TEXT_BYTES`, `text_max`), checked before anything is read.

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |
| 3.1    | 5.4 / 6.4 | ≥ 8.0 | `3.1` (maintenance) |

See the [CHANGELOG](CHANGELOG.md) and, to upgrade from 3.1, [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
