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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Model;

use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Field\JsonLdRole;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validation;

/**
 * The validation of the roles JSON-LD of the fields of a component in the admin (EditorComponentAdmin, collection of
 * the fields): a level of fields (the first level of the block, the fields of a list or of a group) has one "FAQ
 * question" and one "FAQ answer", or none; the roles of the list of objects and the roles that the type of the field
 * cannot have are not counted.
 */
#[CoversClass(EditorComponentAdmin::class)]
final class JsonLdRolesValidationTest extends TestCase
{
  /**
   * One question and one answer by level: valid; the levels are counted apart (the first level, each list, each
   * group).
   */
  public function testOneQuestionAndOneAnswerByLevel(): void
  {
    $question = self::field('question', 'text', JsonLdRole::FaqQuestion);
    $answer = self::field('answer', 'wysiwyg', JsonLdRole::FaqAnswer);
    $list = self::field('questions', 'list');
    $rowQuestion = self::field('rowQuestion', 'title', JsonLdRole::FaqQuestion);
    $rowAnswer = self::field('rowAnswer', 'textarea', JsonLdRole::FaqAnswer);
    $list->addChild($rowQuestion);
    $list->addChild($rowAnswer);
    $group = self::field('box', 'group');
    $groupQuestion = self::field('groupQuestion', 'text', JsonLdRole::FaqQuestion);
    $groupAnswer = self::field('groupAnswer', 'text', JsonLdRole::FaqAnswer);
    $group->addChild($groupQuestion);
    $group->addChild($groupAnswer);
    $objects = self::field('pages', 'objects', JsonLdRole::ItemList);

    self::assertSame([], $this->violations([$question, $answer, $list, $rowQuestion, $rowAnswer, $group, $groupQuestion, $groupAnswer, $objects]));
    self::assertSame([], $this->violations([self::field('title', 'text'), $objects]), 'No role of FAQ: valid.');
    self::assertSame([], $this->violations([]));
    self::assertSame([], $this->violations(null), 'Not a collection.');
  }

  /**
   * A question without answer, an answer without question, two questions on one level: one error by level, with the
   * keyname of a field of the level, translated in the domain of the bundle.
   */
  public function testAnIncompleteLevelIsRefused(): void
  {
    $question = self::field('question', 'text', JsonLdRole::FaqQuestion);
    $answer = self::field('answer', 'text', JsonLdRole::FaqAnswer);
    $list = self::field('questions', 'list');
    $alone = self::field('alone', 'text', JsonLdRole::FaqQuestion);
    $list->addChild($alone);

    $violations = $this->violations([$question, $answer, $list, $alone]);
    self::assertCount(1, $violations, 'The list has a question without answer.');
    self::assertSame('content_block.editor_component.errors.json_ld_faq', $violations[0]->getMessageTemplate());
    self::assertSame(['%keyname%' => 'alone'], $violations[0]->getParameters());

    self::assertCount(1, $this->violations([$question, $answer, self::field('second', 'textarea', JsonLdRole::FaqAnswer)]), 'Two answers.');
    self::assertCount(1, $this->violations([$question, self::field('other', 'title', JsonLdRole::FaqQuestion), $answer]), 'Two questions.');
    self::assertCount(1, $this->violations([$answer]), 'An answer alone.');
    self::assertCount(2, $this->violations([$question, $list, $alone]), 'Two levels incomplete: two errors.');
  }

  /**
   * A role that the type of the field cannot have (a question on an image, an answer on a title, a list of objects
   * on a text) is ignored, as when the role is saved.
   */
  public function testARoleThatTheTypeCannotHaveIsIgnored(): void
  {
    self::assertSame([], $this->violations([self::field('image', 'image', JsonLdRole::FaqQuestion)]));
    self::assertCount(1, $this->violations([self::field('question', 'text', JsonLdRole::FaqQuestion), self::field('title', 'title', JsonLdRole::FaqAnswer)]), 'An answer on a title does not count: the question is alone.');
    self::assertSame([], $this->violations([self::field('text', 'text', JsonLdRole::ItemList)]));
    $unknown = self::field('text', 'text');
    $unknown->setJsonLdRole('unknown');
    self::assertSame([], $this->violations([$unknown]));
  }

  /**
   * A field of the form.
   */
  private static function field(string $keyname, string $type, ?JsonLdRole $role = null): EditorComponentType
  {
    $field = new EditorComponentType();
    $field->setKeyname($keyname)->setName(ucfirst($keyname))->setType($type)->setJsonLdRole($role?->value);

    return $field;
  }

  /**
   * The violations of the roles JSON-LD of a collection of fields (the constraint of the form of the admin).
   *
   * @return list<ConstraintViolationInterface>
   */
  private function violations(mixed $fields): array
  {
    $violations = [];
    foreach (Validation::createValidator()->validate($fields, new Callback(EditorComponentAdmin::validateJsonLdRoles(...))) as $violation)
    {
      $violations[] = $violation;
    }

    return $violations;
  }
}
