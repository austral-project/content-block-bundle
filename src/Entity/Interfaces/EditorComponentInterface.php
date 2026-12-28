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

namespace Austral\ContentBlockBundle\Entity\Interfaces;

use Doctrine\Common\Collections\Collection;

/**
 * Austral EditorComponent Interface.
 *
 * Model of a block: its fields, one template by render channel (a block without template for a channel is never
 * offered nor rendered there), its variants, its style axes, its slots (layout block), the blocks accepted by a
 * container, its restrictions, its data provider and the cache of its rendering.
 *
 * Shapes of the JSON columns:
 *   templates:    {"web": "title/title.html.twig", "email": "@App/email/title.html.twig", "app": true} (true: a
 *                 channel of format json, no template: the entry is the permission)
 *   variants:     {"simple": {"label": "Simple", "default": true}, "advanced": {"label": "Advanced", "default": false}}
 *   styleAxes:    {"align": {"values": {"left": "Left", "center": "Center"}, "default": "left"}}
 *   accepts:      {"categories": ["default"], "components": ["title", "text"], "layout": false} (empty: all)
 *   restrictions: [{"value": "Page:all", "condition": "include", "area": "all"}]
 *   translations: {"fr": {"name": "Titre", "description": "Un titre", "variants": {"simple": "Simple"}}} (the texts of
 *                 the admin in the languages of the interface other than the first one: the name, the description and
 *                 the variants as typed are in the first one)
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface EditorComponentInterface
{
  /**
   * Keyname of the container provided by the bundle, used by the migration for the blocks without container.
   */
  public const string DEFAULT_CONTAINER_KEYNAME = 'default';

  /**
   * Template of the container provided by the bundle.
   */
  public const string DEFAULT_CONTAINER_TEMPLATE = '@AustralContentBlock/container/default.html.twig';

  /**
   * Maximum length of the description (column description, form of the admin).
   */
  public const int DESCRIPTION_MAX_LENGTH = 500;

  /**
   * getId
   *
   * @return string
   */
  public function getId(): string;

  /**
   * getKeyname
   *
   * @return string|null
   */
  public function getKeyname(): ?string;

  /**
   * setKeyname
   *
   * @param string|null $keyname
   *
   * @return $this
   */
  public function setKeyname(?string $keyname): static;

  /**
   * getName
   *
   * @return string|null
   */
  public function getName(): ?string;

  /**
   * setName
   *
   * @param string|null $name
   *
   * @return $this
   */
  public function setName(?string $name): static;

  /**
   * getDescription
   * What the component is for, in a few sentences: shown to the editors in the panel that adds blocks and given to the
   * AI by the MCP catalogue, to choose the component (null: none).
   *
   * @return string|null
   */
  public function getDescription(): ?string;

  /**
   * setDescription
   * An empty text (after trim) is null.
   *
   * @param string|null $description
   *
   * @return $this
   */
  public function setDescription(?string $description): static;

  /**
   * getCategory
   *
   * @return string
   */
  public function getCategory(): string;

  /**
   * setCategory
   *
   * @param string $category
   *
   * @return $this
   */
  public function setCategory(string $category): static;

  /**
   * getImage
   *
   * @return string|null
   */
  public function getImage(): ?string;

  /**
   * setImage
   *
   * @param string|null $image
   *
   * @return $this
   */
  public function setImage(?string $image): static;

  /**
   * getGraphicItem
   * Picto of the component in the admin (graphic-items-bundle).
   *
   * @return string|null
   */
  public function getGraphicItem(): ?string;

  /**
   * setGraphicItem
   *
   * @param string|null $graphicItem
   *
   * @return $this
   */
  public function setGraphicItem(?string $graphicItem): static;

  /**
   * getIsContainer
   *
   * @return bool
   */
  public function getIsContainer(): bool;

  /**
   * setIsContainer
   *
   * @param bool $isContainer
   *
   * @return $this
   */
  public function setIsContainer(bool $isContainer): static;

  /**
   * getIsEnabled
   *
   * @return bool
   */
  public function getIsEnabled(): bool;

  /**
   * setIsEnabled
   *
   * @param bool $isEnabled
   *
   * @return $this
   */
  public function setIsEnabled(bool $isEnabled): static;

  /**
   * getPosition
   *
   * @return int
   */
  public function getPosition(): int;

  /**
   * setPosition
   *
   * @param int $position
   *
   * @return $this
   */
  public function setPosition(int $position): static;

  /**
   * getTemplates
   * Templates by render channel (true for a channel of format json, which has no template).
   *
   * @return array<string, string|true>
   */
  public function getTemplates(): array;

  /**
   * setTemplates
   *
   * @param array<string, string|bool|null> $templates
   *
   * @return $this
   */
  public function setTemplates(array $templates): static;

  /**
   * getTemplate
   * The path of the template of a channel, null without template or for a channel declared with true.
   *
   * @param string $channel
   *
   * @return string|null
   */
  public function getTemplate(string $channel): ?string;

  /**
   * setTemplate
   * Sets the template of a channel; true declares a channel of format json (no template); null, false or an empty
   * path removes it.
   *
   * @param string           $channel
   * @param string|bool|null $template
   *
   * @return $this
   */
  public function setTemplate(string $channel, string|bool|null $template): static;

  /**
   * hasTemplate
   * Whether the component can be offered and rendered on a channel.
   *
   * @param string $channel
   *
   * @return bool
   */
  public function hasTemplate(string $channel): bool;

  /**
   * getFields
   * Fields of the first level and their children, sorted by position.
   *
   * @return Collection<int, EditorComponentTypeInterface>
   */
  public function getFields(): Collection;

  /**
   * getRootFields
   * Fields of the first level (without parent field), sorted by position.
   *
   * @return array<int, EditorComponentTypeInterface>
   */
  public function getRootFields(): array;

  /**
   * addField
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return $this
   */
  public function addField(EditorComponentTypeInterface $field): static;

  /**
   * removeField
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return $this
   */
  public function removeField(EditorComponentTypeInterface $field): static;

  /**
   * getVariants
   *
   * @return array<string, array{label: string, default: bool}>
   */
  public function getVariants(): array;

  /**
   * setVariants
   *
   * @param array<string, array{label: string, default: bool}> $variants
   *
   * @return $this
   */
  public function setVariants(array $variants): static;

  /**
   * getDefaultVariant
   * Variant marked as default, the first one without default, null without variant.
   *
   * @return string|null
   */
  public function getDefaultVariant(): ?string;

  /**
   * getStyleAxes
   * Style axes of the component: allowed values (value => label) and the single default value.
   *
   * @return array<string, array{values: array<string, string>, default: string|null}>
   */
  public function getStyleAxes(): array;

  /**
   * setStyleAxes
   *
   * @param array<string, array{values: array<string, string>, default: string|null}> $styleAxes
   *
   * @return $this
   */
  public function setStyleAxes(array $styleAxes): static;

  /**
   * getSlots
   * Slots of a layout block, by keyname: its group fields that can receive blocks (GroupType::OPTION_SLOT, not in a
   * list), read in the tree of the fields: {"left": {"label": "Left", "accepts": {"categories": [], "components": [],
   * "layout": false, "libraries": true}}}.
   *
   * @return array<string, array<string, mixed>>
   */
  public function getSlots(): array;

  /**
   * isLayout
   * Whether the component is a layout block (it has at least one slot group).
   *
   * @return bool
   */
  public function isLayout(): bool;

  /**
   * getAccepts
   * Blocks accepted by a container (empty: all the blocks).
   *
   * @return array<string, mixed>
   */
  public function getAccepts(): array;

  /**
   * setAccepts
   *
   * @param array<string, mixed> $accepts
   *
   * @return $this
   */
  public function setAccepts(array $accepts): static;

  /**
   * getRestrictions
   * Where the component can be placed (owner class, area), included or excluded.
   *
   * @return array<int, array{value: string, condition: string, area: string}>
   */
  public function getRestrictions(): array;

  /**
   * setRestrictions
   *
   * @param array<int, array{value: string, condition: string, area: string}> $restrictions
   *
   * @return $this
   */
  public function setRestrictions(array $restrictions): static;

  /**
   * getDataProvider
   * Keyname of the data provider called at each request (dynamic block), null without.
   *
   * @return string|null
   */
  public function getDataProvider(): ?string;

  /**
   * setDataProvider
   *
   * @param string|null $dataProvider
   *
   * @return $this
   */
  public function setDataProvider(?string $dataProvider): static;

  /**
   * getRenderCache
   * Whether the HTML of the blocks of the component is kept in cache.
   *
   * @return bool
   */
  public function getRenderCache(): bool;

  /**
   * setRenderCache
   *
   * @param bool $renderCache
   *
   * @return $this
   */
  public function setRenderCache(bool $renderCache): static;

  /**
   * getTranslations
   * The name, the description and the labels of the variants in the other languages of the interface of the admin, by
   * language.
   *
   * @return array<string, array{name?: string, description?: string, variants?: array<string, string>}>
   */
  public function getTranslations(): array;

  /**
   * setTranslations
   *
   * @param array<string, array{name?: string, description?: string, variants?: array<string, string>}> $translations
   *
   * @return $this
   */
  public function setTranslations(array $translations): static;
}
