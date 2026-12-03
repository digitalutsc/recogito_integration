<?php

namespace Drupal\Tests\recogito_integration\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings form.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class SettingsFormTest extends RecogitoBrowserTestBase {

  /**
   * The settings form path.
   */
  const PATH = 'admin/config/development/recogito_integration';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Start from a site that never saved the settings.
    \Drupal::configFactory()->getEditable('recogito_integration.settings')->delete();
  }

  /**
   * Tests that only site administrators get the form.
   */
  public function testAccess(): void {
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser([
      'access content',
      'recogito create annotations',
      'recogito edit annotations',
    ]));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Tests configuring the module from scratch, as an administrator does.
   */
  public function testConfigure(): void {
    $this->createAnnotatableType('article');
    $tag = $this->createTag('History');
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->fieldExists('page_annotatable');
    $assert->fieldExists('article_annotatable');
    // The annotation content type itself can't be annotated.
    $assert->fieldNotExists('annotation_annotatable');
    // Field and tag choices appear once a type or vocabulary is saved.
    $assert->fieldNotExists('page_annotatable_fields[]');
    $assert->fieldNotExists('default_tag[]');
    $assert->fieldNotExists('create_nonexistent_tag');

    // A vocabulary is required.
    $this->submitForm(['page_annotatable' => TRUE], 'Save configuration');
    $assert->pageTextContains('Annotation Vocabulary Name field is required.');
    \Drupal::configFactory()->reset('recogito_integration.settings');
    $this->assertTrue(\Drupal::config('recogito_integration.settings')->isNew());

    $this->submitForm([
      'page_annotatable' => TRUE,
      'custom_annotations' => TRUE,
      'custom_annotations_elements' => ".content\n#article-1",
      'background_color' => '#ff0000',
      'background_transparency' => '0.5',
      'text_color' => '#00ff00',
      'underline_color' => '#0000ff',
      'underline_stroke' => '1.5',
      'underline_style' => 'dashed',
      'vocabulary_name' => 'tags',
      'tag_text_input' => FALSE,
      'tag_selector' => TRUE,
      'preview_tag_selector' => TRUE,
    ], 'Save configuration');
    $assert->pageTextContains('The configuration options have been saved.');
    $settings = $this->settings();
    $this->assertSame([
      'article' => ['enabled' => FALSE, 'fields' => []],
      'page' => ['enabled' => TRUE, 'fields' => []],
    ], $settings['annotatables']);
    $this->assertTrue($settings['custom_annotations']);
    $elements = preg_split("/\r?\n/", $settings['custom_annotations_elements']);
    $this->assertSame(['.content', '#article-1'], $elements);
    $this->assertSame('#ff0000', $settings['background_color']);
    $this->assertSame(0.5, $settings['background_transparency']);
    $this->assertSame('#00ff00', $settings['text_color']);
    $this->assertSame('#0000ff', $settings['underline_color']);
    $this->assertSame(1.5, $settings['underline_stroke']);
    $this->assertSame('dashed', $settings['underline_style']);
    $this->assertSame('tags', $settings['vocabulary_name']);
    $this->assertFalse($settings['tag_text_input']);
    $this->assertTrue($settings['tag_selector']);
    $this->assertTrue($settings['preview_tag_selector']);
    $this->assertSame([], $settings['default_tag']);
    $this->assertTrue($settings['create_nonexistent_tag']);

    // Now the fields of the enabled type and the tags can be chosen.
    $assert->fieldExists('page_annotatable_fields[]');
    $assert->fieldNotExists('article_annotatable_fields[]');
    $assert->optionExists('page_annotatable_fields[]', 'field_text');
    $assert->optionExists('default_tag[]', 'History');
    $this->submitForm([
      'page_annotatable_fields[]' => ['field_text'],
      'default_tag[]' => [$tag->id()],
      'create_nonexistent_tag' => FALSE,
    ], 'Save configuration');
    $settings = $this->settings();
    $this->assertSame(['field_text' => 'field_text'], $settings['annotatables']['page']['fields']);
    $this->assertEquals([$tag->id() => $tag->id()], $settings['default_tag']);
    $this->assertFalse($settings['create_nonexistent_tag']);
    $elements = preg_split("/\r?\n/", $settings['custom_annotations_elements']);
    $this->assertSame(['.content', '#article-1'], $elements);
    $assert->fieldValueEquals('background_color', '#ff0000');
    $assert->fieldValueEquals('underline_style', 'dashed');
    $assert->checkboxNotChecked('tag_text_input');

    // Disabling a type keeps its field choice for later.
    $this->submitForm(['page_annotatable' => FALSE], 'Save configuration');
    $this->assertSame([
      'enabled' => FALSE,
      'fields' => ['field_text' => 'field_text'],
    ], $this->settings()['annotatables']['page']);
  }

  /**
   * Tests that the vocabulary is locked once its tags are used.
   */
  public function testVocabularyLockedByUsedTags(): void {
    $this->setRecogitoSettings();
    $this->createTagVocabulary('subjects');
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet(self::PATH);
    $this->assertSession()->fieldEnabled('vocabulary_name');
    $this->assertSession()->pageTextNotContains('Tag switching is disabled!');

    $owner = $this->drupalCreateUser();
    $this->storeAnnotation($this->createTargetNode(), $owner, '#t', $this->createTag('Used'));
    $this->drupalGet(self::PATH);
    $this->assertSession()->fieldDisabled('vocabulary_name');
    $this->assertSession()->pageTextContains('Tag switching is disabled!');
  }

  /**
   * Returns the saved settings.
   *
   * @return array
   *   The values under "recogito_integration".
   */
  protected function settings(): array {
    \Drupal::configFactory()->reset('recogito_integration.settings');
    return \Drupal::config('recogito_integration.settings')->get('recogito_integration');
  }

}
