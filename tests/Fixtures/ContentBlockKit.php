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

namespace Austral\ContentBlockBundle\Tests\Fixtures;

use Austral\ContentBlockBundle\Entity\ContentBlockEntities;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Listener\DoctrineListener;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\NavigationTranslate;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware as LoggingMiddleware;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Doctrine on SQLite in memory with the entities of the tests (tests/Fixtures/Entity) and the listener of the bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockKit
{
  /**
   * Classes of the tests by interface of the bundle (resolve_target_entities).
   */
  public const array ENTITIES = [
    'component' => Component::class,
    'component_value' => ComponentValue::class,
    'editor_component' => EditorComponent::class,
    'editor_component_type' => EditorComponentType::class,
    'library' => Library::class,
    'library_translate' => LibraryTranslate::class,
    'navigation' => Navigation::class,
    'navigation_translate' => NavigationTranslate::class,
  ];

  /**
   * @var EntityManagerInterface
   */
  public readonly EntityManagerInterface $doctrine;

  /**
   * @var Connection
   */
  public readonly Connection $connection;

  /**
   * The SQL queries sent to the database.
   *
   * @var QueryCounter
   */
  public readonly QueryCounter $queries;

  /**
   * ContentBlockKit constructor
   *
   * @param bool $createSchema false for an empty database
   * @param bool $foreignKeys  true: SQLite checks the foreign keys (ON DELETE CASCADE / RESTRICT of the database)
   */
  public function __construct(bool $createSchema = true, bool $foreignKeys = false)
  {
    $config = new Configuration();
    $this->queries = new QueryCounter();
    $config->setMiddlewares([new LoggingMiddleware($this->queries)]);
    $config->setMetadataDriverImpl(new AttributeDriver([__DIR__.'/Entity']));
    $config->enableNativeLazyObjects(true);

    $resolver = new ResolveTargetEntityListener();
    foreach (ContentBlockEntities::INTERFACES as $name => $interface)
    {
      $resolver->addResolveTargetEntity($interface, self::ENTITIES[$name], []);
    }
    $eventManager = new EventManager();
    $eventManager->addEventListener([Events::loadClassMetadata, Events::onClassMetadataNotFound], $resolver);
    $eventManager->addEventListener([Events::preRemove, Events::postRemove], new DoctrineListener());

    $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
    $this->doctrine = new EntityManager($this->connection, $config, $eventManager);
    if ($createSchema)
    {
      new SchemaTool($this->doctrine)->createSchema($this->doctrine->getMetadataFactory()->getAllMetadata());
    }
    if ($foreignKeys)
    {
      $this->connection->executeStatement('PRAGMA foreign_keys = ON');
    }
    $this->queries->reset();
  }

  /**
   * editorComponent
   *
   * @param string $keyname
   * @param bool   $isContainer
   *
   * @return EditorComponent
   */
  public function editorComponent(string $keyname, bool $isContainer = false): EditorComponent
  {
    $editorComponent = new EditorComponent();
    $editorComponent->setKeyname($keyname)->setName(ucfirst($keyname))->setIsContainer($isContainer);
    $editorComponent->setTemplate('web', "{$keyname}.html.twig");
    $this->doctrine->persist($editorComponent);

    return $editorComponent;
  }

  /**
   * field
   *
   * @param EditorComponent $editorComponent
   * @param string          $keyname
   * @param string          $type
   *
   * @return EditorComponentType
   */
  public function field(EditorComponent $editorComponent, string $keyname, string $type = 'text'): EditorComponentType
  {
    $field = new EditorComponentType();
    $field->setKeyname($keyname)->setName(ucfirst($keyname))->setType($type);
    $editorComponent->addField($field);
    $this->doctrine->persist($field);

    return $field;
  }

  /**
   * slots
   * The slots of a layout block: a group field that can receive blocks by slot, at the first level, after the fields
   * of the component (saved with the component: cascade persist).
   *
   * @param EditorComponentInterface                                              $editorComponent
   * @param array<string, array{label?: string, accepts?: array<string, mixed>}> $slots           by keyname
   *
   * @return list<EditorComponentType>
   */
  public static function slots(EditorComponentInterface $editorComponent, array $slots): array
  {
    $groups = [];
    $position = \count($editorComponent->getFields());
    foreach ($slots as $keyname => $slot)
    {
      $options = [GroupType::OPTION_SLOT => true];
      if (isset($slot['accepts']))
      {
        $options[GroupType::OPTION_ACCEPTS] = $slot['accepts'];
      }
      $group = new EditorComponentType();
      $group->setKeyname($keyname)->setName($slot['label'] ?? ucfirst($keyname))->setType(GroupType::getName())->setOptions($options)->setPosition($position++);
      $editorComponent->addField($group);
      $groups[] = $group;
    }

    return $groups;
  }

  /**
   * component
   * A block of the owner, in an area (the container is given by the test with addChild()).
   *
   * @param ComponentsInterface $owner
   * @param EditorComponent     $editorComponent
   * @param string              $area
   *
   * @return Component
   */
  public function component(ComponentsInterface $owner, EditorComponent $editorComponent, string $area = ComponentsInterface::DEFAULT_AREA): Component
  {
    $component = new Component();
    $component->setEditorComponent($editorComponent);
    $owner->addComponent($area, $component);
    $this->doctrine->persist($component);

    return $component;
  }

  /**
   * value
   *
   * @param Component                    $component
   * @param EditorComponentTypeInterface $field
   * @param string|null                  $content
   *
   * @return ComponentValue
   */
  public function value(Component $component, EditorComponentTypeInterface $field, ?string $content = null): ComponentValue
  {
    $value = new ComponentValue();
    $value->setEditorComponentType($field)->setContent($content);
    $component->addComponentValue($value);
    $this->doctrine->persist($value);

    return $value;
  }

  /**
   * save
   * Writes everything and empties the unit of work: the next reads come from the database.
   *
   * @return void
   */
  public function save(): void
  {
    $this->doctrine->flush();
    $this->doctrine->clear();
  }

  /**
   * count
   *
   * @param string $table
   *
   * @return int
   */
  public function count(string $table): int
  {
    return (int) $this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s', $table));
  }
}
