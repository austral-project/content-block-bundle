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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Write;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Form Data.
 *
 * The data that a browser would submit for a form as it is: by name of child, the view data of each input (a choice,
 * even expanded, by its values). Submitted again, it gives the same data: the base of a submission of the editor of the
 * blocks, which the MCP tools change only where the AI asks it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class FormData
{
  /**
   * submitted
   *
   * @param FormInterface<mixed> $form
   *
   * @return mixed an array by name of child for a compound form, the view data of an input
   */
  public static function submitted(FormInterface $form): mixed
  {
    if (!$form->getConfig()->getCompound() || self::isChoice($form))
    {
      return $form->getViewData();
    }
    $data = [];
    foreach ($form as $name => $child)
    {
      $data[(string) $name] = self::submitted($child);
    }

    return $data;
  }

  /**
   * isChoice
   * A choice field: expanded, its children are its choices, submitted by their values.
   *
   * @param FormInterface<mixed> $form
   *
   * @return bool
   */
  public static function isChoice(FormInterface $form): bool
  {
    for ($type = $form->getConfig()->getType(); null !== $type; $type = $type->getParent())
    {
      if ($type->getInnerType() instanceof ChoiceType)
      {
        return true;
      }
    }

    return false;
  }
}
