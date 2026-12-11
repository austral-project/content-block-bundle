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
 * Austral NavigationTranslate Interface.
 *
 * Translation of a Navigation: owner of its blocks.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface NavigationTranslateInterface extends ComponentsInterface
{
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
