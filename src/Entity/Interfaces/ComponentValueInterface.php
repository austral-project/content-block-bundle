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
 * Austral ComponentValue Interface.
 *
 * Value of a field (EditorComponentType) in a block. The values of a list or a group are the children of its value,
 * one row by repetition (row), and are attached to the block too. Typed values stay in columns (content, date, image,
 * file, link); the structured values (address, video, embed, alt of the image…) are in data.
 *
 * Replaces ComponentValue + ComponentValues of the 3.x versions.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ComponentValueInterface
{
  /**
   * getId
   *
   * @return string
   */
  public function getId(): string;

  /**
   * getComponent
   *
   * @return ComponentInterface
   *
   * @throws \LogicException when the value is not attached to a block yet
   */
  public function getComponent(): ComponentInterface;

  /**
   * setComponent
   *
   * @param ComponentInterface $component
   *
   * @return $this
   */
  public function setComponent(ComponentInterface $component): static;

  /**
   * getParent
   * Value of the list or group of the value, null for a value of the first level of the block.
   *
   * @return ComponentValueInterface|null
   */
  public function getParent(): ?ComponentValueInterface;

  /**
   * setParent
   *
   * @param ComponentValueInterface|null $parent
   *
   * @return $this
   */
  public function setParent(?ComponentValueInterface $parent): static;

  /**
   * getChildren
   * Values of the rows of a list or a group, sorted by row then position.
   *
   * @return Collection<int, ComponentValueInterface>
   */
  public function getChildren(): Collection;

  /**
   * addChild
   * Adds a value in a row of the list or group: the child is attached to the same block.
   *
   * @param ComponentValueInterface $child
   * @param int                     $row
   *
   * @return $this
   */
  public function addChild(ComponentValueInterface $child, int $row = 0): static;

  /**
   * removeChild
   *
   * @param ComponentValueInterface $child
   *
   * @return $this
   */
  public function removeChild(ComponentValueInterface $child): static;

  /**
   * getRows
   * Values of the children by row, then by id of their field.
   *
   * @return array<int, array<string, ComponentValueInterface>>
   */
  public function getRows(): array;

  /**
   * getRow
   * Index of the row of the value in its parent list or group (0 for a value of the first level).
   *
   * @return int
   */
  public function getRow(): int;

  /**
   * setRow
   *
   * @param int $row
   *
   * @return $this
   */
  public function setRow(int $row): static;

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
   * getEditorComponentType
   *
   * @return EditorComponentTypeInterface|null
   */
  public function getEditorComponentType(): ?EditorComponentTypeInterface;

  /**
   * setEditorComponentType
   *
   * @param EditorComponentTypeInterface|null $editorComponentType
   *
   * @return $this
   */
  public function setEditorComponentType(?EditorComponentTypeInterface $editorComponentType): static;

  /**
   * getContent
   *
   * @return string|null
   */
  public function getContent(): ?string;

  /**
   * setContent
   *
   * @param string|null $content
   *
   * @return $this
   */
  public function setContent(?string $content): static;

  /**
   * getDate
   *
   * @return \DateTimeInterface|null
   */
  public function getDate(): ?\DateTimeInterface;

  /**
   * setDate
   *
   * @param \DateTimeInterface|null $date
   *
   * @return $this
   */
  public function setDate(?\DateTimeInterface $date): static;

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
   * getImageReelname
   * Name of the image shown to the visitor (data "imageReelname").
   *
   * @return string|null
   */
  public function getImageReelname(): ?string;

  /**
   * setImageReelname
   *
   * @param string|null $imageReelname
   *
   * @return $this
   */
  public function setImageReelname(?string $imageReelname): static;

  /**
   * getImageAlt
   * Alternative text of the image (data "imageAlt").
   *
   * @return string|null
   */
  public function getImageAlt(): ?string;

  /**
   * setImageAlt
   *
   * @param string|null $imageAlt
   *
   * @return $this
   */
  public function setImageAlt(?string $imageAlt): static;

  /**
   * getFile
   *
   * @return string|null
   */
  public function getFile(): ?string;

  /**
   * setFile
   *
   * @param string|null $file
   *
   * @return $this
   */
  public function setFile(?string $file): static;

  /**
   * getFileReelname
   * Name of the file shown to the visitor (data "fileReelname").
   *
   * @return string|null
   */
  public function getFileReelname(): ?string;

  /**
   * setFileReelname
   *
   * @param string|null $fileReelname
   *
   * @return $this
   */
  public function setFileReelname(?string $fileReelname): static;

  /**
   * getLinkType
   * internal, external, file, phone or email (as stored: the French types of 3.x are converted by the migration).
   *
   * @return string|null
   */
  public function getLinkType(): ?string;

  /**
   * setLinkType
   *
   * @param string|null $linkType
   *
   * @return $this
   */
  public function setLinkType(?string $linkType): static;

  /**
   * getLinkUrl
   *
   * @return string|null
   */
  public function getLinkUrl(): ?string;

  /**
   * setLinkUrl
   *
   * @param string|null $linkUrl
   *
   * @return $this
   */
  public function setLinkUrl(?string $linkUrl): static;

  /**
   * getLinkEmail
   *
   * @return string|null
   */
  public function getLinkEmail(): ?string;

  /**
   * setLinkEmail
   *
   * @param string|null $linkEmail
   *
   * @return $this
   */
  public function setLinkEmail(?string $linkEmail): static;

  /**
   * getLinkPhone
   *
   * @return string|null
   */
  public function getLinkPhone(): ?string;

  /**
   * setLinkPhone
   *
   * @param string|null $linkPhone
   *
   * @return $this
   */
  public function setLinkPhone(?string $linkPhone): static;

  /**
   * getLinkPicto
   *
   * @return string|null
   */
  public function getLinkPicto(): ?string;

  /**
   * setLinkPicto
   *
   * @param string|null $linkPicto
   *
   * @return $this
   */
  public function setLinkPicto(?string $linkPicto): static;

  /**
   * getLinkEntityKey
   * Internal link: "<classname>:<id>" of the linked entity.
   *
   * @return string|null
   */
  public function getLinkEntityKey(): ?string;

  /**
   * setLinkEntityKey
   *
   * @param string|null $linkEntityKey
   *
   * @return $this
   */
  public function setLinkEntityKey(?string $linkEntityKey): static;

  /**
   * getData
   * Structured values of the field (address and coordinates, video, embed, target of the link, alt of the image…).
   *
   * @return array<string, mixed>
   */
  public function getData(): array;

  /**
   * setData
   *
   * @param array<string, mixed> $data
   *
   * @return $this
   */
  public function setData(array $data): static;

  /**
   * getDataValue
   *
   * @param string $key
   * @param mixed  $default
   *
   * @return mixed
   */
  public function getDataValue(string $key, mixed $default = null): mixed;

  /**
   * setDataValue
   * Sets a structured value; null removes it.
   *
   * @param string $key
   * @param mixed  $value
   *
   * @return $this
   */
  public function setDataValue(string $key, mixed $value): static;
}
