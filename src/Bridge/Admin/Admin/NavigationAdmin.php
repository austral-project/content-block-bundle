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

namespace Austral\ContentBlockBundle\Bridge\Admin\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Layout\Fieldset;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Austral Navigation Admin.
 *
 * Module navigation: the menus of links called in the layout (austral_navigation('keyname')), by domain and by
 * language (NavigationTranslate). Form: name and state of the translation, keyname and template (root), CSS class and
 * the editor of its links (area "master" of its translation). A navigation is never kept in the render cache.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class NavigationAdmin extends Admin
{
  use TranslatedFieldsTrait;

  /**
   * NavigationAdmin constructor
   *
   * @param AuthorizationCheckerInterface $authorizationChecker
   */
  public function __construct(private readonly AuthorizationCheckerInterface $authorizationChecker)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $event->getQueryBuilder()->orderBy("{$event->getRootAlias()}.keyname", 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('name', ['getter' => static fn (object $navigation): string => $navigation instanceof \Stringable ? (string) $navigation : '']))
      ->add(new ValueColumn('keyname'))
      ->add(new DateColumn('updated', ['date_format' => 'd/m/Y']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()->add(new SearchFilter('search', ['properties' => ['keyname']]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    if (!$event->getObject() instanceof NavigationInterface)
    {
      return;
    }
    $mapper = $event->getMapper();
    $isRoot = $this->authorizationChecker->isGranted('ROLE_ROOT');
    $mapper->addFieldset('devConfig', 'fieldset.dev.config')
      ->setCollapse(true)
      ->setVisible($isRoot)
      ->add(TextField::create('keyname', ['visible' => $isRoot, 'constraints' => [new NotBlank(message: 'errors.required')]]))
      ->add(TextField::create('templatePath', ['label' => 'content_block.library.fields.template_path', 'helper' => 'content_block.library.helpers.template_path', 'visible' => $isRoot]));
    $mapper->addFieldset('right', false, Fieldset::POSITION_RIGHT)
      ->add(self::translatedEnabled());
    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(self::translatedName())
      ->add(TextField::create('cssClass', ['label' => 'content_block.editor.css_class']));
    $mapper->addFieldset('content', 'content_block.navigation.fieldset')
      ->add(ContentBlockField::create(ComponentsInterface::DEFAULT_AREA));
  }
}
