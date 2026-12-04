<?php

declare(strict_types=1);

namespace Drupal\sql_sanitize_extended\Stage;

/**
 * Why a field cannot be replaced.
 */
enum UnsupportedFieldKind {

  case OtherBaseField;
  case NotAStringField;
  case WithoutOwnTables;

  public function error(string $fieldKey): string {
    return match ($this) {
      self::OtherBaseField => "\"$fieldKey\" is a base field other than the label; only the label and configurable string fields are supported.",
      self::NotAStringField => "\"$fieldKey\" is not a string field; only the label and configurable string fields are supported.",
      self::WithoutOwnTables => "\"$fieldKey\" is computed or has custom storage, so it has no tables of its own to replace values in.",
    };
  }

}
