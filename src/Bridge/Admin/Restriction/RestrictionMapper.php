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

namespace Austral\ContentBlockBundle\Bridge\Admin\Restriction;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\RestrictionChoicesAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Restriction Mapper.
 *
 * The FormMapper of a restriction of an EditorComponent or a Library (RestrictionModel): its condition, then selects
 * (form-bundle) of the owner class, the object, the area and the container, "all" first (RestrictionChoices). The
 * objects and the areas depend on the owner class (option dynamic_choices: a submitted value must be one of them);
 * in the browser, they are loaded again from the module RestrictionChoicesAdmin when the owner class changes (option
 * source of the select of design-bundle).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RestrictionMapper
{
  /**
   * Placeholder of the value of the owner class in the URL of the choices (replaced by "{value}").
   */
  private const string VALUE_PLACEHOLDER = '__value__';

  /**
   * RestrictionMapper constructor
   *
   * @param RestrictionChoices  $choices
   * @param ModuleRegistry      $modules
   * @param ModuleAccess        $moduleAccess
   * @param AdminUrlGenerator   $urls
   * @param TranslatorInterface $translator
   */
  public function __construct(
    private readonly RestrictionChoices $choices,
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $urls,
    private readonly TranslatorInterface $translator,
  ) {
  }

  /**
   * create
   * The FormMapper of a restriction.
   *
   * @return FormMapper
   */
  public function create(): FormMapper
  {
    $all = $this->all();

    return new FormMapper('restriction', RestrictionModel::class)
      ->add(SelectField::create('condition', [
        'content_block.editor_component.restrictions.include' => RestrictionModel::INCLUDE,
        'content_block.editor_component.restrictions.exclude' => RestrictionModel::EXCLUDE,
      ], ['label' => 'content_block.editor_component.fields.condition', 'required' => true]))
      ->add(SelectField::create('owner', $all + $this->choices->owners(), $this->options('restriction_owner', [
        'helper' => 'content_block.editor_component.helpers.restriction_owner',
      ])))
      ->add(SelectField::create('ownerId', $all, $this->options('restriction_owner_id', [
        'dynamic_choices' => fn (mixed $data): array => $this->choices->objects($this->owner($data)),
        'select_options' => ['source' => $this->source('ids')],
      ])))
      ->add(SelectField::create('area', $all, $this->options('restriction_area', [
        'dynamic_choices' => fn (mixed $data): array => $this->choices->areas($this->owner($data)),
        'select_options' => ['source' => $this->source('areas')],
      ])))
      ->add(SelectField::create('container', $all + $this->choices->containers(), $this->options('restriction_container')));
  }

  /**
   * options
   * The options of a select of the restriction: its label, required (the value "all" is a choice), its labels not
   * translated (names of classes, objects, areas and containers; "all" is translated here).
   *
   * @param string               $field   key of the label (content_block.editor_component.fields.<field>)
   * @param array<string, mixed> $options
   *
   * @return array<string, mixed>
   */
  private function options(string $field, array $options = []): array
  {
    return $options + [
      'label' => "content_block.editor_component.fields.{$field}",
      'required' => true,
      'form_options' => ['choice_translation_domain' => false],
    ];
  }

  /**
   * all
   * The choice "all", translated.
   *
   * @return array<string, string>
   */
  private function all(): array
  {
    return [$this->translator->trans('content_block.editor_component.restrictions.all', [], 'austral') => RestrictionModel::ALL];
  }

  /**
   * source
   * The URL of the choices of a kind (ids, areas) for the owner class "{value}", null without the module (or the right
   * to use it): the select keeps its choices.
   *
   * @param string $kind RestrictionChoicesAdmin::KIND_*
   *
   * @return array{url: string, from: string}|null
   */
  private function source(string $kind): ?array
  {
    $definition = AdminModules::byAdmin($this->modules, RestrictionChoicesAdmin::class);
    if (null === $definition || !$this->moduleAccess->isGranted($definition, ModuleAction::LIST))
    {
      return null;
    }
    $url = $this->urls->definition($definition, ModuleAction::LIST, ['kind' => $kind, 'owner' => self::VALUE_PLACEHOLDER]);

    return ['url' => str_replace(self::VALUE_PLACEHOLDER, '{value}', $url), 'from' => 'owner'];
  }

  /**
   * owner
   * The owner class of the data of a restriction: the RestrictionModel, or the submitted array.
   *
   * @param mixed $data
   *
   * @return string|null
   */
  private function owner(mixed $data): ?string
  {
    $owner = $data instanceof RestrictionModel ? $data->owner : (\is_array($data) ? ($data['owner'] ?? null) : null);

    return \is_string($owner) ? $owner : null;
  }
}
