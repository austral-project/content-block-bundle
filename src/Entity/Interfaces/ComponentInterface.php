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
 * Austral Component Interface.
 *
 * A block placed in an area of an owner: a container (first level of an area), a block of an EditorComponent, a
 * layout block (with slots) or a Library placed as a block. A block of the first level has no parent; the other ones
 * have their container or layout block as parent, and the name of the slot of the layout block.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ComponentInterface
{
  /**
   * Key of the value of a responsive style that applies to every width ({"align": {"base": "center", "lg": "left"}}).
   */
  public const string BASE_BREAKPOINT = 'base';

  /**
   * getId
   *
   * @return string
   */
  public function getId(): string;

  /**
   * getObjectClassname
   * Short classname of the owner (ComponentsInterface::getClassname()).
   *
   * @return string|null
   */
  public function getObjectClassname(): ?string;

  /**
   * setObjectClassname
   *
   * @param string|null $objectClassname
   *
   * @return $this
   */
  public function setObjectClassname(?string $objectClassname): static;

  /**
   * getObjectId
   *
   * @return string|null
   */
  public function getObjectId(): ?string;

  /**
   * setObjectId
   *
   * @param string|null $objectId
   *
   * @return $this
   */
  public function setObjectId(?string $objectId): static;

  /**
   * getArea
   * Area of the owner ("master", "description"…), objectContainerName in 3.x.
   *
   * @return string
   */
  public function getArea(): string;

  /**
   * setArea
   *
   * @param string $area
   *
   * @return $this
   */
  public function setArea(string $area): static;

  /**
   * getParent
   * Container or layout block of the block, null for a block of the first level of an area.
   *
   * @return ComponentInterface|null
   */
  public function getParent(): ?ComponentInterface;

  /**
   * setParent
   *
   * @param ComponentInterface|null $parent
   *
   * @return $this
   */
  public function setParent(?ComponentInterface $parent): static;

  /**
   * getChildren
   *
   * @return Collection<int, ComponentInterface>
   */
  public function getChildren(): Collection;

  /**
   * addChild
   *
   * @param ComponentInterface $child
   * @param string|null        $slot  slot of the layout block, null in a container
   *
   * @return $this
   */
  public function addChild(ComponentInterface $child, ?string $slot = null): static;

  /**
   * removeChild
   *
   * @param ComponentInterface $child
   *
   * @return $this
   */
  public function removeChild(ComponentInterface $child): static;

  /**
   * getSlot
   * Name of the slot of the parent layout block, null in a container.
   *
   * @return string|null
   */
  public function getSlot(): ?string;

  /**
   * setSlot
   *
   * @param string|null $slot
   *
   * @return $this
   */
  public function setSlot(?string $slot): static;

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
   * getEditorComponent
   * Model of the block, null for a Library placed as a block.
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
   * getLibrary
   *
   * @return LibraryInterface|null
   */
  public function getLibrary(): ?LibraryInterface;

  /**
   * setLibrary
   *
   * @param LibraryInterface|null $library
   *
   * @return $this
   */
  public function setLibrary(?LibraryInterface $library): static;

  /**
   * isLibraryBlock
   * Whether the block is a Library placed by reference.
   *
   * @return bool
   */
  public function isLibraryBlock(): bool;

  /**
   * getComponentValues
   * All the values of the block, the values of the rows of the lists and groups included.
   *
   * @return Collection<int, ComponentValueInterface>
   */
  public function getComponentValues(): Collection;

  /**
   * getRootValues
   * Values of the first level of the block (without parent value), sorted by position.
   *
   * @return array<int, ComponentValueInterface>
   */
  public function getRootValues(): array;

  /**
   * addComponentValue
   *
   * @param ComponentValueInterface $componentValue
   *
   * @return $this
   */
  public function addComponentValue(ComponentValueInterface $componentValue): static;

  /**
   * removeComponentValue
   *
   * @param ComponentValueInterface $componentValue
   *
   * @return $this
   */
  public function removeComponentValue(ComponentValueInterface $componentValue): static;

  /**
   * getVariant
   * Keyname of the variant of the EditorComponent (fields shown or hidden), Layout of 3.x when used as a variant.
   *
   * @return string|null
   */
  public function getVariant(): ?string;

  /**
   * setVariant
   *
   * @param string|null $variant
   *
   * @return $this
   */
  public function setVariant(?string $variant): static;

  /**
   * getStyles
   * Values of the style axes: a value for every width, or the values by breakpoint, mobile first
   * ({"align": {"base": "center", "lg": "left"}, "color": "primary"}).
   *
   * @return array<string, string|array<string, string>>
   */
  public function getStyles(): array;

  /**
   * setStyles
   *
   * @param array<string, string|array<string, string>> $styles
   *
   * @return $this
   */
  public function setStyles(array $styles): static;

  /**
   * getStyle
   * Value of a style axis at a breakpoint, mobile first: the value of the breakpoint, else the one of the nearest
   * lower breakpoint, else the base value. The entity does not know the order of the breakpoints (configuration
   * austral_content_block.breakpoints): give it in $breakpoints (from the smallest to the largest) to cascade to
   * the lower ones; without it, only the value of the breakpoint and the base value are read.
   *
   * @param string             $axis
   * @param string|null        $breakpoint  null: the base value
   * @param array<int, string> $breakpoints names of the configured breakpoints, from the smallest to the largest
   *
   * @return string|null
   */
  public function getStyle(string $axis, ?string $breakpoint = null, array $breakpoints = []): ?string;

  /**
   * setStyle
   * Sets the value of a style axis, for every width (without breakpoint) or from a breakpoint; null removes it.
   *
   * @param string      $axis
   * @param string|null $value
   * @param string|null $breakpoint
   *
   * @return $this
   */
  public function setStyle(string $axis, ?string $value, ?string $breakpoint = null): static;

  /**
   * getAnchor
   * HTML id of the block.
   *
   * @return string|null
   */
  public function getAnchor(): ?string;

  /**
   * setAnchor
   *
   * @param string|null $anchor
   *
   * @return $this
   */
  public function setAnchor(?string $anchor): static;

  /**
   * getCssClass
   *
   * @return string|null
   */
  public function getCssClass(): ?string;

  /**
   * setCssClass
   *
   * @param string|null $cssClass
   *
   * @return $this
   */
  public function setCssClass(?string $cssClass): static;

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
}
