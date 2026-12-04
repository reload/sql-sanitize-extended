<?php

declare(strict_types=1);

namespace Drupal\sql_sanitize_extended\Stage;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Empties the mail addresses webform email handlers send to.
 *
 * Recipients are people's addresses, and sites often keep webforms out of git
 * (config_ignore), so the database is where developers get them. Only literal
 * addresses go: a token such as [webform_submission:values:email] reaches
 * whoever submits, and _default is webform's default recipient, which
 * webform.settings holds. A handler left without recipients sends nothing and
 * logs that; its body stays.
 */
final class WebformRecipientEmptier implements Stage {

  /**
   * The _options settings map an element's values to recipients.
   */
  private const RECIPIENT_SETTINGS = ['to_mail', 'cc_mail', 'bcc_mail', 'to_options', 'cc_options', 'bcc_options'];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
  ) {
  }

  public function validate(): array {
    return ['errors' => [], 'warnings' => []];
  }

  public function confirmation(): ?string {
    return $this->webformConfigNames() === [] ? NULL : 'Empty the mail addresses webform email handlers send to; tokens and the mails themselves stay.';
  }

  public function run(): void {
    $count = 0;
    foreach ($this->webformConfigNames() as $name) {
      $config = $this->configFactory->getEditable($name);
      $handlers = $config->get('handlers') ?? [];
      $sanitized = self::withoutRecipientAddresses($handlers);
      if ($sanitized !== $handlers) {
        $config->set('handlers', $sanitized)->save(TRUE);
        $count++;
      }
    }
    if ($count > 0) {
      $this->entityTypeManager->getStorage('webform')->resetCache();
    }
    $this->logger->notice('Emptied the recipient addresses of webform email handlers: {count} webforms', ['count' => $count]);
  }

  /**
   * @param array<string, array<string, mixed>> $handlers
   *   A webform's handlers as stored in its configuration.
   *
   * @return array<string, array<string, mixed>>
   */
  public static function withoutRecipientAddresses(array $handlers): array {
    foreach ($handlers as $handlerId => $handler) {
      foreach (self::RECIPIENT_SETTINGS as $setting) {
        if (isset($handler['settings'][$setting])) {
          $handlers[$handlerId]['settings'][$setting] = self::withoutAddresses($handler['settings'][$setting]);
        }
      }
    }
    return $handlers;
  }

  /**
   * Drops the literal addresses from a comma-separated list of recipients, or
   * from the text of each option of an options setting.
   */
  private static function withoutAddresses(mixed $recipients): mixed {
    if (is_array($recipients)) {
      // Stored as value/text pairs; the value is the element's option.
      if (isset($recipients['value'], $recipients['text'])) {
        $recipients['text'] = self::withoutAddresses($recipients['text']);
        return $recipients;
      }
      return array_map(self::withoutAddresses(...), $recipients);
    }
    // Configuration values are untyped; recipients are always text.
    if (!is_string($recipients)) {
      return $recipients;
    }
    $entries = preg_split('/\s*,\s*/', $recipients) ?: [];
    $kept = array_filter($entries, fn (string $entry): bool => !str_contains($entry, '@'));
    // Unchanged when nothing is dropped, so a list of tokens keeps its spacing.
    return count($kept) === count($entries) ? $recipients : implode(',', $kept);
  }

  /**
   * @return list<string>
   */
  private function webformConfigNames(): array {
    return array_values($this->configFactory->listAll('webform.webform.'));
  }

}
