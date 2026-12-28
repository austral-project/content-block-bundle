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

/**
 * Austral Pending Import.
 *
 * A file of a value given by its URL: imported (RemoteFileImporter of entity-file-bundle) into the value of the form of
 * the editor once the submission is valid, before the save.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final readonly class PendingImport
{
  /**
   * PendingImport constructor
   *
   * @param string       $block     key of the block in the editor
   * @param list<string> $path      names of the forms from the form of the block to the form of the value
   * @param string       $fieldname image or file
   * @param string       $url
   * @param string|null  $alt       alternative text of an image
   * @param string       $field     the field, as named in the errors ("items[0].picture")
   */
  public function __construct(
    public string $block,
    public array $path,
    public string $fieldname,
    public string $url,
    public ?string $alt,
    public string $field,
  ) {
  }

  /**
   * key
   * The key of the file in the submission: a later operation replaces the import of the same file.
   *
   * @return string
   */
  public function key(): string
  {
    return implode('/', [$this->block, ...$this->path, $this->fieldname]);
  }
}
