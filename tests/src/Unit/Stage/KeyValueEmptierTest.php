<?php

declare(strict_types=1);

namespace Drupal\Tests\sql_sanitize_extended\Unit\Stage;

use Drupal\sql_sanitize_extended\Stage\KeyValueEmptier;
use PHPUnit\Framework\TestCase;

final class KeyValueEmptierTest extends TestCase {

  public function testOnlyNamesThatHoldDataArePresent(): void {
    $this->assertSame(['collection_with_data'], KeyValueEmptier::present(['collection_with_data' => TRUE, 'collection_without_data' => FALSE]));
  }

  public function testPromptNamesCollectionsThenStateEntries(): void {
    $this->assertSame(
      'Delete key-value collections: monitoring.users. Delete state entries: system.test_mail_collector.',
      KeyValueEmptier::describe(['monitoring.users'], ['system.test_mail_collector']),
    );
  }

  public function testPromptLeavesOutKindWithNothingToDelete(): void {
    $this->assertSame('Delete state entries: system.test_mail_collector.', KeyValueEmptier::describe([], ['system.test_mail_collector']));
  }

  public function testPromptHasNoLineWhenNothingExists(): void {
    $this->assertNull(KeyValueEmptier::describe([], []));
  }

}
