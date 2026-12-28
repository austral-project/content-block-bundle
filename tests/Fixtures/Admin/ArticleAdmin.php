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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorStateFactory;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\ListBundle\Column\ValueColumn;

/**
 * Admin of the module "articles" of the tests of the MCP tools: a translated entity (Article) whose translations
 * carry the blocks (area "master"); the area "sidebar" of the article itself, which carries none.
 */
class ArticleAdmin extends Admin
{
  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()->add(new ValueColumn('id'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()->addFieldset('general')
      ->add(ContentBlockField::create('master'))
      // The article itself does not carry blocks: an area without owner
      ->add(ContentBlockField::create('sidebar', ['owner' => EditorStateFactory::OWNER_OBJECT]));
  }
}
