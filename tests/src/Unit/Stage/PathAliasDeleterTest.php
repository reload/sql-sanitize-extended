<?php

declare(strict_types=1);

namespace Drupal\Tests\sql_sanitize_extended\Unit\Stage;

use Drupal\sql_sanitize_extended\Stage\PathAliasDeleter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PathAliasDeleterTest extends TestCase {

  private const BUNDLES_BY_ENTITY_TYPE_WITH_PAGES = [
    'node' => ['existing_bundle'],
    'entity_type_without_pages' => NULL,
  ];

  public function testExistingBundleWithPagesHasNoProblem(): void {
    $this->assertNull(PathAliasDeleter::problem('node.existing_bundle', self::BUNDLES_BY_ENTITY_TYPE_WITH_PAGES));
  }

  #[DataProvider('entriesWithProblems')]
  public function testEntryWithProblemIsReported(string $entry, string $expectedLevel, string $expectedMessage): void {
    $this->assertSame([$expectedLevel, $expectedMessage], PathAliasDeleter::problem($entry, self::BUNDLES_BY_ENTITY_TYPE_WITH_PAGES));
  }

  /**
   * @return array<string, array{entry: string, expectedLevel: string, expectedMessage: string}>
   */
  public static function entriesWithProblems(): array {
    return [
      'entity type only' => [
        'entry' => 'node',
        'expectedLevel' => 'errors',
        'expectedMessage' => '--delete-path-aliases: "node" must be <entity type>.<bundle>.',
      ],
      'three parts' => [
        'entry' => 'node.existing_bundle.title',
        'expectedLevel' => 'errors',
        'expectedMessage' => '--delete-path-aliases: "node.existing_bundle.title" must be <entity type>.<bundle>.',
      ],
      'empty bundle' => [
        'entry' => 'node.',
        'expectedLevel' => 'errors',
        'expectedMessage' => '--delete-path-aliases: "node." must be <entity type>.<bundle>.',
      ],
      'empty entity type' => [
        'entry' => '.existing_bundle',
        'expectedLevel' => 'errors',
        'expectedMessage' => '--delete-path-aliases: ".existing_bundle" must be <entity type>.<bundle>.',
      ],
      'entity type without pages' => [
        'entry' => 'entity_type_without_pages.any_bundle',
        'expectedLevel' => 'errors',
        'expectedMessage' => '--delete-path-aliases: "entity_type_without_pages" has no pages, so its entities have no path aliases.',
      ],
      'unknown entity type' => [
        'entry' => 'typo.existing_bundle',
        'expectedLevel' => 'warnings',
        'expectedMessage' => '--delete-path-aliases: no content entity type "typo"; ignored.',
      ],
      'unknown bundle' => [
        'entry' => 'node.typo',
        'expectedLevel' => 'warnings',
        'expectedMessage' => '--delete-path-aliases: no bundle "node.typo"; ignored.',
      ],
    ];
  }

}
