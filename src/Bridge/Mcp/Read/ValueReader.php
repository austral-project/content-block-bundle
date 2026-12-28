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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Read;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowsType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ValueFormFactory;
use Austral\ContentBlockBundle\Bridge\Mcp\Schema\ValueSchemaFactory;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Field\Type\FileType;
use Austral\ContentBlockBundle\Field\Type\ImageType;
use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\ContentBlockBundle\Field\Type\WysiwygType;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Value\Link;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\File\Link\Generator;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Value Reader.
 *
 * The values of a block (or of a row of a list or a group) read from their forms in the editor of the blocks, in the
 * format of ValueSchemaFactory: by keyname of field, the inputs of the form of a value exposed by FieldSchemaFactory
 * (one input flattened), the own format of the images, files (the URL of the file as uploaded), objects and internal
 * links ("<Class>:<id>", also in the HTML of a wysiwyg), the rows of the lists and the groups. The values are the ones
 * of the form: as stored, never resolved for a render.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ValueReader
{
  /**
   * ValueReader constructor
   *
   * @param ValueFormFactory     $valueForms
   * @param ValueSchemaFactory   $schemas
   * @param Generator<object>    $fileGenerator URLs of the files (entity-file-bundle)
   * @param ContentBlockTargets  $targets
   * @param LinkFactory          $linkFactory
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ValueFormFactory $valueForms,
    private readonly ValueSchemaFactory $schemas,
    private readonly Generator $fileGenerator,
    private readonly ContentBlockTargets $targets,
    private readonly LinkFactory $linkFactory,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * blockValues
   * The values of a block read from its form, null for a block without values (a library).
   *
   * @param FormInterface<mixed> $form    form of the block (ContentBlockBlockType)
   * @param EditorBlock          $block
   * @param Request              $request request of the MCP call (the URLs of the files)
   *
   * @return array<string, mixed>|null
   */
  public function blockValues(FormInterface $form, EditorBlock $block, Request $request): ?array
  {
    $editorComponent = null === $block->library ? $block->editorComponent : null;
    if (null === $editorComponent)
    {
      return null;
    }

    return $form->has(ContentBlockBlockType::VALUES) ? $this->values($form->get(ContentBlockBlockType::VALUES), array_values($editorComponent->getRootFields()), $request) : [];
  }

  /**
   * values
   * The values of the fields, by keyname, read from the form of the values of a block or of a row.
   *
   * @param FormInterface<mixed>               $form    form of the values (its children named by the id of the field)
   * @param list<EditorComponentTypeInterface> $fields
   * @param Request                            $request request of the MCP call (the URLs of the files)
   *
   * @return array<string, mixed>
   */
  public function values(FormInterface $form, array $fields, Request $request): array
  {
    $values = [];
    foreach ($fields as $field)
    {
      if (!$form->has($field->getId()) || null === $this->valueForms->fieldType($field))
      {
        continue;
      }
      $child = $form->get($field->getId());
      $values[(string) $field->getKeyname()] = $child->getConfig()->getType()->getInnerType() instanceof ContentBlockRowsType
        ? $this->rows($child, $field, $request)
        : $this->value($child, $field, $request);
    }

    return $values;
  }

  /**
   * rows
   * The rows of a list or a group: [{"row": n, "values": {…}}], the number of the row as stored (the first row of a
   * group without value: 0).
   *
   * @param FormInterface<mixed>         $form    form of the rows (ContentBlockRowsType)
   * @param EditorComponentTypeInterface $field
   * @param Request                      $request
   *
   * @return list<array{row: int, values: array<string, mixed>|\stdClass}>
   */
  private function rows(FormInterface $form, EditorComponentTypeInterface $field, Request $request): array
  {
    $rows = [];
    $children = $this->schemas->children($field);
    foreach ($form as $rowForm)
    {
      $row = $rowForm->getConfig()->getOption('row');
      $values = $this->values($rowForm, $children, $request);
      $rows[] = ['row' => \is_int($row) ? $row : \count($rows), 'values' => [] !== $values ? $values : new \stdClass()];
    }

    return $rows;
  }

  /**
   * value
   * The value of a field from its form (its data: the ComponentValue).
   *
   * @param FormInterface<mixed>         $form
   * @param EditorComponentTypeInterface $field
   * @param Request                      $request
   *
   * @return mixed
   */
  private function value(FormInterface $form, EditorComponentTypeInterface $field, Request $request): mixed
  {
    $value = $form->getData();
    if (!$value instanceof ComponentValueInterface)
    {
      return null;
    }

    return match ($field->getType())
    {
      ImageType::getName() => $this->file($value, ImageType::getName(), $request),
      FileType::getName() => $this->file($value, FileType::getName(), $request),
      ObjectType::getName() => $this->reference($field, $value->getDataValue(ObjectType::DATA_OBJECT)),
      ObjectsType::getName() => $this->references($field, $value->getDataValue(ObjectsType::DATA_OBJECTS)),
      default => $this->inputs($form, $field, $value, $request),
    };
  }

  /**
   * inputs
   * The inputs of the form of a value exposed (FieldSchemaFactory), one input flattened; the internal link and the
   * file of a button.
   *
   * @param FormInterface<mixed>         $form
   * @param EditorComponentTypeInterface $field
   * @param ComponentValueInterface      $value
   * @param Request                      $request
   *
   * @return mixed
   */
  private function inputs(FormInterface $form, EditorComponentTypeInterface $field, ComponentValueInterface $value, Request $request): mixed
  {
    $inputs = [];
    foreach ($this->schemas->exposedFields($form) as $name => $exposed)
    {
      $inputs[$name] = $exposed->read($form->get($name));
    }
    if (ValueSchemaFactory::TYPE_BUTTON === $field->getType())
    {
      $inputs[ValueSchemaFactory::LINK_ENTITY_KEY] = $this->linkFactory->targetKey($value->getLinkEntityKey());
      $inputs[ValueSchemaFactory::LINK_FILE] = $this->file($value, FileType::getName(), $request);
    }
    if (WysiwygType::getName() === $field->getType())
    {
      $inputs = array_map(fn (mixed $input): mixed => \is_string($input) ? $this->internalLinks($input) : $input, $inputs);
    }
    if (1 === \count($inputs))
    {
      return array_values($inputs)[0];
    }

    return [] !== $inputs ? $inputs : null;
  }

  /**
   * file
   * An image ({"url", "alt"}) or a file ({"url"}) of a value: the URL of the file as uploaded (download route of
   * entity-file-bundle, never a thumbnail), on the host of the request; null without file, or when the file does not
   * exist.
   *
   * @param ComponentValueInterface $value
   * @param string                  $fieldname image or file
   * @param Request                 $request
   *
   * @return array{url: string, alt?: string|null}|null
   */
  private function file(ComponentValueInterface $value, string $fieldname, Request $request): ?array
  {
    $name = ImageType::getName() === $fieldname ? $value->getImage() : $value->getFile();
    if (null === $name || '' === $name || !$value instanceof FileInterface)
    {
      return null;
    }
    try
    {
      $url = $this->fileGenerator->download($value, $fieldname);
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the URL of the file {field} of the value {id} cannot be generated: {message}', ['field' => $fieldname, 'id' => $value->getId(), 'message' => $exception->getMessage()]);

      return null;
    }
    if (null === $url)
    {
      return null;
    }

    return ImageType::getName() === $fieldname ? ['url' => $this->absolute($url, $request), 'alt' => $value->getImageAlt()] : ['url' => $this->absolute($url, $request)];
  }

  /**
   * internalLinks
   * The internal links of the HTML of a wysiwyg (#INTERNAL_LINK_<key>#, as stored) with the short key of their target:
   * #INTERNAL_LINK_<Class>:<id>#, the short classname of the key when its class is not a target.
   *
   * @param string $html
   *
   * @return string
   */
  private function internalLinks(string $html): string
  {
    return (string) preg_replace_callback(Link::STORED_PLACEHOLDER_PATTERN, function (array $match): string {
      $key = $this->linkFactory->targetKey($match[1]);
      if (null === $key && 1 === preg_match('/^(.+?)::?([A-Za-z0-9_-]{1,64})$/', $match[1], $parts))
      {
        $key = substr((string) strrchr('\\'.$parts[1], '\\'), 1).':'.$parts[2];
      }

      return ValueSchemaFactory::INTERNAL_LINK.($key ?? $match[1]).'#';
    }, $html);
  }

  /**
   * references
   *
   * @param EditorComponentTypeInterface $field
   * @param mixed                        $keys  ids or keys stored
   *
   * @return list<string>
   */
  private function references(EditorComponentTypeInterface $field, mixed $keys): array
  {
    $references = [];
    foreach (\is_array($keys) ? $keys : [] as $key)
    {
      $reference = $this->reference($field, $key);
      if (null !== $reference)
      {
        $references[] = $reference;
      }
    }

    return $references;
  }

  /**
   * reference
   * "<Class>:<id>" of an object chosen, the short classname of its target (ObjectRef); null when the key is not
   * valid or its class is not a target of the objects.
   *
   * @param EditorComponentTypeInterface $field
   * @param mixed                        $key   id (field with an entityClass) or key "<Class>:<id>" stored
   *
   * @return string|null
   */
  private function reference(EditorComponentTypeInterface $field, mixed $key): ?string
  {
    $type = $this->valueForms->fieldType($field);
    if (!\is_scalar($key) || '' === (string) $key || null === $type)
    {
      return null;
    }
    $reference = ObjectRef::fromKey((string) $key, ObjectType::entityClass(new FieldContext($field, $this->valueForms->options($type, $field))));
    if (null === $reference)
    {
      return null;
    }
    $target = $this->targets->forObject($reference->class);

    return null !== $target ? "{$target->getShortName()}:{$reference->id}" : null;
  }

  /**
   * absolute
   * The public URL of a file: on the host of the request when it is a path.
   *
   * @param string  $url
   * @param Request $request
   *
   * @return string
   */
  private function absolute(string $url, Request $request): string
  {
    return str_starts_with($url, '/') && !str_starts_with($url, '//') ? $request->getSchemeAndHttpHost().$url : $url;
  }
}
