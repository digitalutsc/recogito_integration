<?php

namespace Drupal\Tests\recogito_integration\Kernel;

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the post update that fixes the types of existing settings.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class SettingsSchemaUpdateTest extends KernelTestBase {

  use SchemaCheckTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'recogito_integration'];

  /**
   * {@inheritdoc}
   *
   * The test stores settings that don't match the schema, as old sites do.
   */
  // phpcs:ignore DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
  protected $strictConfigSchema = FALSE;

  /**
   * Settings saved by the settings form before the schema are valid after.
   */
  public function testSettingsSavedByTheOldForm(): void {
    $name = 'recogito_integration.settings';
    // What the settings form stored: checkboxes as integers, numbers and
    // term IDs as strings.
    $this->config($name)->setData([
      'recogito_integration' => [
        'annotatables' => [
          'page' => [
            'enabled' => 1,
            'fields' => ['field_text' => 'field_text'],
          ],
          'article' => [
            'enabled' => 0,
            'fields' => [],
          ],
        ],
        'custom_annotations' => 1,
        'custom_annotations_elements' => ".content\r\n#article-1",
        'background_color' => '#ff0000',
        'background_transparency' => '0.5',
        'text_color' => '#000000',
        'underline_color' => '#0000ff',
        'underline_stroke' => '1.5',
        'underline_style' => 'solid',
        'vocabulary_name' => 'tags',
        'tag_text_input' => 1,
        'tag_selector' => 0,
        'preview_tag_selector' => 0,
        'default_tag' => ['5' => '5', '12' => '12'],
        'create_nonexistent_tag' => 1,
      ],
    ])->save(TRUE);
    $typed = \Drupal::service('config.typed');
    $this->assertIsArray($this->checkConfigSchema($typed, $name, $this->config($name)->getRawData()));

    \Drupal::moduleHandler()->loadInclude('recogito_integration', 'php', 'recogito_integration.post_update');
    recogito_integration_post_update_settings_schema_types();

    $settings = $this->config($name)->getRawData()['recogito_integration'];
    $this->assertTrue($this->checkConfigSchema($typed, $name, $this->config($name)->getRawData()));
    $this->assertSame([
      'page' => [
        'enabled' => TRUE,
        'fields' => ['field_text' => 'field_text'],
      ],
      'article' => [
        'enabled' => FALSE,
        'fields' => [],
      ],
    ], $settings['annotatables']);
    $this->assertTrue($settings['custom_annotations']);
    $this->assertSame(".content\r\n#article-1", $settings['custom_annotations_elements']);
    $this->assertSame(0.5, $settings['background_transparency']);
    $this->assertSame(1.5, $settings['underline_stroke']);
    $this->assertSame('#ff0000', $settings['background_color']);
    $this->assertSame('solid', $settings['underline_style']);
    $this->assertSame('tags', $settings['vocabulary_name']);
    $this->assertTrue($settings['tag_text_input']);
    $this->assertFalse($settings['tag_selector']);
    $this->assertFalse($settings['preview_tag_selector']);
    $this->assertSame([5 => 5, 12 => 12], $settings['default_tag']);
    $this->assertTrue($settings['create_nonexistent_tag']);
  }

  /**
   * Settings that earlier versions stored and nothing reads are removed.
   */
  public function testLegacySettingsRemoved(): void {
    $name = 'recogito_integration.settings';
    // As on a production site that used the 1.x settings form.
    $this->config($name)->setData([
      'recogito_integration' => [
        'custom_annotations' => TRUE,
        'background_color' => '#ffffff',
        'underline_stroke' => 3.0,
        'initialsetup' => TRUE,
        'custom_dom' => 0,
        'attach_attribute_name' => '',
        'content-type-to-annotated' => NULL,
        'default_term' => 'Footnote',
        'fields_to_annotate' => NULL,
        'text_colour' => '#000000',
        'background' => '#ffffff',
        'underline_thickness' => '3.0',
        'underline_colour' => '#5177c2',
      ],
    ])->save(TRUE);
    $typed = \Drupal::service('config.typed');
    $this->assertIsArray($this->checkConfigSchema($typed, $name, $this->config($name)->getRawData()));

    \Drupal::moduleHandler()->loadInclude('recogito_integration', 'php', 'recogito_integration.post_update');
    recogito_integration_post_update_remove_legacy_settings();

    $this->assertTrue($this->checkConfigSchema($typed, $name, $this->config($name)->getRawData()));
    $this->assertSame([
      'custom_annotations' => TRUE,
      'background_color' => '#ffffff',
      'underline_stroke' => 3.0,
    ], $this->config($name)->getRawData()['recogito_integration']);

    // Nothing to do on a site that never saved the settings.
    $this->config($name)->delete();
    recogito_integration_post_update_remove_legacy_settings();
    $this->assertTrue($this->config($name)->isNew());
  }

  /**
   * The update does nothing on a site that never saved the settings.
   */
  public function testNoSettings(): void {
    \Drupal::moduleHandler()->loadInclude('recogito_integration', 'php', 'recogito_integration.post_update');
    recogito_integration_post_update_settings_schema_types();
    $this->assertTrue($this->config('recogito_integration.settings')->isNew());
  }

}
