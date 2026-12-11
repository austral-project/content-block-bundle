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
 * Austral Navigation Interface.
 *
 * A menu of links called from a layout, built with blocks. Translated (its blocks are attached to
 * NavigationTranslate) and multi-domain: one navigation by domain with the same keyname, unique by domain
 * (keyname, domain_id). A navigation without domain (domain_id NULL) is shared by all the domains; the database does
 * not check the uniqueness of the keynames of these navigations (NULL is never equal to NULL).
 *
 * Replaces the libraries with isNavigationMenu of 3.x.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface NavigationInterface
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
}
