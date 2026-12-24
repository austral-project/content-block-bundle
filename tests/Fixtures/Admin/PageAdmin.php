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
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\ListBundle\Column\ValueColumn;

/**
 * Admin of the pages of the functional tests: the editors of the blocks of the areas "master" and "hero"
 * (limited to one container "hero", see AdminKernel).
 */
class PageAdmin extends Admin
{
  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()->add(new ValueColumn('title'));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()->addFieldset('general')
      ->add(ContentBlockField::create('master'))
      ->add(ContentBlockField::create('hero'))
      ->add(ContentBlockField::create('banner'));
  }
}
