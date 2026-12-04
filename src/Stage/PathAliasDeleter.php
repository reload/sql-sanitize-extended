<?php

declare(strict_types=1);

namespace Drupal\sql_sanitize_extended\Stage;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\sql_sanitize_extended\BatchDeleter;
use Drupal\sql_sanitize_extended\Configuration;
use Psr\Log\LoggerInterface;

/**
 * Deletes the path aliases of the configured bundles and redirects to them.
 *
 * Pathauto builds aliases from labels such as a person's name, and the
 * redirect module keeps the old aliases as redirect sources. Redirects go as
 * when the redirect module deletes an entity's: to its system path or the
 * entity itself.
 */
final class PathAliasDeleter implements Stage {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
    private readonly RouteProviderInterface $routeProvider,
    private readonly LoggerInterface $logger,
    private readonly Configuration $configuration,
  ) {
  }

  public function validate(): array {
    $problems = ['errors' => [], 'warnings' => []];
    $bundlesByEntityTypeWithPages = $this->bundlesByEntityTypeWithPages();
    foreach ($this->configuration->deletePathAliases as $entry) {
      $problem = self::problem($entry, $bundlesByEntityTypeWithPages);
      if ($problem !== NULL) {
        $problems[$problem[0]][] = $problem[1];
      }
    }
    return $problems;
  }

  public function confirmation(): ?string {
    $entries = $this->entriesToDelete();
    return $entries === [] ? NULL : 'Delete the path aliases of, and the redirects to: ' . implode(', ', $entries) . '.';
  }

  public function run(): void {
    foreach ($this->entriesToDelete() as $entry) {
      [$entityTypeId, $bundle] = explode('.', $entry);
      $storage = $this->entityTypeManager->getStorage($entityTypeId);
      $query = $storage->getQuery()->accessCheck(FALSE);
      $bundleKey = $this->entityTypeManager->getDefinition($entityTypeId)->getKey('bundle');
      if ($bundleKey) {
        $query->condition($bundleKey, $bundle);
      }
      $aliases = 0;
      $redirects = 0;
      foreach (array_chunk($query->execute(), BatchDeleter::BATCH_SIZE) as $ids) {
        $paths = array_values(array_map(fn ($entity): string => '/' . $entity->toUrl()->getInternalPath(), $storage->loadMultiple($ids)));
        $aliases += $this->deleteAll('path_alias', ['path' => $paths]);
        $redirects += $this->deleteAll('redirect', ['redirect_redirect.uri' => [
          ...array_map(fn (string $path): string => "internal:$path", $paths),
          ...array_map(fn (int|string $id): string => "entity:$entityTypeId/$id", $ids),
        ]]);
        $storage->resetCache($ids);
      }
      $this->logger->notice('Deleted the path aliases of, and the redirects to, {bundle}: {aliases} aliases, {redirects} redirects', ['bundle' => $entry, 'aliases' => $aliases, 'redirects' => $redirects]);
    }
  }

  /**
   * Why an entry is not deleted, or NULL if it is.
   *
   * @param array<string, list<string>|null> $bundlesByEntityTypeWithPages
   *   The bundles of each content entity type, or NULL if it has no pages.
   *
   * @return array{0: 'errors'|'warnings', 1: string}|null
   */
  public static function problem(string $entry, array $bundlesByEntityTypeWithPages): ?array {
    $parts = explode('.', $entry);
    if (count($parts) !== 2 || in_array('', $parts, TRUE)) {
      return ['errors', "--delete-path-aliases: \"$entry\" must be <entity type>.<bundle>."];
    }
    [$entityTypeId, $bundle] = $parts;
    return match (TRUE) {
      !array_key_exists($entityTypeId, $bundlesByEntityTypeWithPages) => ['warnings', "--delete-path-aliases: no content entity type \"$entityTypeId\"; ignored."],
      $bundlesByEntityTypeWithPages[$entityTypeId] === NULL => ['errors', "--delete-path-aliases: \"$entityTypeId\" has no pages, so its entities have no path aliases."],
      !in_array($bundle, $bundlesByEntityTypeWithPages[$entityTypeId], TRUE) => ['warnings', "--delete-path-aliases: no bundle \"$entry\"; ignored."],
      default => NULL,
    };
  }

  /**
   * @return list<string>
   */
  private function entriesToDelete(): array {
    $bundlesByEntityTypeWithPages = $this->bundlesByEntityTypeWithPages();
    return array_values(array_filter($this->configuration->deletePathAliases, fn (string $entry): bool => self::problem($entry, $bundlesByEntityTypeWithPages) === NULL));
  }

  /**
   * @return array<string, list<string>|null>
   */
  private function bundlesByEntityTypeWithPages(): array {
    $bundlesByEntityTypeWithPages = [];
    foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $entityType) {
      if ($entityType instanceof ContentEntityTypeInterface) {
        // toUrl() needs the route, and a module can declare the link template
        // without it.
        $hasPages = $entityType->hasLinkTemplate('canonical') && $this->routeProvider->getRoutesByNames(["entity.$entityTypeId.canonical"]) !== [];
        $bundlesByEntityTypeWithPages[$entityTypeId] = $hasPages ? array_map('strval', array_keys($this->bundleInfo->getBundleInfo($entityTypeId))) : NULL;
      }
    }
    return $bundlesByEntityTypeWithPages;
  }

  /**
   * @param array<string, mixed> $properties
   */
  private function deleteAll(string $entityTypeId, array $properties): int {
    if (!$this->entityTypeManager->hasDefinition($entityTypeId)) {
      return 0;
    }
    $storage = $this->entityTypeManager->getStorage($entityTypeId);
    $entities = $storage->loadByProperties($properties);
    $storage->delete($entities);
    return count($entities);
  }

}
