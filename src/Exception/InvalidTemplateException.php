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

namespace Austral\ContentBlockBundle\Exception;

/**
 * Austral Invalid Template Exception.
 *
 * Thrown by the TemplateResolver when a template path read in the database is not allowed (".." segment, absolute
 * path, null byte, stream wrapper, other extension than .twig). The renderer catches it: the block is rendered with
 * the fallback template.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class InvalidTemplateException extends \InvalidArgumentException
{
  /**
   * InvalidTemplateException constructor
   *
   * @param string $template
   */
  public function __construct(string $template)
  {
    parent::__construct(\sprintf('The template "%s" is not allowed: a template is "@Namespace/path.twig" or a path relative to "austral_content_block.template_root", ending with ".twig", without "..", "\\", ":" nor null byte.', addcslashes($template, "\0..\37")));
  }
}
