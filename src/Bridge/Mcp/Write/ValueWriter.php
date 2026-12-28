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

use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowsType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ValueFormFactory;
use Austral\ContentBlockBundle\Bridge\Mcp\Schema\ValueSchemaFactory;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Field\Type\FileType;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ImageType;
use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\ContentBlockBundle\Field\Type\PhoneType;
use Austral\ContentBlockBundle\Field\Type\WysiwygType;
use Austral\ContentBlockBundle\Html\WysiwygSanitizer as HtmlWysiwygSanitizer;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Sanitizer\WysiwygSanitizer;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Value Writer.
 *
 * The values sent by the AI for a block (or a row of a list or a group), in the format read by the MCP tools
 * (ValueReader), written into the data submitted to their forms in the editor of the blocks, as the editor of the admin
 * submits them. Only the fields whose value is not the one read are changed; a field changed gets:
 * - its inputs exposed (FieldSchemaFactory of mcp-bundle), converted for the form (ExposedField::toSubmitted());
 * - a wysiwyg: its HTML cleaned by the WysiwygSanitizer of mcp-bundle, then as the type stores it (the sanitizer of
 *   the bundle), and only then its internal links "#INTERNAL_LINK_<Class>:<id>#" checked (TargetReferences): an
 *   internal link made by the cleaning (entities, comments, tags inside the placeholder) is checked too;
 * - an image or a file ({"url", "alt"}): the URL read keeps the file (its alternative text can change alone), another
 *   URL is imported before the submission (PendingImport), null removes it (the deletion of entity-file-bundle);
 * - an object, objects and the internal link of a button ("<Class>:<id>"): checked by TargetReferences;
 * - a list or a group: its rows replaced, an existing row by its number, a new row from the prototype of a row of the
 *   editor, added to the form of the rows (in a new block, every row of a list is a new row);
 * - a phone number: its international number found again (PhoneNumber).
 * The errors of a field are added to the changes; the other fields are still written.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ValueWriter
{
  /**
   * Input of the alternative text of an image (UploadParameters::$altField of the ComponentValue).
   */
  public const string IMAGE_ALT = 'imageAlt';

  /**
   * Suffix of the input of the deletion of a file (entity-file-bundle: "<fieldname>DeleteFile").
   */
  public const string DELETE_FILE = 'DeleteFile';

  /**
   * Pattern of an internal link in the HTML of a wysiwyg as stored, the reference in group 1: wider than
   * Link::STORED_PLACEHOLDER_PATTERN (any text up to the next "#"), every one of them is checked.
   */
  public const string INTERNAL_LINK_PATTERN = '/'.ValueSchemaFactory::INTERNAL_LINK.'([^#]*)#/';

  /**
   * ValueWriter constructor
   *
   * @param ValueFormFactory     $valueForms
   * @param ValueSchemaFactory   $schemas
   * @param TargetReferences     $references
   * @param WysiwygSanitizer     $sanitizer     the HTML sent by the AI (mcp-bundle)
   * @param HtmlWysiwygSanitizer $htmlSanitizer the HTML as the wysiwyg type stores it
   * @param FormFactoryInterface $formFactory
   */
  public function __construct(
    private readonly ValueFormFactory $valueForms,
    private readonly ValueSchemaFactory $schemas,
    private readonly TargetReferences $references,
    private readonly WysiwygSanitizer $sanitizer,
    private readonly HtmlWysiwygSanitizer $htmlSanitizer,
    private readonly FormFactoryInterface $formFactory,
  ) {
  }

  /**
   * write
   * The values sent, written into the data of the form of the values of a block or of a row.
   *
   * @param FormInterface<mixed>               $form    form of the values (its children named by the id of the field)
   * @param list<EditorComponentTypeInterface> $fields
   * @param array<string, mixed>               $data    data submitted to the form, changed
   * @param array<string, mixed>               $values  values sent, by keyname
   * @param array<string, mixed>               $current values as read, by keyname: the values written replace them
   * @param ValueContext                       $context
   * @param list<string>                       $path    names of the forms from the form of the block to $form
   * @param string                             $label   the row, as named in the errors ("items[0]"), '' for the block
   *
   * @return void
   */
  public function write(FormInterface $form, array $fields, array &$data, array $values, array &$current, ValueContext $context, array $path, string $label): void
  {
    $byKeyname = [];
    foreach ($fields as $field)
    {
      $type = $this->valueForms->fieldType($field);
      if (null !== $type && $type->hasValue() && $form->has($field->getId()))
      {
        $byKeyname[(string) $field->getKeyname()] = $field;
      }
    }
    foreach ($values as $keyname => $value)
    {
      $keyname = (string) $keyname;
      $name = '' !== $label ? "{$label}.{$keyname}" : $keyname;
      $field = $byKeyname[$keyname] ?? null;
      if (null === $field)
      {
        $context->changes->addError($name, new McpToolException('content_block.mcp.errors.unknown_field', ['%field%' => $keyname, '%fields%' => implode(', ', array_keys($byKeyname))]));
        continue;
      }
      if ($this->same($value, $current[$keyname] ?? null))
      {
        continue;
      }
      try
      {
        $fieldData = \is_array($data[$field->getId()] ?? null) ? $data[$field->getId()] : [];
        $this->field($form->get($field->getId()), $field, $fieldData, $value, $current[$keyname] ?? null, $context, [...$path, $field->getId()], $name);
        $data[$field->getId()] = $fieldData;
        $current[$keyname] = $value;
      }
      catch (McpToolException $exception)
      {
        $context->changes->addError($name, $exception);
      }
    }
  }

  /**
   * copy
   * The data of the values of a block, or of a row, for a copy of the block: the rows of its lists are new rows of the
   * copy, added to the forms of its rows (the row of a group is its first row).
   *
   * @param FormInterface<mixed>               $form    form of the values of the copy
   * @param list<EditorComponentTypeInterface> $fields
   * @param array<string, mixed>               $data    data of the values of the source
   * @param string                             $path    path of $form from the form of the block ("values/<id>/<row>")
   * @param EditorChanges                      $changes the rows of the copy are counted (EditorChanges::MAX_ROWS)
   * @param array<string, string>              $names   paths of the rows of the source => paths of the rows of the
   *                                                    copy, completed
   *
   * @return array<string, mixed>
   */
  public function copy(FormInterface $form, array $fields, array $data, string $path, EditorChanges $changes, array &$names): array
  {
    foreach ($fields as $field)
    {
      $rows = $data[$field->getId()] ?? null;
      if (!\is_array($rows) || !$this->schemas->isRows($field) || !$form->has($field->getId()))
      {
        continue;
      }
      $rowsForm = $form->get($field->getId());
      $copies = [];
      foreach ($rows as $name => $row)
      {
        // Before the form of the row is made
        $changes->countRow();
        [$copyName, $rowForm] = GroupType::getName() === $field->getType() ? $this->firstRow($rowsForm) : $this->newRow($rowsForm, $field);
        if (null === $rowForm || !\is_array($row))
        {
          continue;
        }
        $names["{$path}/{$field->getId()}/{$name}"] = "{$path}/{$field->getId()}/{$copyName}";
        $copies[$copyName] = $this->copy($rowForm, $this->schemas->children($field), $row, "{$path}/{$field->getId()}/{$copyName}", $changes, $names);
      }
      $data[$field->getId()] = $copies;
    }

    return $data;
  }

  /**
   * field
   *
   * @param FormInterface<mixed>         $form    form of the value of the field (or of its rows)
   * @param EditorComponentTypeInterface $field
   * @param array<string, mixed>         $data    data submitted to $form, changed
   * @param mixed                        $value   value sent
   * @param mixed                        $current value read
   * @param ValueContext                 $context
   * @param list<string>                 $path    names of the forms from the form of the block to $form
   * @param string                       $label
   *
   * @return void
   */
  private function field(FormInterface $form, EditorComponentTypeInterface $field, array &$data, mixed $value, mixed $current, ValueContext $context, array $path, string $label): void
  {
    $type = (string) $field->getType();
    if ($this->schemas->isRows($field))
    {
      $this->rows($form, $field, $data, $value, $current, $context, $path, $label);
    }
    elseif (\in_array($type, [ImageType::getName(), FileType::getName()], true))
    {
      $this->file($form, $type, $data, $value, $current, $context, $path, $label);
    }
    elseif (ObjectType::getName() === $type)
    {
      $data[ObjectType::DATA_OBJECT] = null !== $value ? $this->references->object($value, $this->entityClass($field), \is_string($current) ? [$current] : []) : '';
    }
    elseif (ObjectsType::getName() === $type)
    {
      $data[ObjectsType::DATA_OBJECTS] = $this->objects($field, $value, $current);
    }
    else
    {
      $this->inputs($form, $field, $data, $value, $current, $context, $path, $label);
    }
  }

  /**
   * inputs
   * The inputs exposed of the form of a value (one input: the value is this input), the internal link and the file of a
   * button; the international number of a phone number.
   *
   * @param FormInterface<mixed>         $form
   * @param EditorComponentTypeInterface $field
   * @param array<string, mixed>         $data
   * @param mixed                        $value
   * @param mixed                        $current
   * @param ValueContext                 $context
   * @param list<string>                 $path
   * @param string                       $label
   *
   * @return void
   *
   * @throws McpToolException when the field has no input, the value is not an object of its inputs, or an input is not
   *                          one of the field
   */
  private function inputs(FormInterface $form, EditorComponentTypeInterface $field, array &$data, mixed $value, mixed $current, ValueContext $context, array $path, string $label): void
  {
    $exposed = $this->schemas->exposedFields($form);
    $button = ValueSchemaFactory::TYPE_BUTTON === $field->getType();
    $names = array_keys($exposed);
    if ($button)
    {
      $names = [...$names, ValueSchemaFactory::LINK_ENTITY_KEY, ValueSchemaFactory::LINK_FILE];
    }
    if ([] === $names)
    {
      throw new McpToolException('content_block.mcp.errors.field_read_only', ['%field%' => (string) $field->getKeyname()]);
    }
    if (1 === \count($names))
    {
      $inputs = [$names[0] => $value];
      $currentInputs = [$names[0] => $current];
    }
    else
    {
      if (!\is_array($value) || ([] !== $value && array_is_list($value)))
      {
        throw new McpToolException('content_block.mcp.errors.value_object', ['%inputs%' => implode(', ', $names)]);
      }
      $inputs = $value;
      $currentInputs = \is_array($current) ? $current : [];
    }
    foreach ($inputs as $name => $input)
    {
      $name = (string) $name;
      if (!\in_array($name, $names, true))
      {
        throw new McpToolException('content_block.mcp.errors.unknown_input', ['%input%' => $name, '%inputs%' => implode(', ', $names)]);
      }
      if ($this->same($input, $currentInputs[$name] ?? null))
      {
        continue;
      }
      if ($button && ValueSchemaFactory::LINK_ENTITY_KEY === $name)
      {
        $kept = $currentInputs[$name] ?? null;
        $data[$name] = null !== $input ? $this->references->link($input, \is_string($kept) ? [$kept] : []) : '';
      }
      elseif ($button && ValueSchemaFactory::LINK_FILE === $name)
      {
        $this->file($form, FileType::getName(), $data, $input, $currentInputs[$name] ?? null, $context, $path, "{$label}.{$name}");
      }
      elseif (WysiwygType::getName() === $field->getType() && \is_string($input))
      {
        $data[$name] = $this->internalLinks((string) $exposed[$name]->toSubmitted($input, $this->sanitizer), $currentInputs[$name] ?? null);
      }
      else
      {
        $data[$name] = $exposed[$name]->toSubmitted($input, $this->sanitizer);
      }
    }
    $this->phone($form, $field, $data, $inputs, $currentInputs, $names[0]);
  }

  /**
   * phone
   * The international number of a phone number changed (a field "phone", the number of a button).
   *
   * @param FormInterface<mixed>         $form
   * @param EditorComponentTypeInterface $field
   * @param array<string, mixed>         $data
   * @param array<array-key, mixed>      $inputs        inputs sent
   * @param array<array-key, mixed>      $currentInputs inputs read
   * @param string                       $first         the first input of the field
   *
   * @return void
   */
  private function phone(FormInterface $form, EditorComponentTypeInterface $field, array &$data, array $inputs, array $currentInputs, string $first): void
  {
    $typed = match ($field->getType())
    {
      PhoneType::getName() => $first,
      ValueSchemaFactory::TYPE_BUTTON => 'linkPhone',
      default => null,
    };
    if (null === $typed || !\array_key_exists($typed, $inputs) || $this->same($inputs[$typed], $currentInputs[$typed] ?? null) || !$form->has(PhoneType::DATA_FULL))
    {
      return;
    }
    $phone = PhoneNumber::full(
      \is_scalar($inputs[$typed]) ? (string) $inputs[$typed] : null,
      \is_scalar($currentInputs[$typed] ?? null) ? (string) $currentInputs[$typed] : null,
      \is_scalar($data[PhoneType::DATA_FULL] ?? null) ? (string) $data[PhoneType::DATA_FULL] : null,
      \is_scalar($data[PhoneType::DATA_COUNTRY] ?? null) ? (string) $data[PhoneType::DATA_COUNTRY] : null,
    );
    $data[PhoneType::DATA_FULL] = $phone['full'] ?? '';
    if ($form->has(PhoneType::DATA_COUNTRY))
    {
      $data[PhoneType::DATA_COUNTRY] = $phone['country'] ?? '';
    }
  }

  /**
   * file
   * An image ({"url", "alt"}) or a file ({"url"}): the URL read keeps the file, another URL is imported before the
   * submission, null removes it.
   *
   * @param FormInterface<mixed> $form      form of the value
   * @param string               $fieldname image or file
   * @param array<string, mixed> $data
   * @param mixed                $value
   * @param mixed                $current
   * @param ValueContext         $context
   * @param list<string>         $path      names of the forms from the form of the block to the form of the value
   * @param string               $label
   *
   * @return void
   *
   * @throws McpToolException when the value is not a file, a new image has no alternative text, a required file is
   *                          removed, or the alternative text cannot change
   */
  private function file(FormInterface $form, string $fieldname, array &$data, mixed $value, mixed $current, ValueContext $context, array $path, string $label): void
  {
    $image = ImageType::getName() === $fieldname;
    $delete = $fieldname.self::DELETE_FILE;
    $context->changes->removeImport(new PendingImport($context->block, $path, $fieldname, '', null, $label)->key());
    if (null === $value)
    {
      if (null !== $current)
      {
        // A required file has no input of deletion (entity-file-bundle)
        $data[$delete] = $form->has($delete) ? '1' : throw new McpToolException('content_block.mcp.errors.file_required');
      }

      return;
    }
    if (!\is_array($value) || !\is_string($value['url'] ?? null) || '' === trim($value['url']))
    {
      throw new McpToolException($image ? 'content_block.mcp.errors.image_invalid' : 'content_block.mcp.errors.file_invalid');
    }
    if ($form->has($delete))
    {
      $data[$delete] = '';
    }
    if (\is_array($current) && $value['url'] === ($current['url'] ?? null))
    {
      // The file read: kept, its alternative text can change alone
      if ($image && \array_key_exists('alt', $value) && $value['alt'] !== ($current['alt'] ?? null))
      {
        $data[self::IMAGE_ALT] = $form->has(self::IMAGE_ALT) ? (\is_scalar($value['alt']) ? (string) $value['alt'] : '') : throw new McpToolException('content_block.mcp.errors.alt_read_only');
      }

      return;
    }
    $alt = $image && \is_string($value['alt'] ?? null) ? trim($value['alt']) : null;
    if ($image && (null === $alt || '' === $alt))
    {
      throw new McpToolException('content_block.mcp.errors.alt_required');
    }
    $context->changes->addImport(new PendingImport($context->block, $path, $fieldname, trim($value['url']), $alt, $label));
  }

  /**
   * rows
   * The rows of a list or a group replaced by the rows sent, in their order: an existing row by its number, a new row
   * from the prototype of a row of the editor; the rows of a list that are not sent are removed.
   *
   * @param FormInterface<mixed>         $form    form of the rows (ContentBlockRowsType)
   * @param EditorComponentTypeInterface $field
   * @param array<string, mixed>         $data    data submitted to the rows, by name of row
   * @param mixed                        $value
   * @param mixed                        $current
   * @param ValueContext                 $context
   * @param list<string>                 $path
   * @param string                       $label
   *
   * @return void
   *
   * @throws McpToolException when the rows are not a list of rows, are too many, or a row is given twice
   */
  private function rows(FormInterface $form, EditorComponentTypeInterface $field, array &$data, mixed $value, mixed $current, ValueContext $context, array $path, string $label): void
  {
    if (!\is_array($value) || !array_is_list($value))
    {
      throw new McpToolException('content_block.mcp.errors.rows_invalid');
    }
    $max = $this->schemas->maxRows($field);
    if (\count($value) > $max)
    {
      throw new McpToolException('content_block.mcp.errors.rows_max', ['%max%' => (string) $max]);
    }
    $currentRows = [];
    foreach (\is_array($current) ? $current : [] as $row)
    {
      if (\is_array($row) && \is_int($row['row'] ?? null))
      {
        $currentRows[$row['row']] = (array) ($row['values'] ?? []);
      }
    }
    // The files of the rows replaced are imported again only when they are sent
    foreach ($context->changes->imports($context->block) as $import)
    {
      if (\array_slice($import->path, 0, \count($path)) === $path)
      {
        $context->changes->removeImport($import->key());
      }
    }
    $children = $this->schemas->children($field);
    $rows = [];
    foreach ($value as $index => $row)
    {
      $values = \is_array($row) ? $row['values'] ?? [] : null;
      if (!\is_array($values) || ([] !== $values && array_is_list($values)))
      {
        throw new McpToolException('content_block.mcp.errors.rows_invalid');
      }
      // Before the form of the row is made
      $context->changes->countRow();
      [$name, $rowForm, $rowCurrent] = $this->row($form, $field, $row, $currentRows, $context->new);
      if (isset($rows[$name]))
      {
        throw new McpToolException('content_block.mcp.errors.row_twice', ['%row%' => (string) ($row['row'] ?? '')]);
      }
      $rowData = \is_array($data[$name] ?? null) ? $data[$name] : (array) FormData::submitted($rowForm);
      $rowData[ContentBlockRowType::POSITION] = (string) $index;
      $this->write($rowForm, $children, $rowData, $values, $rowCurrent, $context, [...$path, $name], "{$label}[{$index}]");
      $rows[$name] = $rowData;
    }
    $data = $rows;
  }

  /**
   * row
   * The form of a row sent: an existing row by its number (the row of a group), a new row of a list from its prototype,
   * added to the form of the rows. In a new block, the number of a row is ignored: its rows are new.
   *
   * @param FormInterface<mixed>         $form        form of the rows
   * @param EditorComponentTypeInterface $field
   * @param array<string, mixed>         $row         row sent
   * @param array<int, array<mixed>>     $currentRows values read, by number of row
   * @param bool                         $new         rows of a new block
   *
   * @return array{0: string, 1: FormInterface<mixed>, 2: array<string, mixed>} name of the row, its form, its values read
   *
   * @throws McpToolException when the row does not exist
   */
  private function row(FormInterface $form, EditorComponentTypeInterface $field, array $row, array $currentRows, bool $new): array
  {
    $number = $new ? null : $row['row'] ?? null;
    if (null !== $number)
    {
      $name = \is_int($number) ? ContentBlockRowsType::ROW_PREFIX.$number : '';
      if ('' === $name || !$form->has($name))
      {
        throw new McpToolException('content_block.mcp.errors.row_unknown', ['%row%' => \is_scalar($number) ? (string) $number : '']);
      }

      return [$name, $form->get($name), $currentRows[$number] ?? []];
    }
    [$name, $rowForm] = GroupType::getName() === $field->getType() ? $this->firstRow($form) : $this->newRow($form, $field);
    if (null === $rowForm)
    {
      throw new McpToolException('content_block.mcp.errors.row_unknown', ['%row%' => '0']);
    }

    return [$name, $rowForm, $new ? [] : $currentRows[array_key_first($currentRows) ?? 0] ?? []];
  }

  /**
   * firstRow
   * The row of a group: always in its form.
   *
   * @param FormInterface<mixed> $form form of the rows
   *
   * @return array{0: string, 1: FormInterface<mixed>|null}
   */
  private function firstRow(FormInterface $form): array
  {
    foreach ($form as $name => $rowForm)
    {
      return [(string) $name, $rowForm];
    }

    return ['', null];
  }

  /**
   * newRow
   * A new row of a list from the prototype of the editor, added to the form of the rows.
   *
   * @param FormInterface<mixed>         $form  form of the rows
   * @param EditorComponentTypeInterface $field
   *
   * @return array{0: string, 1: FormInterface<mixed>}
   */
  private function newRow(FormInterface $form, EditorComponentTypeInterface $field): array
  {
    $name = EditorChanges::newKey();
    $config = $form->getConfig();
    $rowForm = $this->formFactory->createNamed($name, ContentBlockRowType::class, null, [
      'field' => $field,
      'block' => $config->getOption('block'),
      'state' => $config->getOption('state'),
      'list_value' => $config->getOption('list_value'),
      'auto_initialize' => false,
    ]);
    $form->add($rowForm);

    return [$name, $rowForm];
  }

  /**
   * objects
   *
   * @param EditorComponentTypeInterface $field
   * @param mixed                        $value
   * @param mixed                        $current
   *
   * @return list<string>
   *
   * @throws McpToolException when the value is not a list, or a new reference is not one the user may choose
   */
  private function objects(EditorComponentTypeInterface $field, mixed $value, mixed $current): array
  {
    if (null === $value)
    {
      return [];
    }
    if (!\is_array($value) || !array_is_list($value))
    {
      throw new McpToolException('content_block.mcp.errors.objects_invalid');
    }
    $kept = array_values(array_filter(\is_array($current) ? $current : [], \is_string(...)));
    $entityClass = $this->entityClass($field);

    return array_map(fn (mixed $reference): string => $this->references->object($reference, $entityClass, $kept), $value);
  }

  /**
   * internalLinks
   * The HTML of a wysiwyg as the type stores it (the sanitizer of the bundle, after the one of mcp-bundle), then each of
   * its internal links checked: the links read are kept, a new link must be an entity that the user may choose.
   *
   * @param string $html    HTML cleaned by the WysiwygSanitizer of mcp-bundle
   * @param mixed  $current HTML read
   *
   * @return string
   *
   * @throws McpToolException when the HTML changes when it is cleaned again, or a text looks like an internal link
   *                          without being one
   */
  private function internalLinks(string $html, mixed $current): string
  {
    $html = $this->htmlSanitizer->sanitize($html);
    if ($this->htmlSanitizer->sanitize($html) !== $html)
    {
      throw new McpToolException('mcp.errors.html_invalid');
    }
    preg_match_all(self::INTERNAL_LINK_PATTERN, \is_string($current) ? $current : '', $matches);
    $kept = $matches[1];
    $links = 0;
    $checked = (string) preg_replace_callback(self::INTERNAL_LINK_PATTERN, function (array $match) use ($kept, &$links): string {
      ++$links;

      return ValueSchemaFactory::INTERNAL_LINK.$this->references->link($match[1], $kept).'#';
    }, $html);
    if (substr_count($html, ValueSchemaFactory::INTERNAL_LINK) !== $links)
    {
      throw new McpToolException('content_block.mcp.errors.internal_link');
    }

    return $checked;
  }

  /**
   * entityClass
   * The class of the objects of a field "object" / "objects" (option entityClass), null for every target.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return string|null
   */
  private function entityClass(EditorComponentTypeInterface $field): ?string
  {
    $type = $this->valueForms->fieldType($field);

    return null !== $type ? ObjectType::entityClass(new FieldContext($field, $this->valueForms->options($type, $field))) : null;
  }

  /**
   * same
   * Whether a value sent is the one read: the same JSON, whatever the order of the keys of its objects.
   *
   * @param mixed $value
   * @param mixed $current
   *
   * @return bool
   */
  private function same(mixed $value, mixed $current): bool
  {
    return $this->canonical($value) === $this->canonical($current);
  }

  /**
   * canonical
   *
   * @param mixed $value
   *
   * @return mixed
   */
  private function canonical(mixed $value): mixed
  {
    if ($value instanceof \stdClass)
    {
      $value = (array) $value;
    }
    if (!\is_array($value))
    {
      return $value;
    }
    if (!array_is_list($value))
    {
      ksort($value);
    }

    return array_map($this->canonical(...), $value);
  }
}
