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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\LinkSelectorAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\WysiwygField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Textarea Field Form Builder.
 *
 * textarea (a text on several lines) and wysiwyg (rich text of design-bundle). The editor of a wysiwyg field has the
 * button "Internal link" (option linkSelector of form-bundle) when the user can use the selector of the internal links
 * (module content-block-link-selector): the item chosen in the selector is inserted as a link in the text, its URL the
 * placeholder #INTERNAL_LINK_<class>:<id># (stored unsigned, signed and resolved at render).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TextareaFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['textarea', 'wysiwyg'];

  /**
   * TextareaFieldFormBuilder constructor
   *
   * @param ModuleRegistry $modules
   * @param ModuleAccess   $moduleAccess
   */
  public function __construct(
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    if ('textarea' === $context->type::getName())
    {
      $mapper->add(TextareaField::create('content', TextareaField::HEIGHT_MIDDLE, $this->options($context, ['label_position' => 'default'])));

      return;
    }
    $mapper->add(WysiwygField::create('content', $this->options($context, [
      'wysiwyg_options' => ['linkSelector' => $this->canSelectLinks()],
    ])));
  }

  /**
   * canSelectLinks
   * Whether the user can use the selector of the internal links (role of the module content-block-link-selector).
   *
   * @return bool
   */
  private function canSelectLinks(): bool
  {
    $definition = AdminModules::byAdmin($this->modules, LinkSelectorAdmin::class);

    return null !== $definition && $this->moduleAccess->isGranted($definition, ModuleAction::LIST);
  }
}
