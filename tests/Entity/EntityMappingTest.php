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

namespace Austral\ContentBlockBundle\Tests\Entity;

use Austral\ContentBlockBundle\Entity\Component as BaseComponent;
use Austral\ContentBlockBundle\Entity\ComponentValue as BaseComponentValue;
use Austral\ContentBlockBundle\Entity\ContentBlockEntities;
use Austral\ContentBlockBundle\Entity\EditorComponent as BaseEditorComponent;
use Austral\ContentBlockBundle\Entity\EditorComponentType as BaseEditorComponentType;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Library as BaseLibrary;
use Austral\ContentBlockBundle\Entity\LibraryTranslate as BaseLibraryTranslate;
use Austral\ContentBlockBundle\Entity\Navigation as BaseNavigation;
use Austral\ContentBlockBundle\Entity\NavigationTranslate as BaseNavigationTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Table;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Doctrine mapping of the nine entities, through the entities of the tests that extend the mapped superclasses,
 * on SQLite in memory.
 */
#[CoversClass(BaseComponent::class)]
#[CoversClass(BaseComponentValue::class)]
#[CoversClass(BaseEditorComponent::class)]
#[CoversClass(BaseEditorComponentType::class)]
#[CoversClass(BaseLibrary::class)]
#[CoversClass(BaseLibraryTranslate::class)]
#[CoversClass(BaseNavigation::class)]
#[CoversClass(BaseNavigationTranslate::class)]
final class EntityMappingTest extends TestCase
{
  /**
   * Tables of the skeletons, by entity.
   */
  private const array TABLES = [
    'component' => 'austral_content_block_component',
    'component_value' => 'austral_content_block_component_value',
    'editor_component' => 'austral_content_block_editor_component',
    'editor_component_type' => 'austral_content_block_editor_component_type',
    'library' => 'austral_content_block_library',
    'library_translate' => 'austral_content_block_library_translate',
    'navigation' => 'austral_content_block_navigation',
    'navigation_translate' => 'austral_content_block_navigation_translate',
  ];

