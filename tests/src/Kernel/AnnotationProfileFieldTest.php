<?php

namespace Drupal\Tests\recogito_integration\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the annotation profile field type, widget and formatter.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class AnnotationProfileFieldTest extends RecogitoKernelTestBase {

  /**
   * A complete custom style.
   */
  const STYLE = [
    'styling_choice' => 1,
    'styling_weight' => 3,
    'background_color' => '#ff0000',
    'background_transparency' => 0.25,
    'text_color' => '#00ff00',
    'underline_color' => '#0000ff',
    'underline_stroke' => 2,
    'underline_style' => 'dotted',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    FieldStorageConfig::create([
      'field_name' => 'field_style',
      'entity_type' => 'taxonomy_term',
      'type' => 'annotation_profile',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_style',
      'entity_type' => 'taxonomy_term',
      'bundle' => 'tags',
    ])->save();
  }

  /**
   * Tests that the field's values are stored and when it counts as empty.
   */
  public function testStorageAndIsEmpty(): void {
    $term = $this->createTag('Styled', 'tags', ['field_style' => self::STYLE]);
    $term = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadUnchanged($term->id());
    $this->assertEquals(self::STYLE, $term->get('field_style')->first()->getValue());

    foreach (['text_color', 'background_color'] as $property) {
      foreach ([NULL, 'none'] as $value) {
        $term->set('field_style', [$property => $value] + self::STYLE);
        $this->assertTrue($term->get('field_style')->isEmpty(), "$property = " . var_export($value, TRUE));
      }
    }
  }

  /**
   * Tests the formatter output.
   */
  public function testFormatter(): void {
    $styled = $this->createTag('Styled', 'tags', ['field_style' => self::STYLE]);
    $unstyled = $this->createTag('Unstyled', 'tags', [
      'field_style' => ['styling_choice' => 0] + self::STYLE,
    ]);

    $build = $styled->get('field_style')->view(['type' => 'annotation_profile_formatter']);
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<strong>Styling Weight:</strong><br>3', $html);
    $this->assertStringContainsString('background-color: #ff0000;', $html);
    $this->assertStringContainsString('<strong>Background Transparency:</strong><br>0.25', $html);
    $this->assertStringContainsString('background-color: #00ff00;', $html);
    $this->assertStringContainsString('background-color: #0000ff;', $html);
    $this->assertStringContainsString('<strong>Underline Stroke:</strong><br>2', $html);
    $this->assertStringContainsString('<strong>Underline Style:</strong><br>dotted', $html);

    // Nothing is shown when the tag has no custom style.
    $build = $unstyled->get('field_style')->view(['type' => 'annotation_profile_formatter']);
    $this->assertSame([], array_filter($build, fn($key) => is_int($key), ARRAY_FILTER_USE_KEY));
  }

  /**
   * Tests the widget's elements and how it maps submitted values.
   */
  public function testWidget(): void {
    $term = $this->createTag('Styled', 'tags', ['field_style' => self::STYLE]);
    $display = \Drupal::service('entity_display.repository')
      ->getFormDisplay('taxonomy_term', 'tags')
      ->setComponent('field_style', ['type' => 'annotation_profile_widget']);
    $widget = $display->getRenderer('field_style');
    $form = [];
    $form_state = new FormState();
    $element = $widget->formElement($term->get('field_style'), 0, [], $form, $form_state);
    $this->assertEquals(1, $element['styling_choice']['#default_value']);
    $this->assertEquals(3, $element['styling_weight']['#default_value']);
    $this->assertSame('#ff0000', $element['custom_style']['background_color']['#default_value']);
    $this->assertSame('dotted', $element['custom_style']['underline_style']['#default_value']);
    $this->assertSame(['!value' => '0'], $element['custom_style']['#states']['visible'][':input[name="field_style[0][styling_choice]"]']);

    $values = $widget->massageFormValues([
      [
        'styling_choice' => '1',
        'styling_weight' => '4',
        'custom_style' => [
          'background_color' => '#111111',
          'background_transparency' => '0.5',
          'text_color' => '#222222',
          'underline_color' => '#333333',
          'underline_stroke' => '1',
          'underline_style' => 'solid',
        ],
      ],
    ], $form, $form_state);
    $term->set('field_style', $values)->save();
    $term = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadUnchanged($term->id());
    $item = $term->get('field_style')->first();
    $this->assertEquals(4, $item->styling_weight);
    $this->assertSame('#111111', $item->background_color);
    $this->assertEquals(0.5, $item->background_transparency);
    $this->assertSame('#222222', $item->text_color);
    $this->assertSame('#333333', $item->underline_color);
    $this->assertEquals(1, $item->underline_stroke);
    $this->assertSame('solid', $item->underline_style);
  }

}
