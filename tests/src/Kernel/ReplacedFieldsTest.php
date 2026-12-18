<?php

declare(strict_types=1);

namespace Drupal\Tests\sql_sanitize_extended\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\sql_sanitize_extended\Configuration;
use Drupal\sql_sanitize_extended\SqlContentEntityTypes;
use Drupal\sql_sanitize_extended\Stage\FieldReplacer;

final class ReplacedFieldsTest extends SanitizeKernelTestBase {

  protected static $modules = ['system', 'sql_sanitize_extended', 'user', 'field', 'text', 'filter', 'node'];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node']);
    foreach (['bundle_with_replaced_field', 'bundle_keeping_field'] as $bundle) {
      NodeType::create(['type' => $bundle, 'name' => $bundle])->save();
    }
    FieldStorageConfig::create(['field_name' => 'field_replaced', 'entity_type' => 'node', 'type' => 'string'])->save();
    foreach (['bundle_with_replaced_field', 'bundle_keeping_field'] as $bundle) {
      FieldConfig::create(['field_name' => 'field_replaced', 'entity_type' => 'node', 'bundle' => $bundle])->save();
    }
  }

  /**
   * A node with a second revision, so the revision tables hold two rows.
   */
  private function createNodeWithTwoRevisions(string $bundle): NodeInterface {
    $node = Node::create(['type' => $bundle, 'title' => 'Real Name', 'field_replaced' => 'Real Name', 'uid' => self::ADMINISTRATOR_UID]);
    $node->save();
    $node->setNewRevision();
    $node->setTitle('Renamed Real Name')->set('field_replaced', 'Renamed Real Name')->save();
    return $node;
  }

  /**
   * @return list<string>
   */
  private function distinctValues(string $table, string $column, int $nid, string $idColumn = 'nid'): array {
    $values = array_values(array_unique($this->container->get('database')->select($table, 't')->fields('t', [$column])->condition($idColumn, $nid)->execute()->fetchCol()));
    sort($values);
    return $values;
  }

  public function testLabelIsReplacedInDataAndAllRevisions(): void {
    $node = $this->createNodeWithTwoRevisions('bundle_with_replaced_field');

    $this->sanitize(new Configuration(replaceFields: ['node.bundle_with_replaced_field.title=Kontaktperson']), [FieldReplacer::class]);

    $this->assertSame([['Kontaktperson'], ['Kontaktperson']], [
      $this->distinctValues('node_field_data', 'title', (int) $node->id()),
      $this->distinctValues('node_field_revision', 'title', (int) $node->id()),
    ]);
  }

  public function testLabelOfOtherBundleIsKept(): void {
    $node = $this->createNodeWithTwoRevisions('bundle_keeping_field');

    $this->sanitize(new Configuration(replaceFields: ['node.bundle_with_replaced_field.title=Kontaktperson']), [FieldReplacer::class]);

    $this->assertSame([['Renamed Real Name'], ['Real Name', 'Renamed Real Name']], [
      $this->distinctValues('node_field_data', 'title', (int) $node->id()),
      $this->distinctValues('node_field_revision', 'title', (int) $node->id()),
    ]);
  }

  public function testStringFieldIsReplacedInDataAndAllRevisions(): void {
    $node = $this->createNodeWithTwoRevisions('bundle_with_replaced_field');

    $this->sanitize(new Configuration(replaceFields: ['node.bundle_with_replaced_field.field_replaced=Kontaktperson']), [FieldReplacer::class]);

    $this->assertSame([['Kontaktperson'], ['Kontaktperson']], [
      $this->distinctValues('node__field_replaced', 'field_replaced_value', (int) $node->id(), 'entity_id'),
      $this->distinctValues('node_revision__field_replaced', 'field_replaced_value', (int) $node->id(), 'entity_id'),
    ]);
  }

  public function testStringFieldOfOtherBundleIsKept(): void {
    $node = $this->createNodeWithTwoRevisions('bundle_keeping_field');

    $this->sanitize(new Configuration(replaceFields: ['node.bundle_with_replaced_field.field_replaced=Kontaktperson']), [FieldReplacer::class]);

    $this->assertSame([['Renamed Real Name'], ['Real Name', 'Renamed Real Name']], [
      $this->distinctValues('node__field_replaced', 'field_replaced_value', (int) $node->id(), 'entity_id'),
      $this->distinctValues('node_revision__field_replaced', 'field_replaced_value', (int) $node->id(), 'entity_id'),
    ]);
  }

  public function testMissingConfiguredFieldIsSkippedAndOthersAreReplaced(): void {
    $node = $this->createNodeWithTwoRevisions('bundle_with_replaced_field');

    $this->sanitize(new Configuration(replaceFields: ['node.bundle_with_replaced_field.typo=Kontaktperson', 'node.bundle_with_replaced_field.title=Kontaktperson']), [FieldReplacer::class]);

    $this->assertSame(['Kontaktperson'], $this->distinctValues('node_field_data', 'title', (int) $node->id()));
  }

  private function stage(Configuration $configuration): FieldReplacer {
    return new FieldReplacer(
      $this->container->get('database'),
      $this->container->get('entity_field.manager'),
      new SqlContentEntityTypes($this->container->get('entity_type.manager')),
      $this->logger,
      $configuration,
    );
  }

  public function testOtherBaseFieldIsReportedAsUnsupported(): void {
    $stage = $this->stage(new Configuration(replaceFields: ['node.bundle_with_replaced_field.uid=Kontaktperson']));

    $this->assertSame(['--replace-fields: "node.bundle_with_replaced_field.uid" is a base field other than the label; only the label and configurable string fields are supported.'], $stage->validate()['errors']);
  }

  public function testUnsupportedFieldIsNotWrittenWhenValidationIsSkipped(): void {
    FieldStorageConfig::create(['field_name' => 'field_not_a_string', 'entity_type' => 'node', 'type' => 'integer'])->save();
    FieldConfig::create(['field_name' => 'field_not_a_string', 'entity_type' => 'node', 'bundle' => 'bundle_with_replaced_field'])->save();
    $node = Node::create(['type' => 'bundle_with_replaced_field', 'title' => 'Real Name', 'field_not_a_string' => 7, 'uid' => self::ADMINISTRATOR_UID]);
    $node->save();

    $this->sanitize(new Configuration(replaceFields: ['node.bundle_with_replaced_field.field_not_a_string=3']), [FieldReplacer::class]);

    $this->assertSame(['7'], $this->distinctValues('node__field_not_a_string', 'field_not_a_string_value', (int) $node->id(), 'entity_id'));
  }

  public function testLabelOfMisspelledBundleIsWarnedAbout(): void {
    $stage = $this->stage(new Configuration(replaceFields: ['node.misspelled_bundle.title=Kontaktperson']));

    $this->assertSame(['--replace-fields: no field "node.misspelled_bundle.title"; ignored.'], $stage->validate()['warnings']);
  }

  public function testValueLongerThanTheLabelIsReported(): void {
    $stage = $this->stage(new Configuration(replaceFields: ['node.bundle_with_replaced_field.title=' . str_repeat('x', 256)]));

    $this->assertSame(['--replace-fields: the value for "node.bundle_with_replaced_field.title" is longer than the field\'s 255 characters.'], $stage->validate()['errors']);
  }

}
