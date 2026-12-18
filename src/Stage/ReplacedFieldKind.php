<?php

declare(strict_types=1);

namespace Drupal\sql_sanitize_extended\Stage;

/**
 * A field that can be replaced, by how its rows are found.
 */
enum ReplacedFieldKind {

  case Label;
  case StringField;

}
