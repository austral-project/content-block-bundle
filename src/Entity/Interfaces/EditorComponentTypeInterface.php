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
 * Austral EditorComponentType Interface.
 *
 * A field of an EditorComponent: its type (name of a field type service: title, text, image, list, group…), its
 * options, the variants where it is shown (all without variant), its children for a list or a group, and its role in
 * the JSON-LD of the pages (JsonLdRole, read by the bridge of seo-bundle).
 *
 * Shape of the JSON column translations: {"fr": {"name": "Titre", "choices": {"left": "Gauche"}}} (the texts of the
 * admin in the languages of the interface other than the first one: the name and the labels of the choices as typed
 * are in the first one).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface EditorComponentTypeInterface
{
  /**
   * getId
   *
   * @return string
   */
  public function getId(): string;

  /**
   * getEditorComponent
   *
   * @return EditorComponentInterface|null
   */
  public function getEditorComponent(): ?EditorComponentInterface;

  /**
   * setEditorComponent
   *
   * @param EditorComponentInterface|null $editorComponent
   *
   * @return $this
   */
  public function setEditorComponent(?EditorComponentInterface $editorComponent): static;

  /**
   * getParent
   * Field list or group of the field, null for a field of the first level.
   *
   * @return EditorComponentTypeInterface|null
   */
  public function getParent(): ?EditorComponentTypeInterface;

  /**
   * setParent
   *
   * @param EditorComponentTypeInterface|null $parent
   *
   * @return $this
   */
  public function setParent(?EditorComponentTypeInterface $parent): static;

  /**
   * getChildren
   *
   * @return Collection<int, EditorComponentTypeInterface>
   */
  public function getChildren(): Collection;

  /**
   * addChild
   *
   * @param EditorComponentTypeInterface $child
   *
   * @return $this
   */
  public function addChild(EditorComponentTypeInterface $child): static;

  /**
   * removeChild
   *
   * @param EditorComponentTypeInterface $child
   *
   * @return $this
   */
  public function removeChild(EditorComponentTypeInterface $child): static;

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
   * getType
   * Name of the field type.
   *
   * @return string|null
   */
  public function getType(): ?string;

  /**
   * setType
   *
   * @param string|null $type
   *
   * @return $this
   */
  public function setType(?string $type): static;

  /**
   * getOptions
   * Options of the field type (tags of a title, choices, min and max of a list, ratio…).
   *
   * @return array<string, mixed>
   */
  public function getOptions(): array;

  /**
   * setOptions
   *
   * @param array<string, mixed> $options
   *
   * @return $this
   */
  public function setOptions(array $options): static;

  /**
   * getOption
   *
   * @param string $key
   * @param mixed  $default
   *
   * @return mixed
   */
  public function getOption(string $key, mixed $default = null): mixed;

  /**
   * getVariants
   * Keynames of the variants of the EditorComponent where the field is shown, empty: shown in all the variants.
   *
   * @return array<int, string>
   */
  public function getVariants(): array;

  /**
   * setVariants
   *
   * @param array<int, string> $variants
   *
   * @return $this
   */
  public function setVariants(array $variants): static;

  /**
   * isVisibleInVariant
   *
   * @param string|null $variant
   *
   * @return bool
   */
  public function isVisibleInVariant(?string $variant): bool;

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
   * getIsRequired
   *
   * @return bool
   */
  public function getIsRequired(): bool;

  /**
   * setIsRequired
   *
   * @param bool $isRequired
   *
   * @return $this
   */
  public function setIsRequired(bool $isRequired): static;

  /**
   * getTranslations
   * The name and the labels of the choices in the other languages of the interface of the admin, by language.
   *
   * @return array<string, array{name?: string, choices?: array<string, string>}>
   */
  public function getTranslations(): array;

  /**
   * setTranslations
   *
   * @param array<string, array{name?: string, choices?: array<string, string>}> $translations
   *
   * @return $this
   */
  public function setTranslations(array $translations): static;

  /**
   * getJsonLdRole
   * Role of the field in the JSON-LD of the pages of its blocks (a value of JsonLdRole: question or answer of a FAQ,
   * objects of a list), null without role.
   *
   * @return string|null
   */
  public function getJsonLdRole(): ?string;

  /**
   * setJsonLdRole
   *
   * @param string|null $jsonLdRole A value of JsonLdRole, null (or empty) without role
   *
   * @return $this
   */
  public function setJsonLdRole(?string $jsonLdRole): static;
}
