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

namespace Austral\ContentBlockBundle\Bridge\Mcp;

use Austral\FormBundle\Form\Type\AustralFormType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Mcp Call.
 *
 * What the MCP tools that change the blocks or the models share around a call: the options of a form built for a call
 * (no CSRF token: the call is authenticated by its token), and the rollback after a failure.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class McpCall
{
  /**
   * formOptions
   * The options of a form built for a call: without CSRF token, when the CSRF extension of the form component is
   * enabled (the option "csrf_protection" exists only then).
   *
   * @param FormRegistryInterface $formRegistry
   * @param array<string, mixed>  $options
   *
   * @return array<string, mixed>
   */
  public static function formOptions(FormRegistryInterface $formRegistry, array $options = []): array
  {
    if ($formRegistry->getType(AustralFormType::class)->getOptionsResolver()->isDefined('csrf_protection'))
    {
      $options['csrf_protection'] = false;
    }

    return $options;
  }

  /**
   * rollback
   * After a failure: the EntityManager is cleared, so nothing of the call is saved by a later flush of the request,
   * and the services that keep entities are reset; the entities are loaded again from the database when they are
   * needed. A failure of the rollback is logged: the error of the call is the one given.
   *
   * @param EntityManagerInterface   $entityManager
   * @param iterable<ResetInterface> $resettables   the services of the request that keep entities
   * @param LoggerInterface|null     $logger
   * @param string                   $message       the message logged when the rollback fails, with "{message}"
   *
   * @return void
   */
  public static function rollback(EntityManagerInterface $entityManager, iterable $resettables, ?LoggerInterface $logger, string $message): void
  {
    try
    {
      $entityManager->clear();
      // Their entities are no longer managed: the next call of the request loads them again
      foreach ($resettables as $resettable)
      {
        $resettable->reset();
      }
    }
    catch (\Throwable $exception)
    {
      $logger?->error($message, ['message' => $exception->getMessage(), 'exception' => $exception]);
    }
  }
}
