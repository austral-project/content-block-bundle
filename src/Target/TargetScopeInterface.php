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

namespace Austral\ContentBlockBundle\Target;

/**
 * Austral Target Scope Interface.
 *
 * The entities of the targets that the current user may choose in the admin (fields "object" / "objects", selector of
 * the internal links): a scope can hide some of them (domain-bundle: those of the domains of the user). An entity
 * already chosen stays shown. The links of the website are not concerned. Tagged austral_content_block.target_scope
 * (automatic for the classes of the application implementing this interface).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface TargetScopeInterface
{
  /**
   * Tag of the scopes.
   */
  public const string TAG = 'austral_content_block.target_scope';

  /**
   * isAllowed
   *
   * @param object $entity An enabled entity of a target
   *
   * @return bool False when the current user may not choose it
   */
  public function isAllowed(object $entity): bool;
}
