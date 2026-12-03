<?php

declare(strict_types=1);

namespace Drupal\sql_sanitize_extended;

/**
 * What is emptied unless an option says otherwise, grouped by the module that
 * provides it.
 *
 * An entry applies when its table, entity type, key-value collection or state
 * entry exists, not when the module is installed: that also catches what an
 * uninstall left behind.
 */
final class Defaults {

  /**
   * @var array<string, array{tables: list<string>, entityTypes: list<string>, keyValueCollections?: list<string>, stateKeys?: list<string>}>
   */
  public const BY_MODULE = [
    // The test mail collector keeps every mail sent while it is the mail
    // system: recipients, subjects and bodies.
    'system' => ['tables' => ['flood', 'sessions', 'key_value_expire', 'queue', 'batch'], 'entityTypes' => [], 'stateKeys' => ['system.test_mail_collector']],
    'dblog' => ['tables' => ['watchdog'], 'entityTypes' => []],
    'history' => ['tables' => ['history'], 'entityTypes' => []],
    'search' => ['tables' => ['search_index', 'search_dataset', 'search_total'], 'entityTypes' => []],
    'comment' => ['tables' => [], 'entityTypes' => ['comment']],
    'webform' => ['tables' => ['webform_submission_log'], 'entityTypes' => ['webform_submission']],
    'simple_oauth' => ['tables' => [], 'entityTypes' => ['oauth2_token']],
    'queue_unique' => ['tables' => ['queue_unique'], 'entityTypes' => []],
    'purge' => ['tables' => ['purge_queue'], 'entityTypes' => []],
    'honeypot' => ['tables' => ['honeypot_user'], 'entityTypes' => []],
    'captcha' => ['tables' => ['captcha_sessions'], 'entityTypes' => []],
    'poll' => ['tables' => ['poll_vote'], 'entityTypes' => []],
    'redirect_404' => ['tables' => ['redirect_404'], 'entityTypes' => []],
    'forward' => ['tables' => ['forward_log'], 'entityTypes' => []],
    // The user integrity sensor keeps the names, mail addresses and a hash of
    // the password hashes of privileged users in monitoring.users.
    'monitoring' => ['tables' => [], 'entityTypes' => ['monitoring_sensor_result'], 'keyValueCollections' => ['monitoring.users']],
  ];

  /**
   * Caches, and the data of deleted fields that Drupal purges later.
   */
  public const TABLE_PREFIXES = ['cache_', 'old_', 'field_deleted_data_', 'field_deleted_revision_'];

  /**
   * @return list<string>
   */
  public static function tables(): array {
    return array_merge(...array_column(self::BY_MODULE, 'tables'));
  }

  /**
   * @return list<string>
   */
  public static function entityTypes(): array {
    return array_merge(...array_column(self::BY_MODULE, 'entityTypes'));
  }

  /**
   * @return list<string>
   */
  public static function keyValueCollections(): array {
    return array_merge(...array_column(self::BY_MODULE, 'keyValueCollections'));
  }

  /**
   * @return list<string>
   */
  public static function stateKeys(): array {
    return array_merge(...array_column(self::BY_MODULE, 'stateKeys'));
  }

}
