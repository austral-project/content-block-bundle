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

namespace Austral\ContentBlockBundle\Bridge\Admin\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral ContentBlock Objects Type.
 *
 * The objects of a field "objects", chosen one by one and sorted by the editor: a multiple choice whose submitted
 * values keep their order (one hidden input by object, in the order of the list; ChoiceType gives the choices in the
 * order of the values). Rendered by the form theme of the editor (list with move up / down / remove, a select to add).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class ContentBlockObjectsType extends AbstractType
{
  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults(['multiple' => true, 'expanded' => false, 'max' => null])
      ->setAllowedValues('multiple', [true])
      ->setAllowedValues('expanded', [false])
      ->setAllowedTypes('max', ['null', 'int']);
  }

  /**
   * {@inheritDoc}
   */
  public function finishView(FormView $view, FormInterface $form, array $options): void
  {
    $labels = [];
    $collect = static function (array $choices) use (&$collect, &$labels): void {
      foreach ($choices as $choice)
      {
        if ($choice instanceof ChoiceGroupView)
        {
          $collect($choice->choices);
        }
        elseif ($choice instanceof ChoiceView)
        {
          $labels[$choice->value] = \is_string($choice->label) ? $choice->label : $choice->value;
        }
      }
    };
    $collect($view->vars['choices'] ?? []);
    $view->vars['content_block_labels'] = $labels;
    $view->vars['content_block_max'] = $options['max'];
  }

  /**
   * {@inheritDoc}
   */
  public function getParent(): string
  {
    return ChoiceType::class;
  }

  /**
   * {@inheritDoc}
   */
  public function getBlockPrefix(): string
  {
    return 'austral_content_block_objects';
  }
}
