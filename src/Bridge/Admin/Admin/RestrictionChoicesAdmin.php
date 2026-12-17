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
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Bridge\Admin\Restriction\RestrictionChoices;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Restriction Choices Admin.
 *
 * Page module of the choices of a restriction for an owner class (GET ?kind=ids|areas&owner=<short classname>): JSON
 * [{value, label}], "all" first, read by the select of design-bundle (option source) when the owner class of a
 * restriction changes. The user also needs the right to edit the components or the libraries (their restrictions).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RestrictionChoicesAdmin extends Admin
{
  /**
   * The objects of the owner class.
   */
  public const string KIND_IDS = 'ids';

  /**
   * The areas of the owner class.
   */
  public const string KIND_AREAS = 'areas';

  /**
   * RestrictionChoicesAdmin constructor
   *
   * @param RestrictionChoices  $choices
   * @param ModuleRegistry      $modules
   * @param ModuleAccess        $moduleAccess
   * @param TranslatorInterface $translator
   */
  public function __construct(
    private readonly RestrictionChoices $choices,
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly TranslatorInterface $translator,
  ) {
  }

  /**
   * choices
   * The choices of a kind for an owner class.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedHttpException when the user cannot edit the components nor the libraries
   * @throws NotFoundHttpException     for an unknown kind
   */
  public function choices(PageAdminEvent $event): void
  {
    if (!$this->canEditRestrictions())
    {
      throw new AccessDeniedHttpException('The restrictions cannot be edited by the user.');
    }
    $request = $event->getRequest();
    $kind = $request->query->get('kind');
    $owner = $request->query->get('owner');
    $owner = \is_string($owner) && '' !== $owner ? $owner : null;
    $choices = match ($kind)
    {
      self::KIND_IDS => $this->choices->objects($owner),
      self::KIND_AREAS => $this->choices->areas($owner),
      default => throw new NotFoundHttpException('Unknown kind of choices.'),
    };
    $json = [['value' => RestrictionModel::ALL, 'label' => $this->translator->trans('content_block.editor_component.restrictions.all', [], 'austral')]];
    foreach ($choices as $label => $value)
    {
      $json[] = ['value' => $value, 'label' => (string) $label];
    }
    $response = new JsonResponse($json);
    $response->headers->set('Cache-Control', 'no-store, private');
    $event->setResponse($response);
  }

  /**
   * canEditRestrictions
   * The user can edit the components or the libraries (the admins of the restrictions).
   *
   * @return bool
   */
  private function canEditRestrictions(): bool
  {
    foreach ([EditorComponentAdmin::class, LibraryAdmin::class] as $admin)
    {
      $definition = AdminModules::byAdmin($this->modules, $admin);
      if (null !== $definition && $this->moduleAccess->isGranted($definition, ModuleAction::EDIT))
      {
        return true;
      }
    }

    return false;
  }
}
