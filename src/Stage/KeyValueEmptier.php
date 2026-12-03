<?php

declare(strict_types=1);

namespace Drupal\sql_sanitize_extended\Stage;

use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\State\StateInterface;
use Drupal\sql_sanitize_extended\Defaults;
use Psr\Log\LoggerInterface;

/**
 * Deletes the key-value collections and state entries that hold personal data.
 *
 * key_value also holds what Drupal needs to run, so only named collections and
 * entries go, never the table. They are read and deleted through the APIs, so
 * a site that stores key-value data elsewhere is covered too.
 */
final class KeyValueEmptier implements Stage {

  public function __construct(
    private readonly KeyValueFactoryInterface $keyValueFactory,
    private readonly StateInterface $state,
    private readonly LoggerInterface $logger,
  ) {
  }

  public function validate(): array {
    return ['errors' => [], 'warnings' => []];
  }

  public function confirmation(): ?string {
    return self::describe($this->existingCollections(), $this->existingStateKeys());
  }

  public function run(): void {
    $collections = $this->existingCollections();
    foreach ($collections as $collection) {
      $this->keyValueFactory->get($collection)->deleteAll();
    }
    $stateKeys = $this->existingStateKeys();
    $this->state->deleteMultiple($stateKeys);
    $this->logger->notice('Deleted key-value collections: {collections}', ['collections' => implode(', ', $collections) ?: 'none']);
    $this->logger->notice('Deleted state entries: {keys}', ['keys' => implode(', ', $stateKeys) ?: 'none']);
  }

  /**
   * The prompt line, or NULL when none of the defaults exists.
   *
   * @param list<string> $collections
   * @param list<string> $stateKeys
   */
  public static function describe(array $collections, array $stateKeys): ?string {
    $lines = [];
    if ($collections !== []) {
      $lines[] = 'Delete key-value collections: ' . implode(', ', $collections) . '.';
    }
    if ($stateKeys !== []) {
      $lines[] = 'Delete state entries: ' . implode(', ', $stateKeys) . '.';
    }
    return $lines === [] ? NULL : implode(' ', $lines);
  }

  /**
   * The names whose collection or entry holds data, in the given order.
   *
   * @param array<string, bool> $holdsDataByName
   *
   * @return list<string>
   */
  public static function present(array $holdsDataByName): array {
    return array_keys(array_filter($holdsDataByName));
  }

  /**
   * @return list<string>
   */
  private function existingCollections(): array {
    $collections = Defaults::keyValueCollections();
    return self::present(array_combine($collections, array_map(fn (string $collection): bool => $this->keyValueFactory->get($collection)->getAll() !== [], $collections)));
  }

  /**
   * @return list<string>
   */
  private function existingStateKeys(): array {
    $keys = Defaults::stateKeys();
    return self::present(array_combine($keys, array_map(fn (string $key): bool => $this->state->get($key) !== NULL, $keys)));
  }

}
