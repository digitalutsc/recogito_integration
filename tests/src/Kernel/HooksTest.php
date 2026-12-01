<?php

namespace Drupal\Tests\recogito_integration\Kernel;

use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\views\ResultRow;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the module's entity, preprocess and uninstall hooks.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class HooksTest extends RecogitoKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setUpCurrentUser([], [
      'access content',
      'recogito view annotations',
      'recogito create annotations',
    ]);
  }

  /**
   * Tests that deleting a node deletes its annotations and their bodies.
   */
  public function testDeleteAnnotatedNode(): void {
    $target = $this->createTargetNode();
    $other = $this->createTargetNode();
    $uid = \Drupal::currentUser()->id();
    $this->postAnnotation($this->textAnnotationData($target->id(), $uid, '#a'));
    $this->postAnnotation($this->imageAnnotationData($target->id(), $uid, '#b'));
    $this->postAnnotation($this->textAnnotationData($other->id(), $uid, '#c'));
    $this->assertCount(3, $this->loadAnnotationNodes());
    $this->assertCount(5, $this->loadTextualBodies());

    $target->delete();
    $annotations = $this->loadAnnotationNodes();
    $this->assertCount(1, $annotations);
    $this->assertSame('#c', reset($annotations)->get('field_annotation_id')->value);
    $this->assertCount(2, $this->loadTextualBodies());

    // Deleting an annotation node directly deletes its bodies.
    reset($annotations)->delete();
    $this->assertSame([], $this->loadTextualBodies());
    $this->assertNotNull(\Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($other->id()));
  }

  /**
   * Tests that deleting a tag removes it from the annotations.
   */
  public function testDeleteTag(): void {
    $target = $this->createTargetNode();
    $uid = \Drupal::currentUser()->id();
    $this->postAnnotation($this->textAnnotationData($target->id(), $uid));
    $this->assertCount(2, $this->loadTextualBodies());
    $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')
      ->loadByProperties(['name' => 'history']);
    $tag = reset($terms);

    // A term of another vocabulary is not touched.
    $this->createTagVocabulary('other');
    $this->createTag('Unrelated', 'other')->delete();
    $this->assertCount(2, $this->loadTextualBodies());

    $tag->delete();
    $bodies = $this->loadTextualBodies();
    $this->assertCount(1, $bodies);
    $this->assertSame('commenting', reset($bodies)->get('field_annotation_purpose')->value);
    $this->assertCount(1, $this->loadAnnotationNodes());
  }

  /**
   * Tests the attributes that mark annotatable fields.
   */
  public function testPreprocessField(): void {
    $variables = [
      'element' => ['#bundle' => 'page', '#field_name' => 'field_text'],
      'attributes' => [],
    ];
    recogito_integration_preprocess_field($variables);
    $this->assertSame([
      'annotatable-field-id' => 'field_text',
      'annotatable-type' => 'field',
    ], $variables['attributes']);

    // Another field, a bundle that isn't configured, or a disabled one.
    $cases = [
      ['#bundle' => 'page', '#field_name' => 'title'],
      ['#bundle' => 'article', '#field_name' => 'field_text'],
    ];
    foreach ($cases as $element) {
      $variables = ['element' => $element, 'attributes' => []];
      recogito_integration_preprocess_field($variables);
      $this->assertSame([], $variables['attributes']);
    }
    $this->setRecogitoSettings([
      'annotatables' => [
        'page' => ['enabled' => FALSE, 'fields' => ['field_text' => 'field_text']],
      ],
    ]);
    $variables = [
      'element' => ['#bundle' => 'page', '#field_name' => 'field_text'],
      'attributes' => [],
    ];
    recogito_integration_preprocess_field($variables);
    $this->assertSame([], $variables['attributes']);
  }

  /**
   * Tests the wrapper that marks annotatable fields in views.
   */
  public function testPreprocessViewsViewField(): void {
    $target = $this->createTargetNode();
    $field = new \stdClass();
    $field->field = 'field_text';
    $variables = [
      'field' => $field,
      'row' => new ResultRow(['_entity' => $target]),
      'output' => 'Some text',
    ];
    recogito_integration_preprocess_views_view_field($variables);
    $this->assertSame([
      '#prefix' => '<div annotatable-field-id="field_text" annotatable-type="view_field">',
      '#suffix' => '</div>',
      '#markup' => 'Some text',
    ], $variables['output']);

    // A field that is not annotated, and a row that is not a node.
    $field->field = 'title';
    $variables['output'] = 'Title';
    recogito_integration_preprocess_views_view_field($variables);
    $this->assertSame('Title', $variables['output']);
    $variables = [
      'field' => $field,
      'row' => new ResultRow(['_entity' => \Drupal::currentUser()->getAccount()]),
      'output' => 'User',
    ];
    recogito_integration_preprocess_views_view_field($variables);
    $this->assertSame('User', $variables['output']);
  }

  /**
   * Tests that uninstalling deletes the annotations and their structure.
   */
  public function testUninstall(): void {
    $target = $this->createTargetNode();
    $uid = \Drupal::currentUser()->id();
    $this->postAnnotation($this->textAnnotationData($target->id(), $uid));
    $this->assertNotNull(NodeType::load('annotation'));
    $this->assertNotNull(ParagraphsType::load('annotation_textualbody'));

    $this->container->get('module_installer')->uninstall(['recogito_integration']);

    $this->assertNull(NodeType::load('annotation'));
    $this->assertNull(ParagraphsType::load('annotation_textualbody'));
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $this->assertSame([], $storage->getQuery()->accessCheck(FALSE)->condition('type', 'annotation')->execute());
    $this->assertNotNull($storage->loadUnchanged($target->id()));
  }

}
