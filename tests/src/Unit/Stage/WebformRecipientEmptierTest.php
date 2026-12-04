<?php

declare(strict_types=1);

namespace Drupal\Tests\sql_sanitize_extended\Unit\Stage;

use Drupal\sql_sanitize_extended\Stage\WebformRecipientEmptier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebformRecipientEmptierTest extends TestCase {

  /**
   * @param array<string, mixed> $settings
   * @param array<string, mixed> $expectedSettings
   */
  #[DataProvider('recipientSettings')]
  public function testLiteralAddressesAreDroppedAndTheRestKept(array $settings, array $expectedSettings): void {
    $handlers = ['handler_of_any_type' => ['settings' => $settings]];

    $this->assertSame($expectedSettings, WebformRecipientEmptier::withoutRecipientAddresses($handlers)['handler_of_any_type']['settings']);
  }

  /**
   * @return array<string, array<string, array<string, mixed>>>
   */
  public static function recipientSettings(): array {
    return [
      'address is emptied' => [
        'settings' => ['to_mail' => 'person@example.com'],
        'expectedSettings' => ['to_mail' => ''],
      ],
      'cc address is emptied' => [
        'settings' => ['cc_mail' => 'person@example.com'],
        'expectedSettings' => ['cc_mail' => ''],
      ],
      'bcc address is emptied' => [
        'settings' => ['bcc_mail' => 'person@example.com'],
        'expectedSettings' => ['bcc_mail' => ''],
      ],
      'address with a display name is emptied' => [
        'settings' => ['to_mail' => 'A Person <person@example.com>'],
        'expectedSettings' => ['to_mail' => ''],
      ],
      'token for the submitter is kept' => [
        'settings' => ['to_mail' => '[webform_submission:values:email:raw]'],
        'expectedSettings' => ['to_mail' => '[webform_submission:values:email:raw]'],
      ],
      'webform default recipient is kept' => [
        'settings' => ['to_mail' => '_default'],
        'expectedSettings' => ['to_mail' => '_default'],
      ],
      'token is kept and address dropped from one list' => [
        'settings' => ['to_mail' => '[webform_submission:values:email:raw], person@example.com'],
        'expectedSettings' => ['to_mail' => '[webform_submission:values:email:raw]'],
      ],
      'tokens around a dropped address are joined without spaces' => [
        'settings' => ['to_mail' => '[webform_submission:values:email:raw], person@example.com, [site:mail]'],
        'expectedSettings' => ['to_mail' => '[webform_submission:values:email:raw],[site:mail]'],
      ],
      'list of only addresses is emptied' => [
        'settings' => ['to_mail' => 'person@example.com, other.person@example.com'],
        'expectedSettings' => ['to_mail' => ''],
      ],
      'list of tokens keeps its spacing' => [
        'settings' => ['to_mail' => '[webform_submission:values:email:raw], [webform_submission:values:cc:raw]'],
        'expectedSettings' => ['to_mail' => '[webform_submission:values:email:raw], [webform_submission:values:cc:raw]'],
      ],
      'addresses mapped to option values are emptied' => [
        'settings' => ['to_options' => [
          ['value' => 'option_mailing_a_person', 'text' => 'person@example.com'],
          ['value' => 'option_mailing_the_site', 'text' => '[site:mail]'],
        ]],
        'expectedSettings' => ['to_options' => [
          ['value' => 'option_mailing_a_person', 'text' => ''],
          ['value' => 'option_mailing_the_site', 'text' => '[site:mail]'],
        ]],
      ],
      'address is dropped from a list mapped to an option value' => [
        'settings' => ['to_options' => [['value' => 'option_mailing_the_site_and_a_person', 'text' => '[site:mail], person@example.com']]],
        'expectedSettings' => ['to_options' => [['value' => 'option_mailing_the_site_and_a_person', 'text' => '[site:mail]']]],
      ],
      'option value that looks like an address is kept' => [
        'settings' => ['to_options' => [['value' => 'option@example.com', 'text' => '[site:mail]']]],
        'expectedSettings' => ['to_options' => [['value' => 'option@example.com', 'text' => '[site:mail]']]],
      ],
      'addresses mapped to cc options are emptied' => [
        'settings' => ['cc_options' => [['value' => 'option_mailing_a_person', 'text' => 'person@example.com']]],
        'expectedSettings' => ['cc_options' => [['value' => 'option_mailing_a_person', 'text' => '']]],
      ],
      'addresses mapped to bcc options are emptied' => [
        'settings' => ['bcc_options' => [['value' => 'option_mailing_a_person', 'text' => 'person@example.com']]],
        'expectedSettings' => ['bcc_options' => [['value' => 'option_mailing_a_person', 'text' => '']]],
      ],
      'addresses in an options map without pairs are emptied' => [
        'settings' => ['to_options' => ['option_mailing_a_person' => 'person@example.com']],
        'expectedSettings' => ['to_options' => ['option_mailing_a_person' => '']],
      ],
      'sender, reply-to and body are kept' => [
        'settings' => ['from_mail' => 'site@example.com', 'reply_to' => 'site@example.com', 'body' => 'Write to person@example.com'],
        'expectedSettings' => ['from_mail' => 'site@example.com', 'reply_to' => 'site@example.com', 'body' => 'Write to person@example.com'],
      ],
    ];
  }

}
