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

use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemType;
use Austral\ContentBlockBundle\Domain\OwnerDomainsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Placement\ParentContext;
use Austral\ContentBlockBundle\Placement\PlacementRules;
use Austral\ContentBlockBundle\Repository\ComponentRepository;
use Austral\ContentBlockBundle\Repository\ComponentValueRepository;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityFileBundle\File\Link\Generator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Editor State Factory.
 *
 * Loads the editor of an area of an owner for its form, without N+1: the blocks of the area (disabled ones included)
 * and their values in two queries (ComponentRepository::findForOwners(), ComponentValueRepository::findForComponents()),
 * the EditorComponents with their fields and the Libraries accessible in the content in one query each, shared by the
 * editors of the request (kept until kernel.reset). Nothing is read at construction.
 *
 * The places where each candidate can go (EditorState::getPlacements()) are computed with the PlacementRules from the
 * first level of the area, through the containers, the layout blocks and their slots that can be placed, up to
 * austral_content_block.layout_max_depth: the panel "add" and the drag and drop of the editor offer only these
 * candidates; the save checks them again (EditorValidator).
 *
 * The container "auto" of an area (austral_content_block.areas) is a fixed block (EditorBlock::$fixed): its first block
 * at the first level, or a new block added first when the area has none, it can be placed there and the maximum of
 * containers is not reached. The new block has the same key at each request (autoKey()): it is saved with the owner.
 *
 * Owner of the editor of an object (option "owner" of ContentBlockField):
 * - OWNER_AUTO: the object when it is an owner (ComponentsInterface), else its current translation when it is one;
 * - OWNER_OBJECT: the object (a master that carries blocks shared by its languages);
 * - OWNER_TRANSLATION: its current translation (blocks by language), even when the master is an owner too.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EditorStateFactory implements ResetInterface
{
  public const string OWNER_AUTO = 'auto';
  public const string OWNER_OBJECT = 'object';
  public const string OWNER_TRANSLATION = 'translation';

  /**
   * @var array<string, EditorCandidate>|null candidates of the request
   */
  private ?array $candidates = null;

  /**
   * EditorStateFactory constructor
   *
   * @param EntityManagerInterface              $entityManager
   * @param PlacementRules                      $placementRules
   * @param EditorTexts                         $texts          names of the EditorComponents (language of the interface)
   * @param array<string, array<string, mixed>> $styleAxes      austral_content_block.style_axes
   * @param array<string, array<string, mixed>> $breakpoints    austral_content_block.breakpoints
   * @param Generator<object>|null              $fileGenerator  URLs of the images of the EditorComponents
   * @param LoggerInterface|null                $logger
   * @param array<string, array<string, mixed>> $categories     austral_content_block.categories
   * @param OwnerDomainsInterface|null          $ownerDomains   domains of the libraries of an owner (domain-bundle)
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly PlacementRules $placementRules,
    private readonly EditorTexts $texts,
    private readonly array $styleAxes,
    private readonly array $breakpoints,
    private readonly ?Generator $fileGenerator = null,
    private readonly ?LoggerInterface $logger = null,
    private readonly array $categories = [],
    private readonly ?OwnerDomainsInterface $ownerDomains = null,
  ) {
  }

  /**
   * owner
   * The owner of the blocks of an object (see the modes above), null when there is none. A master without translation
   * in the language of the form gets it, as entity-translate does when a field is written: a new object (or a site with
   * one language) has a translation in the default language, which carries the blocks and is saved with the master.
   *
   * @param object $object
   * @param string $mode
   *
   * @return ComponentsInterface|null
   */
  public static function owner(object $object, string $mode = self::OWNER_AUTO): ?ComponentsInterface
  {
    if (self::OWNER_TRANSLATION !== $mode && $object instanceof ComponentsInterface)
    {
      return $object;
    }
    if (self::OWNER_OBJECT === $mode || !$object instanceof TranslateMasterInterface)
    {
      return null;
    }
    $translation = $object->getTranslateCurrent() ?? $object->createNewTranslateByLanguage();

    return $translation instanceof ComponentsInterface ? $translation : null;
  }

  /**
   * create
   *
   * @param ComponentsInterface $owner
   * @param string              $area
   *
   * @return EditorState
   */
  public function create(ComponentsInterface $owner, string $area): EditorState
  {
    $context = ParentContext::forOwner($owner, $area);
    $auto = $this->placementRules->autoContainer($context);
    $blocks = $this->blocks($owner, $area, $auto);
    $candidates = $this->ownerCandidates($owner, $blocks);
    $placements = $this->placements($context, $candidates);
    if (null !== $auto)
    {
      $blocks = $this->withAutoBlock($blocks, $auto, $area, $candidates, $placements[EditorState::placeKey($context)] ?? [], $this->placementRules->maxContainers($context));
    }

    return new EditorState(
      owner: $owner,
      area: $area,
      context: $context,
      blocks: $blocks,
      candidates: $candidates,
      placements: $placements,
      styleAxes: $this->styleAxes,
      breakpoints: $this->breakpointLabels(),
      componentClass: $this->entityManager->getClassMetadata(ComponentInterface::class)->getName(),
      valueClass: $this->entityManager->getClassMetadata(ComponentValueInterface::class)->getName(),
      categories: $this->labels($this->categories),
      maxContainers: $this->placementRules->maxContainers($context),
    );
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->candidates = null;
  }

  /**
   * autoKey
   * The key of the new block of the container "auto" of an area: the same at each request, so that the block of the
   * form submitted is the one of the editor.
   *
   * @param string $area
   *
   * @return string
   */
  public static function autoKey(string $area): string
  {
    return 'nauto'.hash('xxh64', $area);
  }

  /**
   * blocks
   * The blocks of the area (disabled included) and their values: two queries. The first block of the first level of
   * the container "auto" is fixed.
   *
   * @param ComponentsInterface $owner
   * @param string              $area
   * @param string|null         $auto  keyname of the container "auto" of the area
   *
   * @return array<string, EditorBlock>
   */
  private function blocks(ComponentsInterface $owner, string $area, ?string $auto): array
  {
    $blocks = [];
    $fixed = null === $auto;
    foreach (ComponentRepository::of($this->entityManager)->findForOwners([[$owner->getClassname(), $owner->getId()]], [$area], true) as $row)
    {
      $component = $row['component'];
      $editorComponent = $component->getEditorComponent();
      $isAuto = !$fixed && null === $component->getParent() && null === $component->getLibrary() && null !== $editorComponent && $auto === $editorComponent->getKeyname();
      $fixed = $fixed || $isAuto;
      $blocks[$component->getId()] = EditorBlock::fromComponent($component, null !== $editorComponent ? $this->texts->name($editorComponent) : null, $isAuto);
    }
    if ([] === $blocks)
    {
      return [];
    }
    foreach (ComponentValueRepository::of($this->entityManager)->findForComponents(array_keys($blocks)) as $row)
    {
      ($blocks[$row['componentId']] ?? null)?->addValue($row['value'], $row['parentId'], $row['fieldId']);
    }

    return $blocks;
  }

  /**
   * withAutoBlock
   * The blocks with a new fixed block of the container "auto" first, when the area has none, the container can be
   * placed at the first level and the maximum of containers is not reached.
   *
   * @param array<string, EditorBlock>     $blocks
   * @param string                         $auto       keyname of the container
   * @param string                         $area
   * @param array<string, EditorCandidate> $candidates
   * @param list<string>                   $root       keys of the candidates allowed at the first level
   * @param int|null                       $max        maximum number of containers of the area
   *
   * @return array<string, EditorBlock>
   */
  private function withAutoBlock(array $blocks, string $auto, string $area, array $candidates, array $root, ?int $max): array
  {
    $first = array_filter($blocks, static fn (EditorBlock $block): bool => null === $block->component?->getParent());
    if ([] !== array_filter($first, static fn (EditorBlock $block): bool => $block->fixed) || (null !== $max && \count($first) >= $max))
    {
      return $blocks;
    }
    foreach ($candidates as $key => $candidate)
    {
      if ($auto === $candidate->getEditorComponent()?->getKeyname() && \in_array($key, $root, true))
      {
        $key = self::autoKey($area);

        return [$key => EditorBlock::fromCandidate($key, $candidate, true)] + $blocks;
      }
    }

    return $blocks;
  }

  /**
   * ownerCandidates
   * The candidates of an owner: without the Libraries of the other domains (OwnerDomainsInterface), except the ones
   * already placed in the area.
   *
   * @param ComponentsInterface        $owner
   * @param array<string, EditorBlock> $blocks
   *
   * @return array<string, EditorCandidate>
   */
  private function ownerCandidates(ComponentsInterface $owner, array $blocks): array
  {
    $domainIds = $this->ownerDomains?->getOwnerDomainIds($owner);
    if (null === $domainIds)
    {
      return $this->candidates();
    }
    $placed = array_map(static fn (EditorBlock $block): ?string => $block->candidateKey(), $blocks);

    return array_filter($this->candidates(), static function (EditorCandidate $candidate) use ($domainIds, $placed): bool {
      $library = $candidate->getLibrary();
      $domainId = $library instanceof FilterByDomainInterface ? $library->getDomainId() : null;

      return null === $domainId || '' === $domainId || \in_array($domainId, $domainIds, true) || \in_array($candidate->key, $placed, true);
    });
  }

  /**
   * candidates
   * The EditorComponents (with their fields) and the Libraries accessible in the content: one query each, for the
   * request. Disabled EditorComponents are kept (the blocks loaded may use them): the PlacementRules refuse them.
   *
   * @return array<string, EditorCandidate>
   */
  private function candidates(): array
  {
    if (null !== $this->candidates)
    {
      return $this->candidates;
    }
    $candidates = [];
    foreach ([...$this->editorComponentCandidates(), ...$this->libraryCandidates()] as $candidate)
    {
      $candidates[$candidate->key] = $candidate;
    }

    return $this->candidates = $candidates;
  }

  /**
   * editorComponentCandidates
   * The EditorComponents with their fields (one query), in the order of the categories of the configuration (the
   * categories that are not configured after them, by name), then by position and name.
   *
   * @return list<EditorCandidate>
   */
  private function editorComponentCandidates(): array
  {
    $editorComponents = $this->entityManager->createQueryBuilder()
      ->select('editorComponent', 'field')
      ->from($this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), 'editorComponent')
      ->leftJoin('editorComponent.fields', 'field')
      ->orderBy('editorComponent.category', 'ASC')
      ->addOrderBy('editorComponent.position', 'ASC')
      ->addOrderBy('editorComponent.name', 'ASC')
      ->getQuery()
      ->getResult();
    $candidates = [];
    foreach (\is_array($editorComponents) ? $editorComponents : [] as $editorComponent)
    {
      if ($editorComponent instanceof EditorComponentInterface)
      {
        $candidates[] = new EditorCandidate(
          key: EditorCandidate::keyOf($editorComponent),
          model: $editorComponent,
          name: $this->texts->name($editorComponent),
          category: $editorComponent->getCategory(),
          picture: null !== $editorComponent->getImage() ? $this->picture($editorComponent) : null,
          picto: $this->picto($editorComponent->getGraphicItem()),
        );
      }
    }
    $order = array_flip(array_keys($this->categories));
    usort($candidates, static fn (EditorCandidate $a, EditorCandidate $b): int => ($order[$a->category] ?? \PHP_INT_MAX) <=> ($order[$b->category] ?? \PHP_INT_MAX));

    return $candidates;
  }

  /**
   * libraryCandidates
   * The Libraries accessible in the content, named by their referent translation.
   *
   * @return list<EditorCandidate>
   */
  private function libraryCandidates(): array
  {
    $candidates = [];
    foreach ($this->libraries() as $library)
    {
      $translation = $library instanceof TranslateMasterInterface ? $library->getTranslateReferent() : null;
      $name = null !== $translation && method_exists($translation, 'getName') ? $translation->getName() : null;
      $candidates[] = new EditorCandidate(
        key: EditorCandidate::keyOf($library),
        model: $library,
        name: \is_string($name) && '' !== $name ? $name : (string) $library->getKeyname(),
        category: EditorCandidate::CATEGORY_LIBRARY,
        picto: $this->picto($library->getGraphicItem()),
      );
    }

    return $candidates;
  }

  /**
   * picto
   * The keyname of a picto ("library/name") when it is valid, null otherwise (never a path given to the Picto
   * component of design-bundle).
   *
   * @param string|null $picto
   *
   * @return string|null
   */
  private function picto(?string $picto): ?string
  {
    return null !== $picto && 1 === preg_match(GraphicItemType::KEYNAME_PATTERN, $picto) ? $picto : null;
  }

  /**
   * libraries
   * The Libraries accessible in the content with their translations (one query).
   *
   * @return list<LibraryInterface>
   */
  private function libraries(): array
  {
    $libraries = $this->entityManager->createQueryBuilder()
      ->select('library', 'translate')
      ->from($this->entityManager->getClassMetadata(LibraryInterface::class)->getName(), 'library')
      ->leftJoin('library.translates', 'translate')
      ->where('library.accessibleInContent = :accessible')
      ->setParameter('accessible', true)
      ->orderBy('library.keyname', 'ASC')
      ->getQuery()
      ->getResult();

    return array_values(array_filter(\is_array($libraries) ? $libraries : [], static fn (mixed $library): bool => $library instanceof LibraryInterface));
  }

  /**
   * breakpointLabels
   * The labels (translation keys) of the breakpoints, by name.
   *
   * @return array<string, string>
   */
  private function breakpointLabels(): array
  {
    return $this->labels($this->breakpoints);
  }

  /**
   * labels
   * The labels of the entries of a map of the configuration ({name: {label}}), the name when there is no label.
   *
   * @param array<string, array<string, mixed>> $entries
   *
   * @return array<string, string>
   */
  private function labels(array $entries): array
  {
    $labels = [];
    foreach ($entries as $name => $entry)
    {
      $label = $entry['label'] ?? null;
      $labels[(string) $name] = \is_string($label) && '' !== $label ? $label : (string) $name;
    }

    return $labels;
  }

  /**
   * placements
   * The candidates allowed at each place reachable from the first level of the area (see the class).
   *
   * @param ParentContext                  $root
   * @param array<string, EditorCandidate> $candidates
   *
   * @return array<string, list<string>>
   */
  private function placements(ParentContext $root, array $candidates): array
  {
    $models = array_map(static fn (EditorCandidate $candidate): EditorComponentInterface|LibraryInterface => $candidate->model, $candidates);
    $placements = [];
    $queue = [$root];
    while ([] !== $queue)
    {
      $context = array_shift($queue);
      $key = EditorState::placeKey($context);
      if (isset($placements[$key]))
      {
        continue;
      }
      $placements[$key] = [];
      foreach ($this->placementRules->filter($models, $context) as $model)
      {
        $placements[$key][] = EditorCandidate::keyOf($model);
        if (!$model instanceof EditorComponentInterface)
        {
          continue;
        }
        if ($model->isLayout())
        {
          foreach (array_keys($model->getSlots()) as $slot)
          {
            $queue[] = $context->withParent($model, (string) $slot);
          }
        }
        elseif ($model->getIsContainer())
        {
          $queue[] = $context->withParent($model);
        }
      }
    }

    return $placements;
  }

  /**
   * picture
   * The URL of the image of an EditorComponent, null when it cannot be generated.
   *
   * @param EditorComponentInterface $editorComponent
   *
   * @return string|null
   */
  private function picture(EditorComponentInterface $editorComponent): ?string
  {
    if (null === $this->fileGenerator || !$editorComponent instanceof FileInterface)
    {
      return null;
    }
    try
    {
      return $this->fileGenerator->image($editorComponent, 'image', 'original', 'resize', 160, 160);
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the URL of the image of the component {id} cannot be generated: {message}', ['id' => $editorComponent->getId(), 'message' => $exception->getMessage()]);

      return null;
    }
  }
}
