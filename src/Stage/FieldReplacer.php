<?php

declare(strict_types=1);

namespace Drupal\sql_sanitize_extended\Stage;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\sql_sanitize_extended\Configuration;
use Drupal\sql_sanitize_extended\SqlContentEntityTypes;
use Psr\Log\LoggerInterface;

/**
 * Sets the configured fields to a fixed text, per bundle, with SQL.
 *
 * For a field the site needs filled, such as a person's name that is the node
 * title or a required field: emptying it would leave content that renders
 * without it or cannot be saved. Supports the entity type's label and
 * configurable string fields, in the data and all revision tables.
 */
final class FieldReplacer implements Stage {

  private const STRING_TYPES = ['string', 'string_long'];

  public function __construct(
    private readonly Connection $connection,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly SqlContentEntityTypes $contentEntityTypes,
    private readonly LoggerInterface $logger,
    private readonly Configuration $configuration,
  ) {
  }

  public function validate(): array {
    return self::problems($this->configuration, $this->fieldKindByFieldKey(), $this->maxLengthByFieldKey());
  }

  public function confirmation(): ?string {
    $replacements = [];
    foreach (array_intersect_key(self::valueByFieldKey($this->configuration), $this->replacedFieldKindByFieldKey()) as $fieldKey => $value) {
      $replacements[] = "$fieldKey with \"$value\"";
    }
    return $replacements === [] ? NULL : 'Replace fields: ' . implode(', ', $replacements) . '.';
  }

  public function run(): void {
    $replacedFieldKindByFieldKey = $this->replacedFieldKindByFieldKey();
    foreach (array_intersect_key(self::valueByFieldKey($this->configuration), $replacedFieldKindByFieldKey) as $fieldKey => $value) {
      [$entityTypeId, $bundle, $fieldName] = explode('.', $fieldKey);
      $mapping = $this->contentEntityTypes->tableMapping($entityTypeId);
      $storageDefinition = $this->entityFieldManager->getFieldStorageDefinitions($entityTypeId)[$fieldName];
      $column = $mapping->getFieldColumnName($storageDefinition, 'value');
      $count = match ($replacedFieldKindByFieldKey[$fieldKey]) {
        ReplacedFieldKind::Label => $this->replaceLabel($entityTypeId, $bundle, $mapping->getAllFieldTableNames($fieldName), $column, $value),
        ReplacedFieldKind::StringField => $this->replaceStringField($bundle, $mapping->getAllFieldTableNames($fieldName), $column, $value),
      };
      $this->logger->notice('Replaced field {field} with "{value}": {count} rows', ['field' => $fieldKey, 'value' => $value, 'count' => $count]);
    }
  }

  /**
   * Splits an entry into its field key and its value.
   *
   * @return array{0: string, 1: string}|null
   *   NULL for an entry that is not `<entity type>.<bundle>.<field>=<value>`.
   */
  public static function parse(string $entry): ?array {
    $parts = explode('=', $entry, 2);
    if (count($parts) !== 2 || count(explode('.', $parts[0])) !== 3 || $parts[1] === '') {
      return NULL;
    }
    return [$parts[0], $parts[1]];
  }

  /**
   * @param array<string, ReplacedFieldKind|UnsupportedFieldKind> $fieldKindByFieldKey
   *   The fields named in `--replace-fields` that exist, keyed
   *   `<entity type>.<bundle>.<field>`.
   * @param array<string, int> $maxLengthByFieldKey
   *   The maximum length in characters of each of those fields that has one.
   *
   * @return array{errors: list<string>, warnings: list<string>}
   */
  public static function problems(Configuration $configuration, array $fieldKindByFieldKey, array $maxLengthByFieldKey = []): array {
    $errors = [];
    $warnings = [];
    foreach ($configuration->replaceFields as $entry) {
      $parsed = self::parse($entry);
      if ($parsed === NULL) {
        $errors[] = "--replace-fields: \"$entry\" must be <entity type>.<bundle>.<field>=<value>.";
        continue;
      }
      [$fieldKey, $value] = $parsed;
      $kind = $fieldKindByFieldKey[$fieldKey] ?? NULL;
      if (in_array($fieldKey, $configuration->emptyFields, TRUE)) {
        $errors[] = "\"$fieldKey\" is in both --empty-fields and --replace-fields.";
      }
      elseif ($kind === NULL) {
        $warnings[] = "--replace-fields: no field \"$fieldKey\"; ignored.";
      }
      elseif ($kind instanceof UnsupportedFieldKind) {
        $errors[] = "--replace-fields: {$kind->error($fieldKey)}";
      }
      elseif (isset($maxLengthByFieldKey[$fieldKey]) && mb_strlen($value) > $maxLengthByFieldKey[$fieldKey]) {
        $errors[] = "--replace-fields: the value for \"$fieldKey\" is longer than the field's {$maxLengthByFieldKey[$fieldKey]} characters.";
      }
    }
    return ['errors' => $errors, 'warnings' => $warnings];
  }

