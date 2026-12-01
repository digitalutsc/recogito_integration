<?php

namespace Drupal\Tests\recogito_integration\Functional;

use Drupal\Core\Url;
use Drupal\field\Entity\FieldConfig;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Simple test to ensure that main page loads with module enabled.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class LoadTest extends BrowserTestBase {

  /**
   * Modules to enable.
   *
   * @var array
   */
  protected static $modules = ['recogito_integration'];

  /**
   * The theme to install as the default for testing.
   *
   * Defaults to the install profile's default theme, if it specifies any.
   *
   * @var string
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  // phpcs:ignore -- Do not disable strict config schema checking in tests.
  protected $strictConfigSchema = FALSE;

  /**
   * A user with permission to administer site configuration.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $user;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->user = $this->drupalCreateUser(['administer site configuration']);
    $this->drupalLogin($this->user);
  }

  /**
   * Tests that the home page loads with a 200 response.
   */
  public function testLoad() {
    $this->drupalGet(Url::fromRoute('<front>'));
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Tests the settings page with only this module (and what it requires).
   *
   * The module stores tags as taxonomy terms, so it must bring taxonomy
   * along: the tagging fields and the settings form need it.
   */
  public function testSettingsPage() {
    $this->assertTrue(\Drupal::moduleHandler()->moduleExists('taxonomy'));
    $this->drupalGet(Url::fromRoute('recogito_settings'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('vocabulary_name');
    $field = FieldConfig::loadByName('paragraph', 'annotation_textualbody', 'field_annotation_tag_reference');
    $this->assertNotNull($field);
  }

}
