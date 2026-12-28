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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Model;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\FormPage;
use Austral\ContentBlockBundle\Bridge\Admin\Model\VariantModel;
use Austral\ContentBlockBundle\Bridge\Mcp\McpCall;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Handler\FormResult;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Translation\McpTranslator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Environment;

/**
 * Austral Model Saver.
 *
 * The engine of content_block_model_create and content_block_model_update: the model asked (ModelEditor) is ONE
 * submission of the form of the module of the components (FormPage::createForm(), method PATCH, without CSRF token,
 * as the tools of the modules), saved as the admin saves it (FormHandler, FormPage::save(): the events of the admin,
 * the keyname made from the name when it is empty, the cache of the blocks). The same rules as the admin (keynames,
 * templates, the tree of the fields rebuilt by setTree(), slots, roles JSON-LD, required inputs...). All or nothing:
 * an error of the format, of the usage of the model (ModelGuard) or of the form, and nothing is saved; the errors are
 * given by operation, field and property. After a failure, the EntityManager is cleared and the services of the
 * request that keep entities are reset.
 *
 * The form offers the variants of a field only when the model has variants (the admin saves them first): the
 * variants asked are given to the model before the form is built, then submitted with the rest.
 *
 * A template is saved as it is given; a template that Twig cannot find is a warning, never an error. A keyname changed
 * (model or field) is a warning too: the templates that use it are to be checked.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelSaver
{
  /**
   * Operations of a call, at most.
   */
  public const int MAX_OPERATIONS = 50;

  /**
   * Bytes of the texts of a call, at most (64 KiB), checked before anything is read.
   */
  public const int MAX_TEXT_BYTES = 65536;

  /**
   * ModelSaver constructor
   *
   * @param ModelAccess            $access
   * @param ModelReader            $reader
   * @param ModelEditor            $editor
   * @param ModelGuard             $guard
   * @param ModelFormData          $formData
   * @param ModelErrors            $errors
   * @param FormPage               $formPage
   * @param FormHandler            $formHandler
   * @param FormRegistryInterface  $formRegistry
   * @param EntityManagerInterface $entityManager
   * @param McpTranslator          $translator
   * @param Environment|null       $twig          the loader of the templates (the warnings)
   * @param LoggerInterface|null   $logger
   * @param list<ResetInterface>   $resettables   the services of the request that keep entities, reset after a failure
   */
  public function __construct(
    private readonly ModelAccess $access,
    private readonly ModelReader $reader,
    private readonly ModelEditor $editor,
    private readonly ModelGuard $guard,
    private readonly ModelFormData $formData,
    private readonly ModelErrors $errors,
    private readonly FormPage $formPage,
    private readonly FormHandler $formHandler,
    private readonly FormRegistryInterface $formRegistry,
    private readonly EntityManagerInterface $entityManager,
    private readonly McpTranslator $translator,
    private readonly ?Environment $twig = null,
    private readonly ?LoggerInterface $logger = null,
    private readonly array $resettables = [],
  ) {
  }

  /**
   * create
   * A new model: the right "create" of the module of the components.
   *
   * @param mixed $model the model, in the format read by content_block_model_get
   *
   * @return array{model: array<string, mixed>, warnings: list<string>}
   *
   * @throws McpToolException when the model is not an object, or its format is not valid (the errors by field and
   *                          property)
   * @throws \LogicException  when the module of the components does not create components
   */
  public function create(mixed $model): array
  {
    $module = $this->access->module(ModuleAction::CREATE);
    if (!\is_array($model) || ([] !== $model && array_is_list($model)))
    {
      throw new McpToolException('content_block.mcp.model_errors.model_object');
    }
    $this->checkText($model);
    $request = $this->access->request();
    $component = $this->formPage->newObject($module);
    if (!$component instanceof EditorComponentInterface)
    {
      throw new \LogicException(\sprintf('The module of the components creates %s, not a %s.', $component::class, EditorComponentInterface::class));
    }
    $changes = new ModelChanges($this->translator);
    $state = $this->editor->create(self::json($this->reader->read($component, false)), $model, $changes);
    if ($changes->hasErrors())
    {
      throw $changes->failed();
    }
    $this->submit($module, $request, $component, $state, true, [], $changes);

    return ['model' => $this->reader->read($component), 'warnings' => $changes->warnings()];
  }

  /**
   * update
   * The operations applied to a model: the right "edit" of the module of the components.
   *
   * @param array<string, mixed> $arguments the model ("id" or "keyname") and the operations
   *
   * @return array{model: array<string, mixed>, operations: list<array{op: string, field: string|null}>, warnings: list<string>}
   *
   * @throws McpToolException when there are too many operations, or the operations are not valid or would lose
   *                          content of the blocks (the errors by operation, field and property)
   */
  public function update(array $arguments): array
  {
    $module = $this->access->module(ModuleAction::EDIT);
    $operations = \is_array($arguments['operations'] ?? null) ? array_values($arguments['operations']) : [];
    if (\count($operations) > self::MAX_OPERATIONS)
    {
      throw new McpToolException('content_block.mcp.model_errors.operations_max', ['%max%' => (string) self::MAX_OPERATIONS]);
    }
    $this->checkText($operations);
    $component = $this->access->find($module, $arguments, ModuleAction::EDIT);
    $request = $this->access->request();
    $changes = new ModelChanges($this->translator);
    $before = self::json($this->reader->read($component));
    [$state, $results] = $this->editor->update($before, $operations, $changes);
    if (!$changes->hasErrors())
    {
      $this->guard->check($component, $before, $state, $changes);
    }
    if ($changes->hasErrors())
    {
      throw $changes->failed();
    }
    $this->submit($module, $request, $component, $state, false, $component->getTemplates(), $changes);
    // Once saved: a keyname removed is made from the name
    if (\is_string($before['keyname'] ?? null) && $before['keyname'] !== $component->getKeyname())
    {
      $changes->addWarning('content_block.mcp.model_warnings.keyname', ['%before%' => $before['keyname'], '%after%' => (string) $component->getKeyname()]);
    }

    return ['model' => $this->reader->read($component), 'operations' => $results, 'warnings' => $changes->warnings()];
  }

  /**
   * submit
   * The model submitted to the form of the module and saved as the admin saves it.
   *
   * @param Module                   $module
   * @param Request                  $request
   * @param EditorComponentInterface $component
   * @param array<string, mixed>     $state     the model asked
   * @param bool                     $create
   * @param array<string, mixed>     $templates the templates before the call: the warnings are for the other ones
   * @param ModelChanges             $changes
   *
   * @return void
   *
   * @throws McpToolException when the form refuses the model (its errors by field and property)
   * @throws \LogicException  when the form was not submitted
   */
  private function submit(Module $module, Request $request, EditorComponentInterface $component, array $state, bool $create, array $templates, ModelChanges $changes): void
  {
    try
    {
      // The form offers the variants of the fields when the model has variants
      $component->setVariants(VariantModel::toArray($this->variantModels(\is_array($state['variants'] ?? null) ? $state['variants'] : [])));
      $form = $this->formPage->createForm($module, $request, $component, $create, McpCall::formOptions($this->formRegistry, ['method' => ModuleEntities::FORM_METHOD]));
      [$data, $paths] = $this->formData->submitted($form, $state, $changes);
      if ($changes->hasErrors())
      {
        throw $changes->failed();
      }
      $submission = $request->duplicate([], [$form->getName() => $data], null, null, []);
      $submission->setMethod(ModuleEntities::FORM_METHOD);
      $result = $this->formHandler->process($form, $submission, function () use ($module, $request, $form, $component, $create): void {
        $this->formPage->save($module, $request, $form, $component, $create);
      });
      if (FormResult::STATUS_INVALID === $result->getStatus())
      {
        $this->errors->collect($form, $paths, $changes);
        throw $changes->failed();
      }
      if (!$result->isSaved())
      {
        throw new \LogicException('The form of the model was not submitted.');
      }
    }
    catch (\Throwable $exception)
    {
      // Nothing of the call stays in memory: a later flush of the request saves nothing
      $this->rollback();
      throw $exception;
    }
    $this->checkTemplates($component, $templates, $changes);
  }

  /**
   * variantModels
   *
   * @param array<array-key, mixed> $variants
   *
   * @return list<VariantModel>
   */
  private function variantModels(array $variants): array
  {
    $models = [];
    foreach (array_values(array_filter($variants, 'is_array')) as $position => $variant)
    {
      $model = new VariantModel();
      $model->keyname = \is_string($variant['keyname'] ?? null) ? $variant['keyname'] : null;
      $model->label = \is_string($variant['label'] ?? null) ? $variant['label'] : null;
      $model->default = true === ($variant['default'] ?? false);
      $model->position = $position;
      $models[] = $model;
    }

    return $models;
  }

  /**
   * checkTemplates
   * A warning for each template given by the call that Twig cannot find.
   *
   * @param EditorComponentInterface $component
   * @param array<string, mixed>     $before    the templates before the call
   * @param ModelChanges             $changes
   *
   * @return void
   */
  private function checkTemplates(EditorComponentInterface $component, array $before, ModelChanges $changes): void
  {
    if (null === $this->twig)
    {
      return;
    }
    foreach ($component->getTemplates() as $channel => $template)
    {
      if (\is_string($template) && $template !== ($before[$channel] ?? null) && !$this->twig->getLoader()->exists($template))
      {
        $changes->addWarning('content_block.mcp.model_warnings.template', ['%channel%' => (string) $channel, '%template%' => $template]);
      }
    }
  }

  /**
   * checkText
   * The bytes of the strings sent.
   *
   * @param array<array-key, mixed> $value
   *
   * @return void
   *
   * @throws McpToolException when there are more than MAX_TEXT_BYTES
   */
  private function checkText(array $value): void
  {
    if (self::textBytes($value) > self::MAX_TEXT_BYTES)
    {
      throw new McpToolException('content_block.mcp.model_errors.text_max', ['%max%' => (string) (self::MAX_TEXT_BYTES / 1024)]);
    }
  }

  /**
   * textBytes
   *
   * @param array<array-key, mixed> $value
   *
   * @return int
   */
  private static function textBytes(array $value): int
  {
    $bytes = 0;
    foreach ($value as $key => $item)
    {
      $bytes += \strlen((string) $key) + (\is_string($item) ? \strlen($item) : (\is_array($item) ? self::textBytes($item) : 0));
    }

    return $bytes;
  }

  /**
   * rollback
   * After a failure: the EntityManager is cleared and the services that keep entities are reset. A failure of the
   * rollback is logged: the error of the call is the one given.
   *
   * @return void
   */
  private function rollback(): void
  {
    McpCall::rollback($this->entityManager, $this->resettables, $this->logger, 'Content block: the EntityManager cannot be cleared after a failed MCP change of a model: {message}');
  }

  /**
   * json
   * The model read as the JSON of the tools: its objects as arrays.
   *
   * @param array<string, mixed> $model
   *
   * @return array<string, mixed>
   */
  private static function json(array $model): array
  {
    $decoded = json_decode(json_encode($model, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), true, 512, \JSON_THROW_ON_ERROR);

    return \is_array($decoded) ? $decoded : [];
  }
}
