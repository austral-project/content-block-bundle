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
 * Austral Guideline Interface.
 *
 * Demonstration page of a component: the only owner whose blocks have no container.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface GuidelineInterface extends ComponentsInterface
{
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
}
