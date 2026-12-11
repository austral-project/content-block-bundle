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
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\GuidelineInterface;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\TextField;
use Austral\ListBundle\Column\ValueColumn;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Austral Guideline Admin.
 *
 * Module content-block/guideline: the pages of demonstration of the components (the only owner whose first level is
 * not a container). Form: name, keyname, category, the component shown and the editor of its blocks (area "master").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class GuidelineAdmin extends Admin
{
  /**
   * GuidelineAdmin constructor
   *
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    if ($event->is(QueryAdminEvent::CONTEXT_LIST) || $event->is(QueryAdminEvent::CONTEXT_EXPORT))
    {
      $alias = $event->getRootAlias();
      $event->getQueryBuilder()->orderBy("{$alias}.category", 'ASC')->addOrderBy("{$alias}.position", 'ASC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->add(new ValueColumn('name'))
      ->add(new ValueColumn('keyname'))
      ->add(new ValueColumn('category'))
      ->add(new ValueColumn('editorComponent', ['label' => 'content_block.guideline.fields.editor_component']));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()->add(new SearchFilter('search', ['properties' => ['name', 'keyname', 'category']]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    if (!$event->getObject() instanceof GuidelineInterface)
    {
      return;
    }
    $mapper = $event->getMapper();
    $mapper->addFieldset('generalInformation', 'fieldset.generalInformation')
      ->add(TextField::create('name', ['required' => true, 'constraints' => [new NotBlank(message: 'errors.required')]]))
      ->add(TextField::create('keyname'))
      ->add(TextField::create('category', ['form_options' => ['empty_data' => 'default']]))
      ->add(EntityField::create('editorComponent', $this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), ['label' => 'content_block.guideline.fields.editor_component']));
    $mapper->addFieldset('content', 'content_block.editor.fieldset')
      ->add(ContentBlockField::create(ComponentsInterface::DEFAULT_AREA));
  }
}
