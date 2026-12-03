<?php

declare(strict_types=1);

namespace Drupal\Tests\sql_sanitize_extended\Kernel;

use Drupal\sql_sanitize_extended\Stage\WebformRecipientEmptier;
use Drupal\webform\Entity\Webform;

final class WebformRecipientsTest extends SanitizeKernelTestBase {

  protected static $modules = ['system', 'sql_sanitize_extended', 'user', 'field', 'file', 'webform'];

  private const EMPTIED_WEBFORMS = 'Emptied the recipient addresses of webform email handlers: {count} webforms';

  private const HANDLER_MAILING_THE_RECIPIENT = 'handler_mailing_the_recipient';

  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('webform', ['webform']);
    $this->installConfig(['webform']);
  }

  private function createWebformMailingTo(string $id, string $recipient): void {
    $webform = Webform::create(['id' => $id, 'elements' => "name:\n  '#type': textfield\n"]);
    $handler = $this->container->get('plugin.manager.webform.handler')->createInstance('email', [
      'settings' => ['to_mail' => $recipient],
    ]);
    $handler->setHandlerId(self::HANDLER_MAILING_THE_RECIPIENT);
    $webform->addWebformHandler($handler);
    $webform->save();
  }

  public function testRecipientAddressIsEmptiedInSavedConfig(): void {
    $this->createWebformMailingTo('webform_mailing_a_person', 'person@example.com');

    $this->sanitize(stageClasses: [WebformRecipientEmptier::class]);

    $this->assertSame('', $this->config('webform.webform.webform_mailing_a_person')->get('handlers.' . self::HANDLER_MAILING_THE_RECIPIENT . '.settings.to_mail'));
  }

  public function testLoadedWebformSeesTheEmptiedRecipient(): void {
    $this->createWebformMailingTo('webform_mailing_a_person', 'person@example.com');
    // Caches the entity, so the test proves the stage resets the cache.
    Webform::load('webform_mailing_a_person');

    $this->sanitize(stageClasses: [WebformRecipientEmptier::class]);

    $configuration = Webform::load('webform_mailing_a_person')->getHandler(self::HANDLER_MAILING_THE_RECIPIENT)->getConfiguration();
    $this->assertSame('', $configuration['settings']['to_mail']);
  }

  public function testOnlyWebformsWithAnAddressAreSaved(): void {
    $this->createWebformMailingTo('webform_mailing_a_person', 'person@example.com');
    $this->createWebformMailingTo('webform_mailing_the_submitter', '[webform_submission:values:email:raw]');

    $this->sanitize(stageClasses: [WebformRecipientEmptier::class]);

    // Webform's own contact webform also mails only tokens.
    $this->assertSame(1, $this->logger->contextsOf(self::EMPTIED_WEBFORMS)[0]['count']);
  }

}