  /**
   * @var ContentBlockKit
   */
  private ContentBlockKit $kit;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->kit = new ContentBlockKit();
  }

  /**
   * testTheNineTablesAreCreated
   *
   * @return void
   */
  public function testTheNineTablesAreCreated(): void
  {
    $tables = $this->kit->connection->createSchemaManager()->listTableNames();
    sort($tables);

    $expected = [...array_values(self::TABLES), 'test_article', 'test_article_translate', 'test_page', 'test_product', 'test_product_translate'];
    sort($expected);
    self::assertSame($expected, $tables);
    self::assertNotContains('austral_content_block_component_values', $tables, 'ComponentValues is removed by 4.x.');
  }

  /**
   * testEveryInterfaceIsResolvedToItsEntity
   *
   * @return void
   */
  public function testEveryInterfaceIsResolvedToItsEntity(): void
  {
    foreach (ContentBlockEntities::INTERFACES as $name => $interface)
    {
      $metadata = $this->kit->doctrine->getClassMetadata($interface);

      self::assertSame(ContentBlockKit::ENTITIES[$name], $metadata->getName(), $name);
      self::assertSame(self::TABLES[$name], $metadata->getTableName(), $name);
      self::assertSame(['id'], $metadata->getIdentifierColumnNames(), $name);
    }
  }

  /**
   * @return iterable<string, array{string, array<int, string>}>
   */
  public static function columns(): iterable
  {
    yield 'component' => ['component', ['object_classname', 'object_id', 'area', 'parent_id', 'slot', 'position', 'editor_component_id', 'library_id', 'variant', 'styles', 'anchor', 'css_class', 'is_enabled', 'created', 'updated']];
    yield 'component_value' => ['component_value', ['component_id', 'parent_id', 'row_index', 'position', 'editor_component_type_id', 'content', 'date', 'image', 'file', 'link_type', 'link_url', 'link_email', 'link_phone', 'link_picto', 'link_entity_key', 'data']];
    yield 'editor_component' => ['editor_component', ['keyname', 'name', 'description', 'category', 'image', 'graphicitem', 'is_container', 'is_enabled', 'position', 'templates', 'variants', 'style_axes', 'accepts', 'restrictions', 'data_provider', 'render_cache']];
    yield 'editor_component_type' => ['editor_component_type', ['editor_component_id', 'parent_id', 'keyname', 'name', 'type', 'options', 'variants', 'position', 'is_required']];
    yield 'library' => ['library', ['keyname', 'graphicitem', 'accessible_in_content', 'template_path', 'restrictions', 'css_class', 'render_cache', 'domain_id']];
    yield 'library_translate' => ['library_translate', ['master_id', 'name', 'is_enabled', 'image', 'language', 'is_referent', 'components_updated']];
    yield 'navigation' => ['navigation', ['keyname', 'template_path', 'css_class', 'domain_id']];
    yield 'navigation_translate' => ['navigation_translate', ['master_id', 'name', 'is_enabled', 'language', 'is_referent', 'components_updated']];
  }

  /**
   * testTheColumnsOfEachTable
   *
   * @param string             $entity
   * @param array<int, string> $columns
   *
   * @return void
   */
  #[DataProvider('columns')]
  public function testTheColumnsOfEachTable(string $entity, array $columns): void
  {
    $table = $this->table($entity);

    foreach (['id', ...$columns] as $column)
    {
      self::assertTrue($table->hasColumn($column), \sprintf('%s.%s', self::TABLES[$entity], $column));
    }
  }

  /**
   * testTheColumnsOf31AreGone
   * The serialized columns and the renamed ones of 3.x are not mapped any more.
   *
   * @return void
   */
  public function testTheColumnsOf31AreGone(): void
  {
    $removed = [
      'component' => ['object_container_name', 'container_id', 'theme_id', 'option_id', 'layout_id', 'size_id'],
      'component_value' => ['options'],
      'editor_component' => ['template_path', 'themes', 'options', 'layouts', 'sizes', 'layout_view_choice', 'auto_hydrate'],
      'editor_component_type' => ['entitled', 'parameters', 'css_class', 'block_direction', 'can_has_link'],
      'library' => ['is_navigation_menu', 'navigation_theme', 'container_id'],
    ];
    foreach ($removed as $entity => $columns)
    {
      foreach ($columns as $column)
      {
        self::assertFalse($this->table($entity)->hasColumn($column), \sprintf('%s.%s', self::TABLES[$entity], $column));
      }
    }
  }

  /**
   * testTheNotNullColumns
   *
   * @return void
   */
  public function testTheNotNullColumns(): void
  {
    self::assertTrue($this->table('component_value')->getColumn('component_id')->getNotnull(), 'Every value is attached to its block.');
    self::assertFalse($this->table('component_value')->getColumn('parent_id')->getNotnull());
    self::assertTrue($this->table('component_value')->getColumn('row_index')->getNotnull());
    self::assertTrue($this->table('component')->getColumn('area')->getNotnull());
    self::assertSame('master', $this->table('component')->getColumn('area')->getDefault());
    foreach (['styles' => 'component', 'data' => 'component_value', 'templates' => 'editor_component', 'options' => 'editor_component_type'] as $column => $entity)
    {
      self::assertTrue($this->table($entity)->getColumn($column)->getNotnull(), $column);
    }
    $description = $this->table('editor_component')->getColumn('description');
    self::assertFalse($description->getNotnull(), 'The description is optional: the existing components have none.');
    self::assertSame(EditorComponentInterface::DESCRIPTION_MAX_LENGTH, $description->getLength());
  }

  /**
   * testTheIndexOfTheOwner
   * The blocks of an owner are read by (object_classname, object_id, area).
   *
   * @return void
   */
  public function testTheIndexOfTheOwner(): void
  {
    $index = $this->table('component')->getIndex('austral_content_block_component_owner');

    self::assertSame(['object_classname', 'object_id', 'area'], $index->getColumns());
  }

  /**
   * testTheForeignKeys
   * The children and the values follow their block, a used EditorComponent cannot be deleted by the database.
   *
   * @return void
   */
  public function testTheForeignKeys(): void
  {
    $foreignKeys = [];
    foreach (['component', 'component_value', 'editor_component_type', 'library_translate', 'navigation_translate'] as $entity)
    {
      foreach ($this->table($entity)->getForeignKeys() as $foreignKey)
      {
        $foreignKeys[$entity.'.'.implode(',', $foreignKey->getLocalColumns())] = [$foreignKey->getForeignTableName(), $foreignKey->getOption('onDelete')];
      }
    }

    self::assertSame([self::TABLES['component'], 'CASCADE'], $foreignKeys['component.parent_id']);
    self::assertSame(self::TABLES['editor_component'], $foreignKeys['component.editor_component_id'][0]);
    // SQLite does not give back ON DELETE RESTRICT (its default): read in the mapping
    $joinColumn = $this->kit->doctrine->getClassMetadata(Component::class)->getAssociationMapping('editorComponent')->joinColumns[0] ?? null;
    self::assertNotNull($joinColumn);
    self::assertSame('RESTRICT', $joinColumn->onDelete);
    self::assertSame(self::TABLES['library'], $foreignKeys['component.library_id'][0]);
    $joinColumn = $this->kit->doctrine->getClassMetadata(Component::class)->getAssociationMapping('library')->joinColumns[0] ?? null;
    self::assertNotNull($joinColumn);
    self::assertSame('RESTRICT', $joinColumn->onDelete, 'A library placed in a block cannot be deleted.');
    self::assertSame([self::TABLES['component'], 'CASCADE'], $foreignKeys['component_value.component_id']);
    self::assertSame([self::TABLES['component_value'], 'CASCADE'], $foreignKeys['component_value.parent_id'], 'The parent of a value is a value, no more a ComponentValues.');
    self::assertSame([self::TABLES['editor_component_type'], 'CASCADE'], $foreignKeys['component_value.editor_component_type_id']);
    self::assertSame([self::TABLES['editor_component'], 'CASCADE'], $foreignKeys['editor_component_type.editor_component_id']);
    self::assertSame([self::TABLES['editor_component_type'], 'CASCADE'], $foreignKeys['editor_component_type.parent_id']);
    self::assertSame(self::TABLES['library'], $foreignKeys['library_translate.master_id'][0]);
    self::assertSame(self::TABLES['navigation'], $foreignKeys['navigation_translate.master_id'][0]);
  }

  /**
   * testTheKeynameOfANavigationIsUniqueByDomain
   *
   * @return void
   */
  public function testTheKeynameOfANavigationIsUniqueByDomain(): void
  {
    $index = $this->table('navigation')->getIndex('austral_content_block_navigation_keyname');
    self::assertTrue($index->isUnique());
    self::assertSame(['keyname', 'domain_id'], $index->getColumns());

    foreach (['master', 'other', 'master'] as $position => $domainId)
    {
      $navigation = new Navigation();
      $navigation->setKeyname('main');
      $navigation->setDomainId($domainId);
      $this->kit->doctrine->persist($navigation);
      if (1 === $position)
      {
        $this->kit->save();
        self::assertSame(2, $this->kit->count(self::TABLES['navigation']), 'The same keyname on two domains.');
      }
    }
    $this->expectException(UniqueConstraintViolationException::class);
    $this->kit->doctrine->flush();
  }

  /**
   * testTheJsonColumnsAreSavedAndReadAgain
   *
   * @return void
   */
  public function testTheJsonColumnsAreSavedAndReadAgain(): void
  {
    $editorComponent = $this->kit->editorComponent('hero');
    $editorComponent
      ->setTemplates(['web' => 'hero.html.twig', 'email' => 'email/hero.html.twig'])
      ->setVariants(['big' => ['label' => 'Big', 'default' => true]])
      ->setStyleAxes(['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => 'center']])
      ->setAccepts(['blocks' => ['text']])
      ->setRestrictions([['value' => 'Page:all', 'condition' => 'include', 'area' => 'master']]);
    $field = $this->kit->field($editorComponent, 'title', 'title');
    $field->setOptions(['tags' => ['h2', 'h3']])->setVariants(['big', 'big']);
    // A slot: a group field that can receive blocks (no column "slots")
    ContentBlockKit::slots($editorComponent, ['left' => ['label' => 'Left', 'accepts' => ['categories' => ['text']]]]);
    $page = new Page('Home');
    $this->kit->doctrine->persist($page);
    $component = $this->kit->component($page, $editorComponent);
    $component->setStyles(['align' => ['base' => 'center', 'lg' => 'left'], 'color' => 'primary']);
    $value = $this->kit->value($component, $field, 'Hello');
    $value->setData(['address' => ['lat' => 47.2, 'lng' => -1.5], 'label' => 'Été']);
    $this->kit->save();

    $editorComponent = $this->kit->doctrine->find(EditorComponent::class, $editorComponent->getId());
    self::assertInstanceOf(EditorComponent::class, $editorComponent);
    self::assertSame(['web' => 'hero.html.twig', 'email' => 'email/hero.html.twig'], $editorComponent->getTemplates());
    self::assertSame(['big' => ['label' => 'Big', 'default' => true]], $editorComponent->getVariants());
    self::assertSame(['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => 'center']], $editorComponent->getStyleAxes());
    self::assertSame(['left' => ['label' => 'Left', 'accepts' => ['categories' => ['text'], 'components' => [], 'layout' => false, 'libraries' => true]]], $editorComponent->getSlots(), 'Read in the group fields.');
    self::assertTrue($editorComponent->isLayout());
    self::assertSame(['blocks' => ['text']], $editorComponent->getAccepts());
    self::assertSame([['value' => 'Page:all', 'condition' => 'include', 'area' => 'master']], $editorComponent->getRestrictions());
    $field = $editorComponent->getFields()->filter(static fn ($field): bool => 'title' === $field->getKeyname())->first();
    self::assertNotFalse($field);
    self::assertSame(['tags' => ['h2', 'h3']], $field->getOptions());
    self::assertSame(['big'], $field->getVariants());

    $component = $this->kit->doctrine->find(Component::class, $component->getId());
    self::assertInstanceOf(Component::class, $component);
    self::assertSame(['align' => ['base' => 'center', 'lg' => 'left'], 'color' => 'primary'], $component->getStyles());
    self::assertSame('{"align":{"base":"center","lg":"left"},"color":"primary"}', $this->kit->connection->fetchOne('SELECT styles FROM '.self::TABLES['component']));

    $value = $this->kit->doctrine->find(ComponentValue::class, $value->getId());
    self::assertInstanceOf(ComponentValue::class, $value);
    self::assertSame(['address' => ['lat' => 47.2, 'lng' => -1.5], 'label' => 'Été'], $value->getData());
    self::assertSame('Hello', $value->getContent());
  }

  /**
   * testAnEmptyJsonColumnIsSaved
   * The JSON columns are NOT NULL: a new entity saves its empty values.
   *
   * @return void
   */
  public function testAnEmptyJsonColumnIsSaved(): void
  {
    $editorComponent = new EditorComponent()->setName('Empty');
    $this->kit->doctrine->persist($editorComponent);
    $this->kit->save();

    $row = $this->kit->connection->fetchAssociative('SELECT templates, variants, style_axes, accepts, restrictions, render_cache FROM '.self::TABLES['editor_component']);
    self::assertIsArray($row);
    foreach (['templates', 'variants', 'style_axes', 'accepts', 'restrictions'] as $column)
    {
      self::assertSame('[]', $row[$column], $column);
    }
    self::assertEquals(0, $row['render_cache']);
  }

  /**
   * table
   *
   * @param string $entity
   *
   * @return Table
   */
  private function table(string $entity): Table
  {
    return $this->kit->connection->createSchemaManager()->introspectTable(self::TABLES[$entity]);
  }
}
