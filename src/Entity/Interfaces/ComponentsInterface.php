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

/**
 * Austral Components Interface.
 *
 * Owner capability: an entity that carries content blocks (Page, Service, LibraryTranslate, NavigationTranslate,
 * Guideline…). Its blocks are attached by its short classname (objectClassname) and its id (objectId), grouped by
 * area ("master", "description"…). Use EntityComponentsTrait to implement it.
 *
 * Replaces Austral\EntityBundle\Entity\Interfaces\ComponentsInterface of the 3.x versions.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ComponentsInterface
{
  /**
   * Area used when none is given.
   */
  public const string DEFAULT_AREA = 'master';

  /**
   * Render channel of an owner that does not declare one (the website).
   */
  public const string DEFAULT_CHANNEL = 'web';

  /**
   * getId
   *
   * @return string
   */
  public function getId(): string;

  /**
   * getClassname
   * Short classname of the owner, stored in Component::objectClassname.
   *
   * @return string
   */
  public function getClassname(): string;

  /**
   * getContentBlockChannel
   * Render channel of the owner (austral_content_block.channels): only the blocks with a template for this channel
   * are offered and rendered.
   *
   * @return string
   */
  public function getContentBlockChannel(): string;

  /**
   * getComponents
   * Blocks of the first level of each area, by area. Not persisted by the owner: loaded and saved by the bundle.
   *
   * @return array<string, array<string, ComponentInterface>>
   */
  public function getComponents(): array;

  /**
   * getComponentsByArea
   *
   * @param string $area
   *
   * @return array<string, ComponentInterface>
   */
  public function getComponentsByArea(string $area = self::DEFAULT_AREA): array;

  /**
   * getComponentsAreas
   *
   * @return array<int, string>
   */
  public function getComponentsAreas(): array;

  /**
   * setComponents
   *
   * @param array<string, array<string, ComponentInterface>> $components blocks by area, then by id
   * @param bool                                             $updated    true to change the date of update
   *
   * @return $this
   */
  public function setComponents(array $components, bool $updated = true): static;

  /**
   * addComponent
   * Attaches a block to the owner, in an area.
   *
   * @param string             $area
   * @param ComponentInterface $component
   *
   * @return $this
   */
  public function addComponent(string $area, ComponentInterface $component): static;

  /**
   * removeComponent
   * Detaches a block from the owner: it is kept in getComponentsRemoved() to be deleted.
   *
   * @param string             $area
   * @param ComponentInterface $component
   *
   * @return $this
   */
  public function removeComponent(string $area, ComponentInterface $component): static;

  /**
   * getComponentsRemoved
   *
   * @return array<string, ComponentInterface>
   */
  public function getComponentsRemoved(): array;

  /**
   * getComponentsUpdated
   *
   * @return \DateTimeInterface|null
   */
  public function getComponentsUpdated(): ?\DateTimeInterface;

  /**
   * setComponentsUpdated
   *
   * @param \DateTimeInterface $componentsUpdated
   *
   * @return $this
   */
  public function setComponentsUpdated(\DateTimeInterface $componentsUpdated): static;
}
