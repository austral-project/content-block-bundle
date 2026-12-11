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

namespace Austral\ContentBlockBundle\Attribute;

use Austral\EntityBundle\Attribute\AustralEntityAttribute;

/**
 * Austral ContentBlockTarget Attribute.
 *
 * Opt-in of an entity of the application as a target of the content blocks (successor of the attribute
 * ObjectContentBlock of 3.x). Closed by default: an entity without this attribute is never chosen in a field
 * "object" / "objects", never loaded by the templates and never resolved as an internal link.
 *
 *   #[ContentBlockTarget(label: 'pages.name', object: true, link: true, orderBy: 'position', enabledProperty: 'isPublished')]
 *   class Page extends Entity implements …
 *
 * A translated entity carries the attribute on its MASTER: its current translation is used at render. The attribute is
 * read once through the mapping of entity-bundle (ContentBlockTargets).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class ContentBlockTarget extends AustralEntityAttribute
{
  /**
   * ContentBlockTarget constructor
   *
   * @param string|null $label            translation key (domain austral) of the entity in the admin
   * @param bool        $object           the entity can be chosen in the fields "object" and "objects"
   * @param bool        $link             the entity can be the target of an internal link
   * @param string|null $orderBy          property sorting the list of the admin
   * @param string      $orderType        ASC or DESC
   * @param string|null $repositoryMethod method of the repository giving the list of the admin
   * @param string|null $enabledProperty  property (bool) of an entity that can be disabled (isPublished): a disabled
   *                                      entity is neither offered, rendered nor resolved as a link
   */
  public function __construct(
    public ?string $label = null,
    public bool $object = true,
    public bool $link = true,
    public ?string $orderBy = null,
    public string $orderType = 'ASC',
    public ?string $repositoryMethod = null,
    public ?string $enabledProperty = null,
  ) {
  }
}
