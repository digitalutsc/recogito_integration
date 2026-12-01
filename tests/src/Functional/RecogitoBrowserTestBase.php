<?php

namespace Drupal\Tests\recogito_integration\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\recogito_integration\Traits\RecogitoIntegrationTestTrait;

/**
 * Base class: an annotatable content type, a tag vocabulary and settings.
 */
abstract class RecogitoBrowserTestBase extends BrowserTestBase {

  use RecogitoIntegrationTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'taxonomy', 'recogito_integration'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->createAnnotatableType();
    $this->createTagVocabulary();
    $this->setRecogitoSettings();
  }

  /**
   * Sends a request with a raw body, as the JavaScript does.
   *
   * @param string $method
   *   The HTTP method.
   * @param string $path
   *   The path, e.g. "/recogito_integration/create".
   * @param string|array|null $body
   *   The body; an array is JSON-encoded.
   * @param array $headers
   *   Request headers; the content type defaults to JSON when there is a
   *   body.
   *
   * @return string
   *   The response body.
   */
  protected function sendRequest(string $method, string $path, $body = NULL, array $headers = []): string {
    if (is_array($body)) {
      $body = json_encode($body);
    }
    if ($body !== NULL) {
      $headers += ['Content-Type' => 'application/json'];
    }
    $server = [];
    foreach ($headers as $name => $value) {
      $key = strtoupper(str_replace('-', '_', $name));
      $server[$key === 'CONTENT_TYPE' ? $key : 'HTTP_' . $key] = $value;
    }
    $this->getSession()->getDriver()->getClient()
      ->request($method, $this->buildUrl($path), [], [], $server, $body);
    return $this->getSession()->getPage()->getContent();
  }

  /**
   * Reads the annotations of a node through the get endpoint.
   *
   * @param int|string $nid
   *   The node ID sent in the nodeId header.
   *
   * @return array|null
   *   The annotations, or NULL if the response was not a list.
   */
  protected function fetchAnnotations($nid): ?array {
    $content = $this->sendRequest('GET', '/recogito_integration/get', NULL, ['nodeId' => (string) $nid]);
    $decoded = json_decode($content, TRUE);
    return is_string($decoded) ? json_decode($decoded, TRUE) : NULL;
  }

  /**
   * Returns this module's drupalSettings on the current page.
   *
   * @return array|null
   *   The settings, or NULL if the page has none.
   */
  protected function recogitoSettings(): ?array {
    return $this->getDrupalSettings()['recogito_integration'] ?? NULL;
  }

  /**
   * Returns the libraries attached to the current page.
   *
   * @return string[]
   *   The library names.
   */
  protected function pageLibraries(): array {
    $libraries = $this->getDrupalSettings()['ajaxPageState']['libraries'] ?? '';
    return explode(',', $libraries);
  }

}
