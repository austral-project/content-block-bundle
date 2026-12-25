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

use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ObjectAdminEvent;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Field\TextField;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Austral Keyname Trait.
 *
 * The keyname of the Library and Navigation modules, unique by domain: its field, and the one of a copy.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait KeynameTrait
{
  /**
   * keyname
   *
   * @param FormAdminEvent $event
   * @param bool           $isRoot the field is for the root only
   *
   * @return TextField
   */
  private function keyname(FormAdminEvent $event, bool $isRoot): TextField
  {
    return TextField::create('keyname', [
      'visible' => $isRoot,
      'required' => false,
      'auto_constraints' => false,
      'constraints' => [new Callback(fn (mixed $keyname, ExecutionContextInterface $context) => $this->validateUniqueKeyname($context, $event))],
      'helper' => 'content_block.library.helpers.keyname',
    ]);
  }

  /**
   * validateUniqueKeyname
   * A keyname belongs to one library (or navigation) by domain: the ones of the variant of the module (the domain of
   * the list), of the domain of the object without variant. The keyname is the one of the object: made from the text
   * typed (lowercase, without accent...).
   *
   * @param ExecutionContextInterface $context
   * @param FormAdminEvent            $event
   *
   * @return void
   */
  private function validateUniqueKeyname(ExecutionContextInterface $context, FormAdminEvent $event): void
  {
    $object = $event->getObject();
    $keyname = $object instanceof LibraryInterface || $object instanceof NavigationInterface ? $object->getKeyname() : null;
    if (null === $keyname || '' === $keyname)
    {
      return;
    }
    $queryBuilder = $event->getModule()->getEntityManager()->getDoctrineEntityManager()->createQueryBuilder()
      ->select('COUNT(root.id)')
      ->from($event->getModule()->getEntityClass() ?? $object::class, 'root')
      ->where('root.keyname = :keyname')
      ->andWhere('root.id != :id')
      ->setParameter('keyname', $keyname)
      ->setParameter('id', $object->getId());
    $variants = $event->getModule()->getVariants();
    foreach ($variants as $variant)
    {
      if (null !== $variant->query)
      {
        ($variant->query)($queryBuilder, 'root');
      }
    }
    if ([] === $variants && $object instanceof FilterByDomainInterface)
    {
      if (null === $object->getDomainId())
      {
        $queryBuilder->andWhere('root.domainId IS NULL');
      }
      else
      {
        $queryBuilder->andWhere('root.domainId = :domainId')->setParameter('domainId', $object->getDomainId());
      }
    }
    if ((int) $queryBuilder->getQuery()->getSingleScalarResult() > 0)
    {
      $context->buildViolation('content_block.library.errors.keyname_unique')->setParameter('%keyname%', $keyname)->addViolation();
    }
  }

  /**
   * duplicate
   * The copy gets a free keyname, made from the one of its source, and its translations are disabled
   * (AdminEvents::DUPLICATE).
   *
   * @param ObjectAdminEvent $event
   *
   * @return void
   */
  protected function duplicate(ObjectAdminEvent $event): void
  {
    $copy = $event->getObject();
    if (!$copy instanceof LibraryInterface && !$copy instanceof NavigationInterface)
    {
      return;
    }
    $copy->setKeyname($this->keynames->generate($copy instanceof LibraryInterface ? LibraryInterface::class : NavigationInterface::class, (string) $copy->getKeyname(), (string) $copy->getId()));
    foreach ($copy instanceof TranslateMasterInterface ? $copy->getTranslates() : [] as $translation)
    {
      if (method_exists($translation, 'setIsEnabled'))
      {
        $translation->setIsEnabled(false);
      }
    }
  }
}
