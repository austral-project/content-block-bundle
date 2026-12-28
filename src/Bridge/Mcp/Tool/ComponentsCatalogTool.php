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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Tool;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ValueFormFactory;
use Austral\ContentBlockBundle\Bridge\Mcp\Schema\ValueSchemaFactory;
use Austral\ContentBlockBundle\Domain\DomainProviderInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Tool\McpReadOnlyToolInterface;
use Austral\McpBundle\Translation\McpTranslator;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Components Catalog Tool.
 *
 * The tool content_block_components: what can be placed in the blocks, for every module with blocks, in two levels.
 * Without argument, the summary: each enabled EditorComponent (keyname, name, description, category, container or
 * layout block, the keynames of its fields) and the Libraries that can be placed in the content for the domains of the request. With
 * "components" (keynames), the detail of these components: their slots or what they accept, the channels that have a
 * template, the variants, the style axes and the fields (keyname, name, type, required, variants that show it, JSON
 * Schema of the value: ValueSchemaFactory, the format of the tools of the blocks; the fields of a list or a group are
 * in its schema). The texts typed by the administrators are bounded (ValueSchemaFactory::text()). Two queries at
 * most; read only, for the users of the admin (ROLE_ADMIN_ACCESS).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ComponentsCatalogTool implements McpReadOnlyToolInterface
{
  /**
   * Name of the tool.
   */
  public const string NAME = 'content_block_components';

  /**
   * Argument: the keynames of the components detailed.
   */
  public const string ARGUMENT_COMPONENTS = 'components';

  /**
   * Components detailed by a call, at most.
   */
  public const int COMPONENTS_MAX = 20;

  /**
   * ComponentsCatalogTool constructor
   *
   * @param EntityManagerInterface              $entityManager
   * @param EditorTexts                         $texts          names and labels in the language of the interface
   * @param ValueFormFactory                    $valueForms
   * @param ValueSchemaFactory                  $schemas
   * @param McpTranslator                       $translator
   * @param DomainProviderInterface             $domainProvider domains of the libraries of the request
   * @param array<string, array<string, mixed>> $channels       austral_content_block.channels
   * @param array<string, array<string, mixed>> $styleAxes      austral_content_block.style_axes
   * @param array<string, array<string, mixed>> $breakpoints    austral_content_block.breakpoints
   * @param array<string, array<string, mixed>> $categories     austral_content_block.categories
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly EditorTexts $texts,
    private readonly ValueFormFactory $valueForms,
    private readonly ValueSchemaFactory $schemas,
    private readonly McpTranslator $translator,
    private readonly DomainProviderInterface $domainProvider,
    private readonly array $channels,
    private readonly array $styleAxes,
    private readonly array $breakpoints,
    private readonly array $categories = [],
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return self::NAME;
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return $this->translator->trans('content_block.mcp.components.description', ['%max%' => (string) self::COMPONENTS_MAX]);
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    return [
      'type' => 'object',
      'properties' => [
        self::ARGUMENT_COMPONENTS => [
          'type' => 'array',
          'items' => ['type' => 'string'],
          'minItems' => 1,
          'maxItems' => self::COMPONENTS_MAX,
          'uniqueItems' => true,
          'description' => $this->translator->trans('content_block.mcp.components.components', ['%max%' => (string) self::COMPONENTS_MAX]),
        ],
      ],
      'additionalProperties' => false,
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredRole(): string
  {
    return UserInterface::ROLE_ADMIN_ACCESS;
  }

  /**
   * {@inheritDoc}
   *
   * @return array{components: list<array<string, mixed>>, libraries?: list<array{keyname: string, name: string}>}
   *
   * @throws McpToolException when a component asked is not an enabled component
   */
  public function execute(array $arguments): array
  {
    $keynames = array_values(array_unique(array_map('strval', array_filter(\is_array($arguments[self::ARGUMENT_COMPONENTS] ?? null) ? $arguments[self::ARGUMENT_COMPONENTS] : [], is_scalar(...)))));
    if ([] === $keynames)
    {
      return [
        'components' => array_map($this->summary(...), $this->editorComponents(false)),
        'libraries' => array_map($this->library(...), $this->libraries()),
      ];
    }
    $editorComponents = array_values(array_filter($this->editorComponents(true), static fn (EditorComponentInterface $editorComponent): bool => \in_array((string) $editorComponent->getKeyname(), $keynames, true)));
    $unknown = array_diff($keynames, array_map(static fn (EditorComponentInterface $editorComponent): string => (string) $editorComponent->getKeyname(), $editorComponents));
    if ([] !== $unknown)
    {
      throw new McpToolException('content_block.mcp.errors.unknown_components', ['%components%' => implode(', ', $unknown)]);
    }

    return ['components' => array_map($this->detail(...), $editorComponents)];
  }

  /**
   * summary
   * A component in the summary: keyname, name, description, category, container or layout block, the keynames of its
   * fields.
   *
   * @param EditorComponentInterface $editorComponent
   *
   * @return array<string, mixed>
   */
  private function summary(EditorComponentInterface $editorComponent): array
  {
    return $this->identity($editorComponent) + [
      'fields' => array_map(static fn (EditorComponentTypeInterface $field): string => (string) $field->getKeyname(), $this->valueFields(array_values($editorComponent->getRootFields()))),
    ];
  }

  /**
   * detail
   * A component in detail: its slots (layout block) or what it accepts (container), the channels that have a
   * template, its variants, its style axes and its fields.
   *
   * @param EditorComponentInterface $editorComponent
   *
   * @return array<string, mixed>
   */
  private function detail(EditorComponentInterface $editorComponent): array
  {
    $component = $this->identity($editorComponent);
    if ($editorComponent->isLayout())
    {
      $component['slots'] = $this->slots($editorComponent);
    }
    elseif ($editorComponent->getIsContainer())
    {
      $component['accepts'] = $this->accepts($editorComponent->getAccepts());
    }
    $variants = [];
    foreach ($this->texts->variants($editorComponent) as $keyname => $label)
    {
      $variants[] = ['keyname' => (string) $keyname, 'label' => $this->schemas->text($label)];
    }

    return $component + [
      'channels' => array_values(array_filter(array_map('strval', array_keys($this->channels)), $editorComponent->hasTemplate(...))),
      'variants' => $variants,
      'defaultVariant' => [] !== $variants ? $editorComponent->getDefaultVariant() ?? $variants[0]['keyname'] : null,
      'styles' => $this->styles($editorComponent),
      'fields' => array_map($this->field(...), $this->valueFields(array_values($editorComponent->getRootFields()))),
    ];
  }

  /**
   * identity
   *
   * @param EditorComponentInterface $editorComponent
   *
   * @return array{keyname: string, name: string, description: string|null, category: string, container: bool, layout: bool}
   */
  private function identity(EditorComponentInterface $editorComponent): array
  {
    $description = $this->texts->description($editorComponent);

    return [
      'keyname' => (string) $editorComponent->getKeyname(),
      'name' => $this->schemas->text($this->texts->name($editorComponent)),
      'description' => null !== $description ? $this->schemas->text($description) : null,
      'category' => $editorComponent->getCategory(),
      'container' => $editorComponent->getIsContainer(),
      'layout' => $editorComponent->isLayout(),
    ];
  }

  /**
   * field
   * A field: keyname, name, type, required, variants that show it (all when empty), JSON Schema of the value.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed>
   */
  private function field(EditorComponentTypeInterface $field): array
  {
    return [
      'keyname' => (string) $field->getKeyname(),
      'name' => $this->schemas->text($this->texts->name($field)),
      'type' => (string) $field->getType(),
      'required' => $field->getIsRequired(),
      'variants' => array_values(array_map('strval', $field->getVariants())),
      'schema' => $this->schemas->schema($field),
    ];
  }

  /**
   * valueFields
   * The fields that have a value (a registered type that stores a value).
   *
   * @param list<EditorComponentTypeInterface> $fields
   *
   * @return list<EditorComponentTypeInterface>
   */
  private function valueFields(array $fields): array
  {
    return array_values(array_filter($fields, fn (EditorComponentTypeInterface $field): bool => true === $this->valueForms->fieldType($field)?->hasValue()));
  }

  /**
   * slots
   * The slots of a layout block: their label and what they accept.
   *
   * @param EditorComponentInterface $editorComponent
   *
   * @return array<string, array<string, mixed>>
   */
  private function slots(EditorComponentInterface $editorComponent): array
  {
    $slots = [];
    foreach ($editorComponent->getSlots() as $keyname => $slot)
    {
      $label = $slot['label'] ?? null;
      $slots[(string) $keyname] = ['label' => \is_string($label) ? $this->schemas->text($label) : null] + array_diff_key($slot, ['label' => true]);
    }

    return $slots;
  }

  /**
   * styles
   * The style axes of a component: its values, its default, responsive or not (one value by breakpoint, from
   * "base").
   *
   * @param EditorComponentInterface $editorComponent
   *
   * @return array<string, array<string, mixed>>|\stdClass
   */
  private function styles(EditorComponentInterface $editorComponent): array|\stdClass
  {
    $styles = [];
    foreach ($editorComponent->getStyleAxes() as $axis => $definition)
    {
      $values = array_map('strval', array_keys($definition['values']));
      if ([] === $values)
      {
        continue;
      }
      $responsive = (bool) ($this->styleAxes[$axis]['responsive'] ?? false);
      $default = $definition['default'];
      $styles[(string) $axis] = [
        'values' => $values,
        'default' => null !== $default && \in_array($default, $values, true) ? $default : null,
        'responsive' => $responsive,
        'breakpoints' => $responsive ? array_map('strval', array_keys($this->breakpoints)) : [],
      ];
    }

    return [] !== $styles ? $styles : new \stdClass();
  }

  /**
   * accepts
   * What a container accepts, with the defaults of the PlacementRules: the blocks, the layout blocks and the
   * libraries are accepted unless refused; no category nor component: every block.
   *
   * @param array<string, mixed> $accepts
   *
   * @return array{blocks: bool, categories: list<string>, components: list<string>, layout: bool, libraries: bool}
   */
  private function accepts(array $accepts): array
  {
    return [
      'blocks' => (bool) ($accepts['blocks'] ?? true),
      'categories' => GroupType::names($accepts['categories'] ?? []),
      'components' => GroupType::names($accepts['components'] ?? []),
      'layout' => (bool) ($accepts['layout'] ?? true),
      'libraries' => (bool) ($accepts['libraries'] ?? true),
    ];
  }

  /**
   * library
   *
   * @param LibraryInterface $library
   *
   * @return array{keyname: string, name: string}
   */
  private function library(LibraryInterface $library): array
  {
    return ['keyname' => (string) $library->getKeyname(), 'name' => $this->schemas->text($this->texts->libraryName($library))];
  }

  /**
   * editorComponents
   * The enabled EditorComponents with their fields (one query), in the order of the categories of the configuration,
   * then by position and name; with the children of the fields for their detail (no query by list or group).
   *
   * @param bool $withChildren
   *
   * @return list<EditorComponentInterface>
   */
  private function editorComponents(bool $withChildren): array
  {
    $queryBuilder = $this->entityManager->createQueryBuilder()
      ->select('editorComponent', 'field')
      ->from($this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), 'editorComponent')
      ->leftJoin('editorComponent.fields', 'field')
      ->where('editorComponent.isEnabled = :enabled')
      ->setParameter('enabled', true)
      ->orderBy('editorComponent.position', 'ASC')
      ->addOrderBy('editorComponent.name', 'ASC');
    if ($withChildren)
    {
      $queryBuilder->addSelect('child')->leftJoin('field.children', 'child');
    }
    $editorComponents = $queryBuilder->getQuery()->getResult();
    $editorComponents = array_values(array_filter(\is_array($editorComponents) ? $editorComponents : [], static fn (mixed $editorComponent): bool => $editorComponent instanceof EditorComponentInterface));
    $order = array_flip(array_keys($this->categories));
    usort($editorComponents, static fn (EditorComponentInterface $a, EditorComponentInterface $b): int => [$order[$a->getCategory()] ?? \PHP_INT_MAX, $a->getCategory()] <=> [$order[$b->getCategory()] ?? \PHP_INT_MAX, $b->getCategory()]);

    return $editorComponents;
  }

  /**
   * libraries
   * The Libraries that can be placed in the content (one query) for the domains of the request (DomainProviderInterface,
   * as the render chooses them): the libraries without domain and the ones of these domains.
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
    $domainIds = $this->domainProvider->getDomainIds();

    return array_values(array_filter(\is_array($libraries) ? $libraries : [], static function (mixed $library) use ($domainIds): bool {
      if (!$library instanceof LibraryInterface)
      {
        return false;
      }
      $domainId = $library instanceof FilterByDomainInterface ? $library->getDomainId() : null;

      return null === $domainIds || null === $domainId || '' === $domainId || \in_array($domainId, $domainIds, true);
    }));
  }
}
