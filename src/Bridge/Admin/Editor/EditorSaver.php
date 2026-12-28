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

namespace Austral\ContentBlockBundle\Bridge\Admin\Editor;

use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowsType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockStylesType;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Video\OEmbedResolver;
use Austral\ContentBlockBundle\Video\VideoUrlParser;
use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\EntityFileBundle\File\Upload\FileUploader;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Editor Saver.
 *
 * Saves a submitted and valid editor into the entities, before the flush of the owner by the admin (one transaction):
 * - the blocks added are created (Component of the application, attached to the owner and the area), the blocks
 *   removed in the browser are deleted (their values and the blocks still inside them too; the blocks moved out of
 *   them are kept);
 * - the place of every block (parent, slot, positions numbered again from 0 in each parent and slot), its state, its
 *   variant (one of its EditorComponent, the default one otherwise), its styles, anchor and CSS class;
 * - the values of the forms (already normalised by their types): attached to their block, list or group, row and
 *   position; a new value without anything is not created; the rows removed in the browser are deleted; the oEmbed of
 *   a video whose URL changed is read again (OEmbedResolver: never at render);
 * - a block duplicated in the browser gets a copy of the files of its source (images and files are not in the form);
 * - the date of the change of the blocks of the owner;
 * - the Component of each block, given to the EditorState (EditorState::savedComponent(): the id of a new block).
 *
 * The cache of the blocks is invalidated by the listener of the cache (lot 3) when the entities are flushed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EditorSaver
{
  /**
   * EditorSaver constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param VideoUrlParser         $videoUrlParser
   * @param OEmbedResolver         $oEmbedResolver
   * @param Mapping<object>        $mapping        mapping of the files of the values (entity-file-bundle)
   * @param FileUploader<object>   $fileUploader   copy of the files of a duplicated block
   * @param LoggerInterface|null   $logger
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly VideoUrlParser $videoUrlParser,
    private readonly OEmbedResolver $oEmbedResolver,
    private readonly Mapping $mapping,
    private readonly FileUploader $fileUploader,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * save
   *
   * @param FormInterface<mixed> $editor form of the editor, submitted and valid
   * @param EditorState          $state
   *
   * @return void
   */
  public function save(FormInterface $editor, EditorState $state): void
  {
    $submission = EditorSubmission::fromForm($editor);
    $components = $this->components($submission, $state);
    $state->saved($components);
    $breakpoints = array_map('strval', array_keys($state->breakpoints));
    foreach ($submission->entries as $key => $entry)
    {
      $component = $components[$key];
      $component->setParent('' !== $entry['parent'] ? ($components[$entry['parent']] ?? null) : null);
      $component->setSlot($entry['slot']);
      $component->setIsEnabled($entry['enabled']);
      $this->settings($component, $entry['form'], $entry['block'], $breakpoints);
      $this->blockValues($entry['form'], $entry['block'], $component, $state);
      $source = $submission->entries[$entry['source']]['block'] ?? $state->block($entry['source']);
      if ($entry['block']->isNew() && null !== $source && !$source->isNew() && $source->candidateKey() === $entry['block']->candidateKey()
        && $entry['form']->has(ContentBlockBlockType::VALUES))
      {
        $this->copyFiles($entry['form']->get(ContentBlockBlockType::VALUES), $source, null, 0);
      }
    }
    $this->remove($state, $submission);
    $state->owner->setComponentsUpdated(new \DateTime());
  }

  /**
   * components
   * The Component of every block of the submission (created for a new block), their positions numbered again from 0
   * in each parent and slot.
   *
   * @param EditorSubmission $submission
   * @param EditorState      $state
   *
   * @return array<string, ComponentInterface>
   */
  private function components(EditorSubmission $submission, EditorState $state): array
  {
    $components = [];
    foreach ($submission->entries as $key => $entry)
    {
      $components[$key] = $entry['block']->component ?? $this->create($state, $entry['block']);
    }
    foreach ($submission->siblings() as $keys)
    {
      foreach ($keys as $position => $key)
      {
        $components[$key]->setPosition($position);
      }
    }

    return $components;
  }

  /**
   * blockValues
   * The values of a block attached, the rows removed from its lists and groups deleted.
   *
   * @param FormInterface<mixed> $form      block form
   * @param EditorBlock          $block
   * @param ComponentInterface   $component
   * @param EditorState          $state
   *
   * @return void
   */
  private function blockValues(FormInterface $form, EditorBlock $block, ComponentInterface $component, EditorState $state): void
  {
    $reached = [];
    $lists = [];
    if ($form->has(ContentBlockBlockType::VALUES))
    {
      $this->values($form->get(ContentBlockBlockType::VALUES), $component, $state, null, 0, $reached, $lists);
    }
    foreach ($block->allValues() as $value)
    {
      $parentId = $value->getParent()?->getId();
      if (null !== $parentId && isset($lists[$parentId]) && !isset($reached[$value->getId()]))
      {
        $this->entityManager->remove($value);
      }
    }
  }

  /**
   * create
   * A new Component of the owner and the area, persisted.
   *
   * @param EditorState $state
   * @param EditorBlock $block
   *
   * @return ComponentInterface
   */
  private function create(EditorState $state, EditorBlock $block): ComponentInterface
  {
    $class = $state->componentClass;
    /** @var ComponentInterface $component */
    $component = new $class();
    $component->setObjectClassname($state->owner->getClassname())
      ->setObjectId($state->owner->getId())
      ->setArea($state->area)
      ->setEditorComponent(null === $block->library ? $block->editorComponent : null)
      ->setLibrary($block->library);
    $this->entityManager->persist($component);

    return $component;
  }

  /**
   * settings
   * Variant, styles, anchor and CSS class of a block.
   *
   * @param ComponentInterface   $component
   * @param FormInterface<mixed> $form        block form
   * @param EditorBlock          $block
   * @param list<string>         $breakpoints
   *
   * @return void
   */
  private function settings(ComponentInterface $component, FormInterface $form, EditorBlock $block, array $breakpoints): void
  {
    $editorComponent = null === $block->library ? $block->editorComponent : null;
    $variant = ContentBlockBlockType::input($form, ContentBlockBlockType::VARIANT);
    $variants = $editorComponent?->getVariants() ?? [];
    $component->setVariant(isset($variants[$variant]) ? $variant : $editorComponent?->getDefaultVariant());
    if ($form->has(ContentBlockBlockType::STYLES))
    {
      $component->setStyles(ContentBlockStylesType::styles($form->get(ContentBlockBlockType::STYLES), $component->getStyles(), $breakpoints));
    }
    $anchor = LinkFactory::anchor(ContentBlockBlockType::input($form, ContentBlockBlockType::ANCHOR));
    $component->setAnchor($anchor);
    $cssClass = preg_replace('/\s+/', ' ', ContentBlockBlockType::input($form, ContentBlockBlockType::CSS_CLASS));
    $component->setCssClass(null === $cssClass || '' === $cssClass ? null : $cssClass);
  }

  /**
   * values
   * Attaches the values of the forms of a block, or of a row of a list or a group.
   *
   * @param FormInterface<mixed>         $form      form of the values (of the block or of a row)
   * @param ComponentInterface           $component
   * @param EditorState                  $state
   * @param ComponentValueInterface|null $parent    value of the list or the group of the row
   * @param int                          $row
   * @param array<string, true>          $reached   ids of the values kept
   * @param array<string, true>          $lists     ids of the values of the lists and groups kept
   *
   * @return void
   */
  private function values(FormInterface $form, ComponentInterface $component, EditorState $state, ?ComponentValueInterface $parent, int $row, array &$reached, array &$lists): void
  {
    foreach ($form as $child)
    {
      $listValue = $child->getConfig()->getOption('list_value');
      if ($child->getConfig()->getType()->getInnerType() instanceof ContentBlockRowsType && $listValue instanceof ComponentValueInterface)
      {
        $rows = iterator_to_array($child);
        uksort($rows, static function (string|int $a, string|int $b) use ($rows): int {
          $positionA = $rows[$a]->has(ContentBlockRowType::POSITION) ? (int) $rows[$a]->get(ContentBlockRowType::POSITION)->getData() : 0;
          $positionB = $rows[$b]->has(ContentBlockRowType::POSITION) ? (int) $rows[$b]->get(ContentBlockRowType::POSITION)->getData() : 0;

          return [$positionA, (string) $a] <=> [$positionB, (string) $b];
        });
        if ([] === $rows && !$state->isLoaded($listValue))
        {
          continue;
        }
        $this->attach($listValue, $component, $parent, $row);
        $reached[$listValue->getId()] = true;
        $lists[$listValue->getId()] = true;
        $index = 0;
        foreach ($rows as $rowForm)
        {
          $this->values($rowForm, $component, $state, $listValue, $index++, $reached, $lists);
        }
        continue;
      }
      $value = $child->getData();
      if (!$value instanceof ComponentValueInterface || (!$state->isLoaded($value) && $this->isEmpty($value)))
      {
        continue;
      }
      $this->attach($value, $component, $parent, $row);
      $reached[$value->getId()] = true;
      $this->video($value, $state);
    }
  }

  /**
   * attach
   *
   * @param ComponentValueInterface      $value
   * @param ComponentInterface           $component
   * @param ComponentValueInterface|null $parent
   * @param int                          $row
   *
   * @return void
   */
  private function attach(ComponentValueInterface $value, ComponentInterface $component, ?ComponentValueInterface $parent, int $row): void
  {
    $component->addComponentValue($value);
    $value->setParent($parent)
      ->setRow($row)
      ->setPosition($value->getEditorComponentType()?->getPosition() ?? 0);
    if (!$this->entityManager->contains($value))
    {
      $this->entityManager->persist($value);
    }
  }

  /**
   * video
   * The oEmbed metadata (title, thumbnail) of a video whose URL changed.
   *
   * @param ComponentValueInterface $value
   * @param EditorState             $state
   *
   * @return void
   */
  private function video(ComponentValueInterface $value, EditorState $state): void
  {
    if ('video' !== $value->getEditorComponentType()?->getType() || ($state->isLoaded($value) && $state->originalContent($value) === $value->getContent()))
    {
      return;
    }
    $value->setDataValue('title', null)->setDataValue('thumbnail', null);
    $video = $this->videoUrlParser->parse($value->getContent());
    if (null === $video)
    {
      return;
    }
    foreach ($this->oEmbedResolver->resolve($video) as $key => $metadata)
    {
      $value->setDataValue($key, $metadata);
    }
  }

  /**
   * copyFiles
   * The images and files of the values of a block duplicated in the browser, copied from its source: same field, same
   * row, at every depth of the lists and groups.
   *
   * @param FormInterface<mixed> $form     form of the values of the copy (of the block or of a row)
   * @param EditorBlock          $source
   * @param string|null          $parentId id of the value of the list or the group of the source, null at the first level
   * @param int                  $row      row of the source
   *
   * @return void
   */
  private function copyFiles(FormInterface $form, EditorBlock $source, ?string $parentId, int $row): void
  {
    foreach ($form as $fieldId => $child)
    {
      $sourceValue = $source->value((string) $fieldId, $parentId, $row);
      if (!$child->getConfig()->getType()->getInnerType() instanceof ContentBlockRowsType)
      {
        $value = $child->getData();
        if ($value instanceof ComponentValueInterface)
        {
          $this->copyValueFiles($sourceValue, $value);
        }
        continue;
      }
      if (null === $sourceValue)
      {
        continue;
      }
      $sourceRows = $source->rows($sourceValue);
      foreach (array_values(iterator_to_array($child)) as $index => $rowForm)
      {
        if (isset($sourceRows[$index]))
        {
          $this->copyFiles($rowForm, $source, $sourceValue->getId(), $sourceRows[$index]);
        }
      }
    }
  }

  /**
   * copyValueFiles
   *
   * @param ComponentValueInterface|null $source
   * @param ComponentValueInterface      $destination
   *
   * @return void
   */
  private function copyValueFiles(?ComponentValueInterface $source, ComponentValueInterface $destination): void
  {
    if (!$source instanceof FileInterface || !$destination instanceof FileInterface)
    {
      return;
    }
    foreach (['image' => $source->getImage(), 'file' => $source->getFile()] as $fieldname => $filename)
    {
      $current = 'image' === $fieldname ? $destination->getImage() : $destination->getFile();
      if (null === $filename || null !== $current)
      {
        continue;
      }
      $fieldMapping = $this->mapping->getFieldsMappingByFieldname($source->getClassnameForMapping(), FieldFileMapping::class, $fieldname);
      if (!$fieldMapping instanceof FieldFileMapping)
      {
        continue;
      }
      try
      {
        $this->fileUploader->copyFilename($fieldMapping, $source, $destination);
        $this->fileUploader->copyFile($fieldMapping, $source, $destination);
      }
      catch (\Throwable $exception)
      {
        $this->logger?->warning('Content block: the {field} of the value {id} cannot be copied: {message}', ['field' => $fieldname, 'id' => $source->getId(), 'message' => $exception->getMessage()]);
      }
    }
  }

  /**
   * remove
   * The blocks removed in the browser, without the blocks moved out of them.
   *
   * @param EditorState      $state
   * @param EditorSubmission $submission
   *
   * @return void
   */
  private function remove(EditorState $state, EditorSubmission $submission): void
  {
    foreach ($state->blocks as $key => $block)
    {
      if (isset($submission->entries[$key]) || null === $block->component)
      {
        continue;
      }
      foreach ($block->component->getChildren()->toArray() as $child)
      {
        if (isset($submission->entries[$child->getId()]))
        {
          $block->component->getChildren()->removeElement($child);
        }
      }
      $this->entityManager->remove($block->component);
    }
  }

  /**
   * isEmpty
   * A value without content, date, file nor data.
   *
   * @param ComponentValueInterface $value
   *
   * @return bool
   */
  private function isEmpty(ComponentValueInterface $value): bool
  {
    return (null === $value->getContent() || '' === $value->getContent()) && null === $value->getDate() && null === $value->getImage()
      && null === $value->getFile() && null === $value->getLinkType() && null === $value->getLinkEntityKey() && [] === $value->getData();
  }
}
