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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Model;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Security\ModuleRoles;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Model Access.
 *
 * The rights of the tools of the models: the module of the components of the admin (EditorComponentAdmin, found by
 * its Admin: AdminModules::byAdmin()), with the action of the tool ("list" to read, "create", "edit"), as the pages of
 * the admin. The tools are global (mcp-bundle lists them by one role): the role of the action of the module is the
 * role of the tool (ModuleRoles); the call checks the right of the module itself (Module::isGranted(): its "list" role
 * too, the action not disabled, the rights by object) and the access to the admin. A model is found by its id or its
 * keyname, through the restrictions of the module (ModuleEntities).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelAccess
{
  /**
   * Role of a tool when the application has no module of the components, or its action is disabled: no user has it.
   */
  public const string NO_MODULE_ROLE = 'ROLE_CONTENT_BLOCK_MODELS_UNAVAILABLE';

  /**
   * Argument: the keyname of the model.
   */
  public const string ARGUMENT_KEYNAME = 'keyname';

  /**
   * Argument: the id of the model.
   */
  public const string ARGUMENT_ID = 'id';

  /**
   * ModelAccess constructor
   *
   * @param ModuleRegistry                $modules
   * @param ModuleFactory                 $moduleFactory
   * @param ModuleEntities                $entities
   * @param EntityManagerInterface        $entityManager
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param RequestStack                  $requestStack
   */
  public function __construct(
    private readonly ModuleRegistry $modules,
    private readonly ModuleFactory $moduleFactory,
    private readonly ModuleEntities $entities,
    private readonly EntityManagerInterface $entityManager,
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly RequestStack $requestStack,
  ) {
  }

  /**
   * role
   * The role of a tool: the role of the action of the module of the components; when the action is disabled
   * (disabledActions), a role that no user is given (a root user still has it: the call refuses the action).
   *
   * @param string $action ModuleAction::LIST, CREATE or EDIT
   *
   * @return string
   */
  public function role(string $action): string
  {
    $definition = $this->definition();

    return null !== $definition && ModuleAccess::isAvailable($definition, $action) ? ModuleRoles::role($definition, $action) : self::NO_MODULE_ROLE;
  }

  /**
   * module
   * The module of the components, its action granted to the user.
   *
   * @param string $action
   *
   * @return Module
   *
   * @throws McpToolException when the application has no module of the components, or the user has not its action
   */
  public function module(string $action): Module
  {
    $definition = $this->definition();
    $module = null !== $definition && $this->authorizationChecker->isGranted(UserInterface::ROLE_ADMIN_ACCESS) ? $this->moduleFactory->create($definition) : null;
    if (null === $module || !$module->isGranted($action))
    {
      throw new McpToolException('content_block.mcp.model_errors.forbidden', ['%action%' => $action]);
    }

    return $module;
  }

  /**
   * request
   * The request of the MCP call.
   *
   * @return Request
   *
   * @throws \LogicException outside of a request
   */
  public function request(): Request
  {
    return $this->requestStack->getCurrentRequest() ?? throw new \LogicException('The tools of the models need the request of the MCP call.');
  }

  /**
   * find
   * The model asked by its id or its keyname (arguments "id", "keyname"), in the module, the action granted on it.
   *
   * @param Module               $module
   * @param array<string, mixed> $arguments
   * @param string               $action
   *
   * @return EditorComponentInterface
   *
   * @throws McpToolException when neither the id nor the keyname is given, or no model of the module has them
   */
  public function find(Module $module, array $arguments, string $action): EditorComponentInterface
  {
    $id = \is_string($arguments[self::ARGUMENT_ID] ?? null) && '' !== $arguments[self::ARGUMENT_ID] ? $arguments[self::ARGUMENT_ID] : null;
    $keyname = \is_string($arguments[self::ARGUMENT_KEYNAME] ?? null) && '' !== $arguments[self::ARGUMENT_KEYNAME] ? $arguments[self::ARGUMENT_KEYNAME] : null;
    if (null === $id && null === $keyname)
    {
      throw new McpToolException('content_block.mcp.model_errors.model_required');
    }
    if (null === $id)
    {
      $ids = $this->entityManager->createQueryBuilder()
        ->select('component.id AS id')
        ->from($this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), 'component')
        ->where('component.keyname = :keyname')
        ->setParameter('keyname', $keyname)
        ->setMaxResults(2)
        ->getQuery()
        ->getSingleColumnResult();
      if (1 !== \count($ids))
      {
        throw new McpToolException([] === $ids ? 'content_block.mcp.model_errors.unknown_model' : 'content_block.mcp.model_errors.keyname_twice', ['%keyname%' => (string) $keyname]);
      }
      $id = (string) $ids[0];
    }
    $component = $this->entities->findInModule($module, $this->request(), $id, $action);
    if (!$component instanceof EditorComponentInterface)
    {
      throw new McpToolException('mcp.errors.not_found', ['%id%' => $id]);
    }

    return $component;
  }

  /**
   * definition
   * The module of the components, null when the application has none enabled.
   *
   * @return ModuleDefinition|null
   */
  private function definition(): ?ModuleDefinition
  {
    return AdminModules::byAdmin($this->modules, EditorComponentAdmin::class);
  }
}
