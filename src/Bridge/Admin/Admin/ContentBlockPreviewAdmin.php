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
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Link\LinkPlaceholderResolver;
use Austral\ContentBlockBundle\Loader\ComponentLoader;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Render\RenderContextFactory;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\Contracts\Translate\TranslateChildInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Markup;

/**
 * Austral ContentBlock Preview Admin.
 *
 * Page module content-block-preview (not in the navigation): the preview of one saved block of the editor, loaded in
 * a sandboxed frame (no script, no form, no navigation of the admin). GET ?block=<id of the Component>:
 * - the user needs the role of this module AND the right to edit the owner of the block (an entity module of the class
 *   of the owner, or of its master for a translation): 403 otherwise, 404 for an unknown block;
 * - the block is rendered by the engine with its disabled blocks (includeDisabled) and without cache (the preview is
 *   never cached, nothing is written in the cache), on the channel of its owner (the html channels only);
 * - the page has its own Content-Security-Policy (no script; styles and images of the site) and the application can
 *   add its stylesheets by overriding the template (templates/bundles/AustralContentBlockBundle/admin/preview/).
 *
 * The preview shows the saved block: a change of the form is visible after the save.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockPreviewAdmin extends Admin
{
  /**
   * Template of the page of the preview.
   */
  public const string TEMPLATE = '@AustralContentBlock/admin/preview/preview.html.twig';

  /**
   * Policy of the page of the preview.
   */
  public const string CONTENT_SECURITY_POLICY = "default-src 'none'; style-src 'self'; img-src 'self' https: data:; font-src 'self'; media-src 'self' https:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'";

  /**
   * ContentBlockPreviewAdmin constructor
   *
   * @param EntityManagerInterface  $entityManager
   * @param ComponentLoader         $componentLoader
   * @param ContentBlockRenderer    $renderer
   * @param RenderContextFactory    $contextFactory
   * @param LinkPlaceholderResolver $linkResolver
   * @param ModuleRegistry          $modules
   * @param ModuleAccess            $moduleAccess
   * @param Environment             $twig
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly ComponentLoader $componentLoader,
    private readonly ContentBlockRenderer $renderer,
    private readonly RenderContextFactory $contextFactory,
    private readonly LinkPlaceholderResolver $linkResolver,
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly Environment $twig,
  ) {
  }

  /**
   * preview
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws NotFoundHttpException     when the block or its owner does not exist
   * @throws AccessDeniedHttpException when the user cannot edit the owner of the block
   */
  public function preview(PageAdminEvent $event): void
  {
    $id = $event->getRequest()->query->get('block');
    $component = \is_string($id) && 1 === preg_match('/^[A-Za-z0-9_-]{1,64}\z/', $id) ? $this->entityManager->find($this->entityManager->getClassMetadata(ComponentInterface::class)->getName(), $id) : null;
    $owner = $component instanceof ComponentInterface ? $this->owner($component) : null;
    if (!$component instanceof ComponentInterface || null === $owner)
    {
      throw new NotFoundHttpException('This block does not exist.');
    }
    if (!$this->canEdit($owner))
    {
      throw new AccessDeniedHttpException('The owner of this block cannot be edited by the user.');
    }
    $context = $this->contextFactory->create($owner->getContentBlockChannel(), $owner, [], null, false);
    $tree = $this->componentLoader->loadArea($owner, $component->getArea(), $context->locale, true);
    $block = self::find($tree->blocks, $component->getId());
    $html = null !== $block ? $this->linkResolver->replace($this->renderer->renderBlock($block, $context)) : '';
    $response = new Response($this->twig->render(self::TEMPLATE, ['content' => new Markup($html, 'UTF-8'), 'block' => $block]));
    $response->headers->set('Content-Security-Policy', self::CONTENT_SECURITY_POLICY);
    $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
    $response->headers->set('Cache-Control', 'no-store, private');
    $event->setResponse($response);
  }

  /**
   * owner
   * The owner of a block, null when it does not exist (or is not an owner).
   *
   * @param ComponentInterface $component
   *
   * @return ComponentsInterface|null
   */
  private function owner(ComponentInterface $component): ?ComponentsInterface
  {
    $classname = $component->getObjectClassname();
    $id = $component->getObjectId();
    if (null === $classname || null === $id)
    {
      return null;
    }
    foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata)
    {
      if (!$metadata->isMappedSuperclass && $metadata->getReflectionClass()->getShortName() === $classname && is_a($metadata->getName(), ComponentsInterface::class, true))
      {
        $owner = $this->entityManager->find($metadata->getName(), $id);

        return $owner instanceof ComponentsInterface ? $owner : null;
      }
    }

    return null;
  }

  /**
   * canEdit
   * The user can edit the owner (or the master of a translation) in one of the entity modules of its class.
   *
   * @param ComponentsInterface $owner
   *
   * @return bool
   */
  private function canEdit(ComponentsInterface $owner): bool
  {
    $entity = $owner instanceof TranslateChildInterface ? $owner->getMaster() : $owner;
    foreach ($this->modules->findByEntity($entity) as $definition)
    {
      if ($this->moduleAccess->isGranted($definition, ModuleAction::EDIT))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * find
   * A block of a tree by id, at any depth.
   *
   * @param list<Block> $blocks
   * @param string      $id
   *
   * @return Block|null
   */
  private static function find(array $blocks, string $id): ?Block
  {
    foreach ($blocks as $block)
    {
      if ($block->id === $id)
      {
        return $block;
      }
      $found = self::find($block->getChildren(), $id);
      if (null !== $found)
      {
        return $found;
      }
    }

    return null;
  }
}
