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

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorStateFactory;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\FormBundle\Field\Field;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral ContentBlock Field.
 *
 * The editor of the blocks of an area, added by the Admin of the owner in its configureFormMapper(): one field by
 * area, placed where the Admin wants it (a fieldset of its own, usually).
 *
 *   $mapper->addFieldset('content', 'fieldset.content')
 *     ->add(ContentBlockField::create('master'))
 *     ->add(ContentBlockField::create('description', ['label' => 'fields.description.entitled']));
 *
 * Owner of the blocks (option "owner", see EditorStateFactory): "auto" (the object of the form when it carries blocks,
 * else its current translation), "object" or "translation" (a master and its translations both carry blocks). The
 * field is named contentBlocks_<area>; its value is read from the object of the form (the getter gives the object,
 * turned into the state of the editor by ContentBlockEditorType) and never written to it: the blocks are saved by
 * EditorSaver with the owner (AdminEvents::FORM_SAVE_BEFORE).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockField extends Field
{
  /**
   * Prefix of the name of the field (followed by the area).
   */
  public const string NAME_PREFIX = 'contentBlocks_';

  /**
   * @var class-string|null
   */
  protected ?string $symfonyType = ContentBlockEditorType::class;

  /**
   * create
   *
   * @param string               $area    area of the owner (letters, digits, "_", "-")
   * @param array<string, mixed> $options options of form-bundle, and "owner" (auto, object or translation)
   *
   * @return self
   */
  public static function create(string $area = ComponentsInterface::DEFAULT_AREA, array $options = []): self
  {
    return new self(self::NAME_PREFIX.$area, ['area' => $area] + $options);
  }

  /**
   * {@inheritDoc}
   */
  protected function configureOptions(OptionsResolver $resolver): void
  {
    parent::configureOptions($resolver);
    $resolver->setDefaults([
      'area' => ComponentsInterface::DEFAULT_AREA,
      'owner' => EditorStateFactory::OWNER_AUTO,
      'label' => false,
      'auto_constraints' => false,
      // The form of the editor receives the object of the form, and never writes into it
      'getter' => static fn (object $object): object => $object,
      'setter' => static function (object $object, mixed $state): void {
      },
    ]);
    $resolver->setAllowedTypes('area', 'string')
      ->setAllowedValues('area', static fn (string $area): bool => 1 === preg_match(ContentBlockEditorType::AREA_PATTERN, $area))
      ->setAllowedValues('owner', [EditorStateFactory::OWNER_AUTO, EditorStateFactory::OWNER_OBJECT, EditorStateFactory::OWNER_TRANSLATION]);
  }

  /**
   * {@inheritDoc}
   */
  public function getSymfonyOptions(): array
  {
    $options = parent::getSymfonyOptions();
    $options['area'] = $this->options['area'];
    $options['owner'] = $this->options['owner'];

    return $options;
  }
}