  /**
   * @return array<string, string>
   *   The value of each well-formed entry, keyed by its field key.
   */
  private static function valueByFieldKey(Configuration $configuration): array {
    $valueByFieldKey = [];
    foreach ($configuration->replaceFields as $entry) {
      $parsed = self::parse($entry);
      if ($parsed !== NULL) {
        $valueByFieldKey[$parsed[0]] = $parsed[1];
      }
    }
    return $valueByFieldKey;
  }

  /**
   * Only the fields named in `--replace-fields` that exist in their bundle.
   *
   * @return array<string, FieldDefinitionInterface>
   */
  private function fieldDefinitionByFieldKey(): array {
    $contentEntityTypes = $this->contentEntityTypes->all();
    $fieldMap = $this->entityFieldManager->getFieldMap();
    $fieldDefinitionByFieldKey = [];
    foreach (array_keys(self::valueByFieldKey($this->configuration)) as $fieldKey) {
      [$entityTypeId, $bundle, $fieldName] = explode('.', $fieldKey);
      // getFieldDefinitions() returns base fields even for a misspelled bundle.
      if (isset($contentEntityTypes[$entityTypeId], $fieldMap[$entityTypeId][$fieldName]['bundles'][$bundle])) {
        $fieldDefinitionByFieldKey[$fieldKey] = $this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle)[$fieldName];
      }
    }
    return $fieldDefinitionByFieldKey;
  }

  /**
   * @return array<string, ReplacedFieldKind|UnsupportedFieldKind>
   */
  private function fieldKindByFieldKey(): array {
    $contentEntityTypes = $this->contentEntityTypes->all();
    return array_map(
      fn (FieldDefinitionInterface $fieldDefinition): ReplacedFieldKind|UnsupportedFieldKind => $this->fieldKind($contentEntityTypes[$fieldDefinition->getTargetEntityTypeId()], $fieldDefinition),
      $this->fieldDefinitionByFieldKey(),
    );
  }

  /**
   * @return array<string, ReplacedFieldKind>
   */
  private function replacedFieldKindByFieldKey(): array {
    return array_filter($this->fieldKindByFieldKey(), fn (ReplacedFieldKind|UnsupportedFieldKind $kind): bool => $kind instanceof ReplacedFieldKind);
  }

  /**
   * @return array<string, int>
   */
  private function maxLengthByFieldKey(): array {
    return array_filter(
      array_map(fn (FieldDefinitionInterface $fieldDefinition): mixed => $fieldDefinition->getSetting('max_length'), $this->fieldDefinitionByFieldKey()),
      is_int(...),
    );
  }

  public static function kindOf(bool $isBaseField, bool $isLabel, bool $hasOwnTables, string $fieldType): ReplacedFieldKind|UnsupportedFieldKind {
    return match (TRUE) {
      $isBaseField && $isLabel => ReplacedFieldKind::Label,
      $isBaseField => UnsupportedFieldKind::OtherBaseField,
      !$hasOwnTables => UnsupportedFieldKind::WithoutOwnTables,
      in_array($fieldType, self::STRING_TYPES, TRUE) => ReplacedFieldKind::StringField,
      default => UnsupportedFieldKind::NotAStringField,
    };
  }

  private function fieldKind(ContentEntityTypeInterface $entityType, FieldDefinitionInterface $fieldDefinition): ReplacedFieldKind|UnsupportedFieldKind {
    $storageDefinition = $fieldDefinition->getFieldStorageDefinition();
    return self::kindOf(
      $storageDefinition->isBaseField(),
      $entityType->getKey('label') === $fieldDefinition->getName(),
      !$fieldDefinition->isComputed() && !$storageDefinition->hasCustomStorage() && $this->contentEntityTypes->tableMapping((string) $entityType->id())->requiresDedicatedTableStorage($storageDefinition),
      $fieldDefinition->getType(),
    );
  }

  /**
   * The label's revision tables have no bundle column, so their rows are found
   * by the ids of the bundle's entities.
   *
   * @param array<string> $tables
   */
  private function replaceLabel(string $entityTypeId, string $bundle, array $tables, string $column, string $value): int {
    $entityType = $this->contentEntityTypes->all()[$entityTypeId];
    $idKey = (string) $entityType->getKey('id');
    $bundleKey = $entityType->getKey('bundle');
    $mapping = $this->contentEntityTypes->tableMapping($entityTypeId);
    $bundleTable = $mapping->getDataTable() ?: $mapping->getBaseTable();
    $count = 0;
    foreach ($tables as $table) {
      $update = $this->connection->update($table)->fields([$column => $value]);
      if ($bundleKey && $table === $bundleTable) {
        $update->condition($bundleKey, $bundle);
      }
      elseif ($bundleKey) {
        $update->condition($idKey, $this->connection->select($bundleTable, 'e')->fields('e', [$idKey])->condition($bundleKey, $bundle), 'IN');
      }
      $count += (int) $update->execute();
    }
    return $count;
  }

  /**
   * @param array<string> $tables
   */
  private function replaceStringField(string $bundle, array $tables, string $column, string $value): int {
    $count = 0;
    foreach ($tables as $table) {
      $count += (int) $this->connection->update($table)->fields([$column => $value])->condition('bundle', $bundle)->execute();
    }
    return $count;
  }

}
