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
 * Austral Library Interface.
 *
 * A reusable fragment of content, placed by reference in a container or called from a layout. Translated (its
 * blocks are attached to LibraryTranslate) and multi-domain: one library by domain with the same keyname, unique by
 * domain (keyname, domain_id). A library without domain (domain_id NULL) is shared by all the domains; the database
 * does not check the uniqueness of the keynames of these libraries (NULL is never equal to NULL).
 *
 * A library placed as a block cannot be deleted (DoctrineListener, foreign key ON DELETE RESTRICT).
 *
 * The menus (isNavigationMenu, navigationTheme of 3.x) are the Navigation entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface LibraryInterface
{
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
   * getGraphicItem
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
   * getAccessibleInContent
   * Whether the library can be placed in the content, false for a library called only from a layout.
   *
   * @return bool
   */
  public function getAccessibleInContent(): bool;

  /**
   * setAccessibleInContent
   *
   * @param bool $accessibleInContent
   *
   * @return $this
   */
  public function setAccessibleInContent(bool $accessibleInContent): static;

  /**
   * getTemplatePath
   *
   * @return string|null
   */
  public function getTemplatePath(): ?string;

  /**
   * setTemplatePath
   *
   * @param string|null $templatePath
   *
   * @return $this
   */
  public function setTemplatePath(?string $templatePath): static;

  /**
   * getRestrictions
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
   * getRenderCache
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
}
