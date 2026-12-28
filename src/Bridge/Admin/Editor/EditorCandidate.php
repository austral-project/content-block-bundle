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

namespace Austral\ContentBlockBundle\Bridge\Admin\Editor;

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;

/**
 * Austral Editor Candidate.
 *
 * What can be added in an editor of blocks: an EditorComponent (key "ec:<id>") or a Library accessible in the content
 * (key "lib:<id>"), with what the panel "add" shows (name, category, picture or picto).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class EditorCandidate
{
  /**
   * Prefix of the key of an EditorComponent.
   */
  public const string PREFIX_COMPONENT = 'ec';

  /**
   * Prefix of the key of a Library.
   */
  public const string PREFIX_LIBRARY = 'lib';

  /**
   * Category of the libraries in the panel "add".
   */
  public const string CATEGORY_LIBRARY = 'library';

  /**
   * EditorCandidate constructor
   *
   * @param string                                    $key
   * @param EditorComponentInterface|LibraryInterface $model
   * @param string                                    $name
   * @param string                                    $category
   * @param string|null                               $picture     URL of the image of the EditorComponent
   * @param string|null                               $picto       keyname of the picto ("library/name")
   * @param string|null                               $description description of the EditorComponent (EditorTexts)
   */
  public function __construct(
    public string $key,
    public EditorComponentInterface|LibraryInterface $model,
    public string $name,
    public string $category,
    public ?string $picture = null,
    public ?string $picto = null,
    public ?string $description = null,
  ) {
  }

  /**
   * keyOf
   * The key of an EditorComponent or a Library.
   *
   * @param EditorComponentInterface|LibraryInterface $model
   *
   * @return string
   */
  public static function keyOf(EditorComponentInterface|LibraryInterface $model): string
  {
    return ($model instanceof LibraryInterface ? self::PREFIX_LIBRARY : self::PREFIX_COMPONENT).':'.$model->getId();
  }

  /**
   * getEditorComponent
   *
   * @return EditorComponentInterface|null
   */
  public function getEditorComponent(): ?EditorComponentInterface
  {
    return $this->model instanceof EditorComponentInterface ? $this->model : null;
  }

  /**
   * getLibrary
   *
   * @return LibraryInterface|null
   */
  public function getLibrary(): ?LibraryInterface
  {
    return $this->model instanceof LibraryInterface ? $this->model : null;
  }

  /**
   * isContainer
   *
   * @return bool
   */
  public function isContainer(): bool
  {
    return $this->model instanceof EditorComponentInterface && $this->model->getIsContainer();
  }

  /**
   * isLayout
   *
   * @return bool
   */
  public function isLayout(): bool
  {
    return $this->model instanceof EditorComponentInterface && $this->model->isLayout();
  }
}
