<?php

declare(strict_types=1);

namespace Drupal\Tests\sql_sanitize_extended\Kernel;

use Drupal\sql_sanitize_extended\Stage\KeyValueEmptier;

final class KeyValuesTest extends SanitizeKernelTestBase {

  protected static $modules = ['system', 'sql_sanitize_extended', 'user'];

  public function testDefaultCollectionIsDeleted(): void {
    $this->container->get('keyvalue')->get('monitoring.users')->set('entry', 'value');

    $this->sanitize(stageClasses: [KeyValueEmptier::class]);

    $this->assertSame([], $this->container->get('keyvalue')->get('monitoring.users')->getAll());
  }

  public function testDefaultStateEntryIsDeleted(): void {
    $this->container->get('state')->set('system.test_mail_collector', 'value');

    $this->sanitize(stageClasses: [KeyValueEmptier::class]);

    $this->assertNull($this->container->get('state')->get('system.test_mail_collector'));
  }

  public function testStateEntryNotInDefaultsIsKept(): void {
    $this->container->get('state')->set('state_entry_not_in_defaults', 'value');

    $this->sanitize(stageClasses: [KeyValueEmptier::class]);

    // State answers from memory; read the store.
    $this->container->get('state')->resetCache();
    $this->assertSame('value', $this->container->get('state')->get('state_entry_not_in_defaults'));
  }

}
