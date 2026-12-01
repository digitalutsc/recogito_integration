<?php

namespace Drupal\Tests\recogito_integration\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the annotate page and what the module attaches to node pages.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class AnnotatePageTest extends RecogitoBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'taxonomy', 'block', 'recogito_integration'];

  /**
   * The permissions of an annotator who may change only their annotations.
   */
  const ANNOTATOR = [
    'access content',
    'recogito view annotations',
    'recogito create annotations',
    'recogito edit own annotations',
    'recogito delete own annotations',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalPlaceBlock('local_tasks_block');
  }

  /**
   * Tests who can open the annotate page of which node.
   */
  public function testAccess(): void {
    $target = $this->createTargetNode();
    $path = 'node/' . $target->id() . '/annotate';

    // Anonymous users never get the page, even with the permissions.
    Role::load(RoleInterface::ANONYMOUS_ID)
      ->grantPermission('recogito view annotations')
      ->grantPermission('recogito create annotations')
      ->save();
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access content', 'recogito view annotations']));
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('node/' . $target->id());
    $this->assertSession()->linkNotExists('Annotate');

    $annotator = $this->drupalCreateUser(self::ANNOTATOR);
    $this->drupalLogin($annotator);
    $this->drupalGet('node/' . $target->id());
    $this->clickLink('Annotate');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->addressEquals($path);
    $this->assertSession()->titleEquals('Target page | Drupal');
    $this->assertSession()->pageTextContains('The quick brown fox');

    // A content type that is not annotatable, or no longer.
    $this->createAnnotatableType('article');
    $article = $this->createTargetNode(['type' => 'article']);
    $this->drupalGet('node/' . $article->id() . '/annotate');
    $this->assertSession()->statusCodeEquals(403);
    $this->setRecogitoSettings([
      'annotatables' => [
        'page' => ['enabled' => FALSE, 'fields' => []],
      ],
    ]);
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);
    $this->setRecogitoSettings();

    // An unpublished node of someone else shows nothing, as on its own page.
    $hidden = $this->createTargetNode([
      'title' => 'Hidden draft',
      'field_text' => 'Secret draft text',
      'status' => 0,
      'uid' => $this->drupalCreateUser()->id(),
    ]);
    $this->drupalGet('node/' . $hidden->id());
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('node/' . $hidden->id() . '/annotate');
    $this->assertSession()->statusCodeEquals(403);
    $this->assertSession()->pageTextNotContains('Secret draft text');

    // An annotator who can see it can annotate it.
    $this->drupalLogin($this->drupalCreateUser(array_merge(self::ANNOTATOR, ['bypass node access'])));
    $this->drupalGet('node/' . $hidden->id() . '/annotate');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Secret draft text');
  }

  /**
   * Tests what node pages attach for users who can view annotations.
   */
  public function testNodePageAttachments(): void {
    $target = $this->createTargetNode();
    $this->setRecogitoSettings([
      'custom_annotations' => TRUE,
      'custom_annotations_elements' => ".content\r\n#article-1",
    ]);

    // Without the view permission, nothing is attached.
    $this->drupalGet('node/' . $target->id());
    $this->assertNull($this->recogitoSettings());
    $this->assertNotContains('recogito_integration/recogito_user', $this->pageLibraries());
    // The annotatable field is marked for the JavaScript regardless.
    $this->assertSession()->elementExists('css', '[annotatable-field-id="field_text"][annotatable-type="field"]');

    $this->drupalLogin($this->drupalCreateUser(self::ANNOTATOR));
    $this->drupalGet('node/' . $target->id());
    $this->assertSame([
      'permissions' => ['view' => TRUE],
      'nodeId' => $target->id(),
      'annotatable_fields' => ['field_text' => 'field_text'],
      'custom_elements' => ['.content', '#article-1'],
    ], $this->recogitoSettings());
    $this->assertContains('recogito_integration/recogito_user', $this->pageLibraries());
    $this->assertNotContains('recogito_integration/recogito_admin', $this->pageLibraries());

    // Custom elements switched off.
    $this->setRecogitoSettings(['custom_annotations' => FALSE]);
    $this->drupalGet('node/' . $target->id());
    $this->assertSame([], $this->recogitoSettings()['custom_elements']);

    // Content types that are not annotatable get nothing.
    $this->createAnnotatableType('article');
    $article = $this->createTargetNode(['type' => 'article']);
    $this->drupalGet('node/' . $article->id());
    $this->assertNull($this->recogitoSettings());
    $this->assertSession()->elementNotExists('css', '[annotatable-field-id]');
    $this->drupalGet('user');
    $this->assertNull($this->recogitoSettings());
  }

  /**
   * Tests what the annotate page attaches for an annotator.
   */
  public function testAnnotatePageAttachments(): void {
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
    $styled = $this->createTag('Styled', 'tags', [
      'field_style' => [
        'styling_choice' => 1,
        'styling_weight' => 0,
        'background_color' => '#ff0000',
        'background_transparency' => 0.5,
        'text_color' => 'red',
        'underline_color' => '#0000ff',
        'underline_stroke' => 2,
        'underline_style' => 'dashed',
      ],
    ]);
    $this->createTag('Plain');
    $this->setRecogitoSettings([
      'default_tag' => [(int) $styled->id()],
      'preview_tag_selector' => TRUE,
      'tag_selector' => TRUE,
      'tag_text_input' => FALSE,
      'create_nonexistent_tag' => FALSE,
    ]);
    $target = $this->createTargetNode();
    $annotator = $this->drupalCreateUser(self::ANNOTATOR);
    $this->drupalLogin($annotator);

    $this->drupalGet('node/' . $target->id() . '/annotate');
    $settings = $this->recogitoSettings();
    $this->assertSame([
      'view' => TRUE,
      'create' => TRUE,
      'edit' => FALSE,
      'delete' => FALSE,
      'edit-own' => TRUE,
      'delete-own' => TRUE,
    ], $settings['permissions']);
    $this->assertEquals([
      'id' => $annotator->id(),
      'displayName' => $annotator->getDisplayName(),
    ], $settings['userData']);
    $this->assertTrue($settings['admin']);
    $this->assertEquals($target->id(), $settings['nodeId']);
    $this->assertSame(['field_text' => 'field_text'], $settings['annotatable_fields']);
    $this->assertSame([], $settings['custom_elements']);
    $tag_options = $settings['tagOptions'];
    $this->assertSame(['Styled'], $tag_options['defaultTags']);
    $this->assertSame(['Plain', 'Styled'], $tag_options['tagList']);
    $this->assertEquals([
      ['name' => 'Plain', 'hasStyle' => 0],
      [
        'name' => 'Styled',
        'hasStyle' => 1,
        'style' => [
          // An invalid color falls back to the default.
          'text_color' => '#000000',
          'background_color' => '#ff0000',
          'underline_style' => 'dashed',
          'underline_stroke' => 2,
          'underline_color' => '#0000ff',
          'background_transparency' => 0.5,
        ],
      ],
    ], $tag_options['tagStyleList']);
    $this->assertTrue((bool) $tag_options['selector']);
    $this->assertFalse((bool) $tag_options['textInput']);
    $this->assertFalse((bool) $tag_options['createNewTag']);
    $this->assertContains('recogito_integration/recogito_admin', $this->pageLibraries());
    $this->assertNotContains('recogito_integration/recogito_user', $this->pageLibraries());

    // Without the style preview, no styles are sent.
    $this->setRecogitoSettings(['preview_tag_selector' => FALSE]);
    $this->drupalGet('node/' . $target->id() . '/annotate');
    $this->assertSame([
      ['name' => 'Plain', 'hasStyle' => 0],
      ['name' => 'Styled', 'hasStyle' => 0],
    ], $this->recogitoSettings()['tagOptions']['tagStyleList']);
  }

  /**
   * Tests the annotate page before a tagging vocabulary is chosen.
   */
  public function testAnnotatePageWithoutVocabulary(): void {
    $this->setRecogitoSettings(['vocabulary_name' => '']);
    $target = $this->createTargetNode();
    $this->drupalLogin($this->drupalCreateUser(self::ANNOTATOR));
    $this->drupalGet('node/' . $target->id() . '/annotate');
    $this->assertSession()->statusCodeEquals(200);
    $tag_options = $this->recogitoSettings()['tagOptions'];
    $this->assertSame([], $tag_options['tagList']);
    $this->assertSame([], $tag_options['tagStyleList']);
    $this->assertSame([], $tag_options['defaultTags']);
  }

}
