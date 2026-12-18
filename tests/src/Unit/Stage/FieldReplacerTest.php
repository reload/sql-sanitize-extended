<?php

declare(strict_types=1);

namespace Drupal\Tests\sql_sanitize_extended\Unit\Stage;

use Drupal\sql_sanitize_extended\Configuration;
use Drupal\sql_sanitize_extended\Stage\FieldReplacer;
use Drupal\sql_sanitize_extended\Stage\ReplacedFieldKind;
use Drupal\sql_sanitize_extended\Stage\UnsupportedFieldKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldReplacerTest extends TestCase {

  public function testEntryIsSplitIntoFieldKeyAndValue(): void {
    $this->assertSame(['node.person.title', 'Kontaktperson'], FieldReplacer::parse('node.person.title=Kontaktperson'));
  }

  public function testValueKeepsAnEqualsSign(): void {
    $this->assertSame(['node.person.title', 'a=b'], FieldReplacer::parse('node.person.title=a=b'));
  }

  #[DataProvider('malformedEntries')]
  public function testMalformedEntryIsRejectedWithMessage(string $entry): void {
    $result = FieldReplacer::problems(new Configuration(replaceFields: [$entry]), []);

    $this->assertSame(["--replace-fields: \"$entry\" must be <entity type>.<bundle>.<field>=<value>."], $result['errors']);
  }

  /**
   * @return array<string, array{entry: string}>
   */
  public static function malformedEntries(): array {
    return [
      'no value' => ['entry' => 'node.person.title'],
      'empty value' => ['entry' => 'node.person.title='],
      'field key with two parts' => ['entry' => 'node.title=Kontaktperson'],
      'field key with four parts' => ['entry' => 'node.person.title.extra=Kontaktperson'],
    ];
  }

  #[DataProvider('unsupportedFields')]
  public function testUnsupportedFieldIsRejectedWithMessage(string $fieldKey, UnsupportedFieldKind $kind, string $expectedError): void {
    $result = FieldReplacer::problems(new Configuration(replaceFields: ["$fieldKey=Kontaktperson"]), [$fieldKey => $kind]);

    $this->assertSame([$expectedError], $result['errors']);
  }

  /**
   * @return array<string, array{fieldKey: string, kind: UnsupportedFieldKind, expectedError: string}>
   */
  public static function unsupportedFields(): array {
    return [
      'base field other than the label' => [
        'fieldKey' => 'node.person.uid',
        'kind' => UnsupportedFieldKind::OtherBaseField,
        'expectedError' => '--replace-fields: "node.person.uid" is a base field other than the label; only the label and configurable string fields are supported.',
      ],
      'field without own tables' => [
        'fieldKey' => 'node.person.field_computed',
        'kind' => UnsupportedFieldKind::WithoutOwnTables,
        'expectedError' => '--replace-fields: "node.person.field_computed" is computed or has custom storage, so it has no tables of its own to replace values in.',
      ],
      'field that is not a string field' => [
        'fieldKey' => 'node.person.field_number',
        'kind' => UnsupportedFieldKind::NotAStringField,
        'expectedError' => '--replace-fields: "node.person.field_number" is not a string field; only the label and configurable string fields are supported.',
      ],
    ];
  }

  public function testFieldThatIsAlsoEmptiedIsRejectedWithMessage(): void {
    $result = FieldReplacer::problems(
      new Configuration(emptyFields: ['node.person.field_name'], replaceFields: ['node.person.field_name=Kontaktperson']),
      ['node.person.field_name' => ReplacedFieldKind::StringField],
    );

    $this->assertSame(['"node.person.field_name" is in both --empty-fields and --replace-fields.'], $result['errors']);
  }

  public function testNameThatMatchesNothingIsWarnedAboutAndNotAnError(): void {
    $result = FieldReplacer::problems(new Configuration(replaceFields: ['node.person.typo=Kontaktperson']), ['node.person.title' => ReplacedFieldKind::Label]);

    $this->assertSame(['--replace-fields: no field "node.person.typo"; ignored.'], $result['warnings']);
    $this->assertSame([], $result['errors']);
  }

  public function testValueLongerThanTheFieldIsRejectedWithMessage(): void {
    $result = FieldReplacer::problems(
      new Configuration(replaceFields: ['node.person.title=Kontaktperson']),
      ['node.person.title' => ReplacedFieldKind::Label],
      ['node.person.title' => 12],
    );

    $this->assertSame(['--replace-fields: the value for "node.person.title" is longer than the field\'s 12 characters.'], $result['errors']);
  }

  public function testValueAsLongAsTheFieldIsAccepted(): void {
    $result = FieldReplacer::problems(
      new Configuration(replaceFields: ['node.person.title=Kontaktperson']),
      ['node.person.title' => ReplacedFieldKind::Label],
      ['node.person.title' => 13],
    );

    $this->assertSame(['errors' => [], 'warnings' => []], $result);
  }

  public function testValueLengthIsCountedInCharactersNotBytes(): void {
    $result = FieldReplacer::problems(
      new Configuration(replaceFields: ['node.person.title=Kontaktpersonæ']),
      ['node.person.title' => ReplacedFieldKind::Label],
      ['node.person.title' => 14],
    );

    $this->assertSame([], $result['errors']);
  }

  #[DataProvider('supportedFields')]
  public function testSupportedFieldHasNoErrorsOrWarnings(string $fieldKey, ReplacedFieldKind $kind): void {
    $result = FieldReplacer::problems(new Configuration(replaceFields: ["$fieldKey=Kontaktperson"]), [$fieldKey => $kind]);

    $this->assertSame(['errors' => [], 'warnings' => []], $result);
  }

  /**
   * @return array<string, array{fieldKey: string, kind: ReplacedFieldKind}>
   */
  public static function supportedFields(): array {
    return [
      'label' => ['fieldKey' => 'node.person.title', 'kind' => ReplacedFieldKind::Label],
      'configurable string field' => ['fieldKey' => 'node.person.field_name', 'kind' => ReplacedFieldKind::StringField],
    ];
  }

  #[DataProvider('fieldFacts')]
  public function testFieldIsClassifiedByWhatIsKnownAboutIt(bool $isBaseField, bool $isLabel, bool $hasOwnTables, string $fieldType, ReplacedFieldKind|UnsupportedFieldKind $expectedKind): void {
    $this->assertSame($expectedKind, FieldReplacer::kindOf($isBaseField, $isLabel, $hasOwnTables, $fieldType));
  }

  /**
   * @return array<string, array{isBaseField: bool, isLabel: bool, hasOwnTables: bool, fieldType: string, expectedKind: ReplacedFieldKind|UnsupportedFieldKind}>
   */
  public static function fieldFacts(): array {
    return [
      'label' => ['isBaseField' => TRUE, 'isLabel' => TRUE, 'hasOwnTables' => FALSE, 'fieldType' => 'string', 'expectedKind' => ReplacedFieldKind::Label],
      'base field other than the label' => ['isBaseField' => TRUE, 'isLabel' => FALSE, 'hasOwnTables' => FALSE, 'fieldType' => 'entity_reference', 'expectedKind' => UnsupportedFieldKind::OtherBaseField],
      'configurable field without own tables' => ['isBaseField' => FALSE, 'isLabel' => FALSE, 'hasOwnTables' => FALSE, 'fieldType' => 'string', 'expectedKind' => UnsupportedFieldKind::WithoutOwnTables],
      'configurable string field' => ['isBaseField' => FALSE, 'isLabel' => FALSE, 'hasOwnTables' => TRUE, 'fieldType' => 'string', 'expectedKind' => ReplacedFieldKind::StringField],
      'configurable long string field' => ['isBaseField' => FALSE, 'isLabel' => FALSE, 'hasOwnTables' => TRUE, 'fieldType' => 'string_long', 'expectedKind' => ReplacedFieldKind::StringField],
      'configurable field of another type' => ['isBaseField' => FALSE, 'isLabel' => FALSE, 'hasOwnTables' => TRUE, 'fieldType' => 'integer', 'expectedKind' => UnsupportedFieldKind::NotAStringField],
    ];
  }

}
