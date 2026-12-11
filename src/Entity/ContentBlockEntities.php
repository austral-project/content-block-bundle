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

namespace Austral\ContentBlockBundle\Entity;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\GuidelineInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryTranslateInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationTranslateInterface;

/**
 * Austral ContentBlock Entities.
 *
 * The single table of the entities of the bundle: name (key of austral_content_block.entities), interface resolved
 * by Doctrine, and default class of the application (skeleton). Used by the configuration, the extension and the
 * migration.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockEntities
{
  /**
   * Interfaces of the entities, by name.
   */
  public const array INTERFACES = [
    'component' => ComponentInterface::class,
    'component_value' => ComponentValueInterface::class,
    'editor_component' => EditorComponentInterface::class,
    'editor_component_type' => EditorComponentTypeInterface::class,
    'library' => LibraryInterface::class,
    'library_translate' => LibraryTranslateInterface::class,
    'navigation' => NavigationInterface::class,
    'navigation_translate' => NavigationTranslateInterface::class,
    'guideline' => GuidelineInterface::class,
  ];

  /**
   * Default classes of the application (skeletons copied by the recipe), by name.
   */
  public const array DEFAULT_CLASSES = [
    'component' => 'App\Entity\Austral\ContentBlockBundle\Component',
    'component_value' => 'App\Entity\Austral\ContentBlockBundle\ComponentValue',
    'editor_component' => 'App\Entity\Austral\ContentBlockBundle\EditorComponent',
    'editor_component_type' => 'App\Entity\Austral\ContentBlockBundle\EditorComponentType',
    'library' => 'App\Entity\Austral\ContentBlockBundle\Library',
    'library_translate' => 'App\Entity\Austral\ContentBlockBundle\LibraryTranslate',
    'navigation' => 'App\Entity\Austral\ContentBlockBundle\Navigation',
    'navigation_translate' => 'App\Entity\Austral\ContentBlockBundle\NavigationTranslate',
    'guideline' => 'App\Entity\Austral\ContentBlockBundle\Guideline',
  ];
}
