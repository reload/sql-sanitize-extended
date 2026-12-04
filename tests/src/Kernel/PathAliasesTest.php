<?php

declare(strict_types=1);

namespace Drupal\Tests\sql_sanitize_extended\Kernel;

use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\redirect\Entity\Redirect;
use Drupal\sql_sanitize_extended\Configuration;
use Drupal\sql_sanitize_extended\Stage\PathAliasDeleter;
use PHPUnit\Framework\Attributes\DataProvider;

final class PathAliasesTest extends SanitizeKernelTestBase {

  protected static $modules = ['system', 'sql_sanitize_extended', 'user', 'field', 'text', 'filter', 'node', 'path_alias', 'link', 'views', 'redirect'];

  private const CONFIGURATION = ['node.bundle_losing_aliases'];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('redirect');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node']);
    foreach (['bundle_losing_aliases', 'bundle_keeping_aliases'] as $bundle) {
      NodeType::create(['type' => $bundle, 'name' => $bundle])->save();
    }
  }

  private function createNode(string $bundle): NodeInterface {
    $node = Node::create(['type' => $bundle, 'title' => 'Real Name', 'uid' => self::ADMINISTRATOR_UID]);
    $node->save();
    return $node;
  }

  private function createAlias(string $path): PathAlias {
    $alias = PathAlias::create(['path' => $path, 'alias' => '/kontakt/real-name-' . substr(md5($path), 0, 6)]);
    $alias->save();
    return $alias;
  }

  private function createRedirectTo(string $uri): void {
    Redirect::create(['redirect_source' => 'old-' . substr(md5($uri), 0, 6), 'redirect_redirect' => $uri, 'status_code' => 301])->save();
  }

  public function testAliasOfConfiguredBundleIsDeletedWithItsRevisions(): void {
    $node = $this->createNode('bundle_losing_aliases');
    $this->createAlias('/node/' . $node->id());

    $this->sanitize(new Configuration(deletePathAliases: self::CONFIGURATION), [PathAliasDeleter::class]);

    $this->assertSame([0, 0], [
      $this->rowCount('path_alias', ['path' => '/node/' . $node->id()]),
      $this->rowCount('path_alias_revision', ['path' => '/node/' . $node->id()]),
    ]);
  }

  public function testLoadedAliasIsGoneAfterwards(): void {
    $alias = $this->createAlias('/node/' . $this->createNode('bundle_losing_aliases')->id());
    // Caches the entity, so the test proves the stage deletes through the
    // entity API, which clears that cache.
    PathAlias::load($alias->id());

    $this->sanitize(new Configuration(deletePathAliases: self::CONFIGURATION), [PathAliasDeleter::class]);

    $this->assertNull(PathAlias::load($alias->id()));
  }

  public function testEntryNextToInvalidOnesIsDeleted(): void {
    $node = $this->createNode('bundle_losing_aliases');
    $this->createAlias('/node/' . $node->id());

    $this->sanitize(new Configuration(deletePathAliases: ['typo.bundle', 'node.typo', 'path_alias.path_alias', ...self::CONFIGURATION]), [PathAliasDeleter::class]);

    $this->assertSame(0, $this->rowCount('path_alias', ['path' => '/node/' . $node->id()]));
  }

  public function testEntityTypeWithoutPagesIsReported(): void {
    $stage = new PathAliasDeleter(
      $this->container->get('entity_type.manager'),
      $this->container->get('entity_type.bundle.info'),
      $this->container->get('router.route_provider'),
      $this->logger,
      new Configuration(deletePathAliases: ['path_alias.path_alias']),
    );

    $this->assertSame(['--delete-path-aliases: "path_alias" has no pages, so its entities have no path aliases.'], $stage->validate()['errors']);
  }

  #[DataProvider('redirectForms')]
  public function testRedirectToConfiguredBundleIsDeleted(string $uriPattern): void {
    $uri = sprintf($uriPattern, $this->createNode('bundle_losing_aliases')->id());
    $this->createRedirectTo($uri);

    $this->sanitize(new Configuration(deletePathAliases: self::CONFIGURATION), [PathAliasDeleter::class]);

    $this->assertSame(0, $this->rowCount('redirect', ['redirect_redirect__uri' => $uri]));
  }

  /**
   * @return array<string, array{uriPattern: string}>
   */
  public static function redirectForms(): array {
    return [
      'to the system path' => ['uriPattern' => 'internal:/node/%d'],
      'to the entity' => ['uriPattern' => 'entity:node/%d'],
    ];
  }

  public function testAliasesAndRedirectsOfOtherBundleAreKept(): void {
    $losing = $this->createNode('bundle_losing_aliases');
    $this->createAlias('/node/' . $losing->id());
    $this->createRedirectTo('internal:/node/' . $losing->id());
    $keeping = $this->createNode('bundle_keeping_aliases');
    $this->createAlias('/node/' . $keeping->id());
    $this->createRedirectTo('internal:/node/' . $keeping->id());
    $this->createRedirectTo('entity:node/' . $keeping->id());

    $this->sanitize(new Configuration(deletePathAliases: self::CONFIGURATION), [PathAliasDeleter::class]);

    $this->assertSame([1, 1, 1, 1], [
      $this->rowCount('path_alias', ['path' => '/node/' . $keeping->id()]),
      $this->rowCount('path_alias_revision', ['path' => '/node/' . $keeping->id()]),
      $this->rowCount('redirect', ['redirect_redirect__uri' => 'internal:/node/' . $keeping->id()]),
      $this->rowCount('redirect', ['redirect_redirect__uri' => 'entity:node/' . $keeping->id()]),
    ]);
  }

  public function testAliasOfEntityTypeWithoutBundlesIsDeleted(): void {
    $person = $this->createUser('personWithAlias');
    $this->createAlias('/user/' . $person->id());

    $this->sanitize(new Configuration(deletePathAliases: ['user.user']), [PathAliasDeleter::class]);

    $this->assertSame(0, $this->rowCount('path_alias', ['path' => '/user/' . $person->id()]));
  }

}
