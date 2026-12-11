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

namespace Austral\ContentBlockBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\ContentBlockBundle\Exception\ContentBlockInUseException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral In Use Exception Listener.
 *
 * An EditorComponent or a Library still used by blocks is not deleted (DoctrineListener throws a
 * ContentBlockInUseException when it is removed): on a page of the admin, the error becomes a translated message and
 * the user goes back to the list of the module, instead of an error page.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class InUseExceptionListener
{
  /**
   * InUseExceptionListener constructor
   *
   * @param ModuleRegistry      $modules
   * @param AdminUrlGenerator   $urls
   * @param TranslatorInterface $translator
   */
  public function __construct(
    private readonly ModuleRegistry $modules,
    private readonly AdminUrlGenerator $urls,
    private readonly TranslatorInterface $translator,
  ) {
  }

  /**
   * onException
   *
   * @param ExceptionEvent $event
   *
   * @return void
   */
  public function onException(ExceptionEvent $event): void
  {
    $request = $event->getRequest();
    $path = $request->attributes->get(AdminRouteLoader::ATTRIBUTE_MODULE);
    $exception = $event->getThrowable();
    while (null !== $exception && !$exception instanceof ContentBlockInUseException)
    {
      $exception = $exception->getPrevious();
    }
    if (null === $exception || !$request->attributes->get(AdminRouteLoader::ATTRIBUTE_ADMIN) || !\is_string($path) || !$this->modules->has($path))
    {
      return;
    }
    $session = $request->hasSession() ? $request->getSession() : null;
    if ($session instanceof FlashBagAwareSessionInterface)
    {
      $session->getFlashBag()->add('error', $exception->trans($this->translator));
    }
    $event->setResponse(new RedirectResponse($this->urls->definition($this->modules->get($path))));
  }
}
