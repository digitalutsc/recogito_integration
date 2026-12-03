<?php

namespace Drupal\Tests\recogito_integration\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\taxonomy\Entity\Vocabulary;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the annotation storage controller that the JavaScript calls.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class AnnotationStorageTest extends RecogitoKernelTestBase {

  /**
   * All annotation permissions except editing and deleting.
   */
  const ANNOTATOR = [
    'access content',
    'recogito view annotations',
    'recogito create annotations',
  ];

  /**
   * Tests creating a text annotation with a comment and a new tag.
   */
  public function testCreateTextAnnotation(): void {
    $target = $this->createTargetNode();
    $user = $this->setUpCurrentUser([], self::ANNOTATOR);

    $response = $this->postAnnotation($this->textAnnotationData($target->id(), $user->id()));
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('"Annotation created successfully."', $response->getContent());

    $annotations = $this->loadAnnotationNodes();
    $this->assertCount(1, $annotations);
    $annotation = reset($annotations);
    $this->assertSame('#a1b2c3', $annotation->getTitle());
    $this->assertSame('#a1b2c3', $annotation->get('field_annotation_id')->value);
    $this->assertSame('Text', $annotation->get('field_annotation_type')->value);
    $this->assertSame('field_text', $annotation->get('field_annotation_target_field')->value);
    $this->assertEquals($target->id(), $annotation->get('field_annotation_node_reference')->target_id);
    $this->assertEquals(4, $annotation->get('field_text_annotation_start')->value);
    $this->assertEquals(15, $annotation->get('field_text_annotation_end')->value);
    // The quote is stored as sent (URI-encoded); the JavaScript decodes it.
    $this->assertSame('quick%20brown', $annotation->get('field_text_annotation_exact')->value);
    $this->assertEquals($user->id(), $annotation->getOwnerId());
    $this->assertTrue($annotation->isPublished());

    $bodies = $annotation->get('field_annotation_textualbody')->referencedEntities();
    $this->assertCount(2, $bodies);
    $this->assertSame('commenting', $bodies[0]->get('field_annotation_purpose')->value);
    $this->assertSame('A comment & more', $bodies[0]->get('field_annotation_comment')->value);
    $this->assertEquals($user->id(), $bodies[0]->get('field_annotation_creator')->target_id);
    $this->assertSame('2024-05-01T10:00:00.000Z', $bodies[0]->get('field_annotation_date_created')->value);
    // Without "modified", the creation date is used.
    $this->assertSame('2024-05-01T10:00:00.000Z', $bodies[0]->get('field_annotation_last_modified')->value);
    $this->assertSame('tagging', $bodies[1]->get('field_annotation_purpose')->value);
    $tag = $bodies[1]->get('field_annotation_tag_reference')->entity;
    $this->assertSame('history', $tag->getName());
    $this->assertSame('tags', $tag->bundle());
    $this->assertTrue($bodies[1]->get('field_annotation_comment')->isEmpty());
  }

  /**
   * Tests that tags use existing terms and obey the tag creation setting.
   */
  public function testCreateTagsWithoutTagCreation(): void {
    $target = $this->createTargetNode();
    $user = $this->setUpCurrentUser([], self::ANNOTATOR);
    $existing = $this->createTag('Existing tag');
    // A term of the same name in another vocabulary is not used.
    $this->createTagVocabulary('other');
    $this->createTag('unknown', 'other');
    $this->setRecogitoSettings(['create_nonexistent_tag' => FALSE]);

    $creator = ['id' => $user->id(), 'name' => 'x'];
    $data = $this->textAnnotationData($target->id(), $user->id(), '#t1', [
      [
        'value' => rawurlencode('Existing tag'),
        'purpose' => 'tagging',
        'creator' => $creator,
        'created' => '2024-05-01',
      ],
      [
        'value' => 'unknown',
        'purpose' => 'tagging',
        'creator' => $creator,
        'created' => '2024-05-01',
      ],
    ]);
    $this->assertSame(200, $this->postAnnotation($data)->getStatusCode());

    $annotations = $this->loadAnnotationNodes();
    $bodies = reset($annotations)->get('field_annotation_textualbody')->referencedEntities();
    // The unknown tag is dropped and no term is created for it.
    $this->assertCount(1, $bodies);
    $this->assertEquals($existing->id(), $bodies[0]->get('field_annotation_tag_reference')->target_id);
    $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')
      ->loadByProperties(['vid' => 'tags']);
    $this->assertCount(1, $terms);
  }

  /**
   * Tests creating an image annotation.
   */
  public function testCreateImageAnnotation(): void {
    $target = $this->createTargetNode();
    $user = $this->setUpCurrentUser([], self::ANNOTATOR);

    $this->assertSame(200, $this->postAnnotation($this->imageAnnotationData($target->id(), $user->id()))->getStatusCode());
    $annotations = $this->loadAnnotationNodes();
    $annotation = reset($annotations);
    $this->assertSame('Image', $annotation->get('field_annotation_type')->value);
    $this->assertSame('xywh=pixel:10,20,30,40', $annotation->get('field_image_annotation_position')->value);
    $this->assertSame('http://example.com/image.jpg', $annotation->get('field_image_annotation_source')->value);
    $this->assertTrue($annotation->get('field_text_annotation_start')->isEmpty());
    $body = $annotation->get('field_annotation_textualbody')->entity;
    $this->assertSame('A face', $body->get('field_annotation_comment')->value);
    $this->assertSame('2024-05-02T10:00:00.000Z', $body->get('field_annotation_last_modified')->value);
  }

  /**
   * Tests the checks that refuse to create an annotation.
   */
  public function testCreateRefused(): void {
    $target = $this->createTargetNode();

    // Without the create permission.
    $user = $this->setUpCurrentUser([], ['access content', 'recogito view annotations']);
    $response = $this->postAnnotation($this->textAnnotationData($target->id(), $user->id()));
    $this->assertSame(403, $response->getStatusCode());
    $this->assertStringContainsString('cannot create annotations', $response->getContent());

    $user = $this->setUpCurrentUser([], self::ANNOTATOR);
    $data = $this->textAnnotationData($target->id(), $user->id());

    // No vocabulary configured, or a vocabulary that no longer exists.
    $this->setRecogitoSettings(['vocabulary_name' => '']);
    $response = $this->postAnnotation($data);
    $this->assertSame(500, $response->getStatusCode());
    $this->assertStringContainsString('vocabulary name not set', $response->getContent());
    $this->setRecogitoSettings(['vocabulary_name' => 'deleted']);
    $response = $this->postAnnotation($data);
    $this->assertSame(500, $response->getStatusCode());
    $this->assertStringContainsString('vocabulary not found', $response->getContent());
    $this->setRecogitoSettings();

    // A missing or non-numeric node ID.
    foreach ([NULL, '', 'abc'] as $nid) {
      $response = $this->postAnnotation(['nodeId' => $nid] + $data);
      $this->assertSame(500, $response->getStatusCode());
      $this->assertStringContainsString('no valid node ID', $response->getContent());
    }

    $this->assertSame([], $this->loadAnnotationNodes());
  }

  /**
   * Tests reading the annotations of a node.
   */
  public function testGetAnnotations(): void {
    $target = $this->createTargetNode();
    $other = $this->createTargetNode(['title' => 'Other page']);
    $author = $this->setUpCurrentUser(['name' => 'Annotator <b>One</b>'], self::ANNOTATOR);
    $data = $this->textAnnotationData($target->id(), $author->id(), '#t1', [
      [
        'value' => rawurlencode('<script>alert(1)</script> & co'),
        'purpose' => 'commenting',
        'creator' => ['id' => $author->id()],
        'created' => '2024-05-01',
        'modified' => '2024-05-03',
      ],
      [
        'value' => rawurlencode('Tom & Jerry'),
        'purpose' => 'tagging',
        'creator' => ['id' => $author->id()],
        'created' => '2024-05-01',
      ],
    ]);
    $this->postAnnotation($data);
    $this->postAnnotation($this->imageAnnotationData($target->id(), NULL, '#i1'));
    $this->postAnnotation($this->textAnnotationData($other->id(), $author->id(), '#o1'));

    $this->setUpCurrentUser([], ['access content', 'recogito view annotations']);
    $response = $this->getAnnotations($target->id());
    $this->assertSame(200, $response->getStatusCode());
    $annotations = $this->decodeAnnotations($response);
    $this->assertCount(2, $annotations);
    $by_id = array_column($annotations, NULL, 'id');

    $text = $by_id['#t1'];
    $this->assertSame('Text', $text['type']);
    $this->assertSame('field_text', $text['target_element']);
    $this->assertEquals(4, $text['target_start']);
    $this->assertEquals(15, $text['target_end']);
    $this->assertSame('quick%20brown', $text['target_exact']);
    // Without tag styles, the default style applies.
    $this->assertSame([
      'text_color' => '#000000',
      'background_color' => '#000000',
      'underline_color' => '#000000',
      'underline_style' => 'none',
      'underline_stroke' => '0',
      'background_transparency' => '0',
    ], $text['style']);
    // Text is HTML-escaped by the server.
    $this->assertEquals([
      'created' => '2024-05-01',
      'modified' => '2024-05-03',
      'purpose' => 'commenting',
      'creator' => [
        'id' => $author->id(),
        'name' => 'Annotator &lt;b&gt;One&lt;/b&gt;',
      ],
      'value' => '&lt;script&gt;alert(1)&lt;/script&gt; &amp; co',
    ], $text['textualbodies'][0]);
    $this->assertSame('Tom &amp; Jerry', $text['textualbodies'][1]['value']);
    $this->assertSame('tagging', $text['textualbodies'][1]['purpose']);

    $image = $by_id['#i1'];
    $this->assertSame('Image', $image['type']);
    $this->assertSame('xywh=pixel:10,20,30,40', $image['image_value']);
    $this->assertSame('http://example.com/image.jpg', $image['image_source']);
    $this->assertArrayNotHasKey('style', $image);
    // A body without a creator is shown as anonymous.
    $this->assertSame(['id' => NULL, 'name' => 'Anonymous'], $image['textualbodies'][0]['creator']);

    // Unpublished annotations are not returned.
    $nodes = $this->loadAnnotationNodes();
    foreach ($nodes as $node) {
      if ($node->get('field_annotation_id')->value === '#i1') {
        $node->setUnpublished()->save();
      }
    }
    $this->assertCount(1, $this->decodeAnnotations($this->getAnnotations($target->id())));

    // A node without annotations.
    $empty = $this->createTargetNode();
    $response = $this->getAnnotations($empty->id());
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame([], $this->decodeAnnotations($response));
  }

  /**
   * Tests the checks that refuse to read annotations.
   */
  public function testGetAnnotationsRefused(): void {
    $target = $this->createTargetNode();
    $this->setUpCurrentUser([], ['access content']);
    $response = $this->getAnnotations($target->id());
    $this->assertSame(403, $response->getStatusCode());
    $this->assertStringContainsString('cannot view annotations', $response->getContent());

    $this->setUpCurrentUser([], ['access content', 'recogito view annotations']);
    foreach ([NULL, '', 'abc'] as $nid) {
      $response = $this->getAnnotations($nid);
      $this->assertSame(500, $response->getStatusCode());
      $this->assertStringContainsString('no valid ID', $response->getContent());
    }
  }

  /**
   * Tests that the style of the highest priority styled tag is used.
   */
  public function testStyleFromTags(): void {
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
    $style = [
      'styling_choice' => 1,
      'styling_weight' => 5,
      'background_color' => '#ff0000',
      'background_transparency' => 0.5,
      'text_color' => '#00ff00',
      'underline_color' => '#0000ff',
      'underline_stroke' => 2,
      'underline_style' => 'dashed',
    ];
    $this->createTag('Unstyled', 'tags', [
      'field_style' => ['styling_choice' => 0, 'styling_weight' => -10] + $style,
    ]);
    $this->createTag('Heavy', 'tags', ['field_style' => $style]);
    $this->createTag('Light', 'tags', [
      'field_style' => [
        'styling_weight' => 1,
        'text_color' => '#abc',
        'underline_style' => 'wavy',
      ] + $style,
    ]);
    $this->createTag('Plain');
    $config = \Drupal::configFactory()->getEditable('recogito_integration.settings');
    $config->set('recogito_integration.underline_style', 'solid')->save();

    $target = $this->createTargetNode();
    $user = $this->setUpCurrentUser([], self::ANNOTATOR);
    $bodies = [];
    foreach (['Unstyled', 'Heavy', 'Light', 'Plain'] as $name) {
      $bodies[] = [
        'value' => $name,
        'purpose' => 'tagging',
        'creator' => ['id' => $user->id()],
        'created' => '2024-05-01',
      ];
    }
    $this->postAnnotation($this->textAnnotationData($target->id(), $user->id(), '#s1', $bodies));
    $this->postAnnotation($this->textAnnotationData($target->id(), $user->id(), '#s2', [$bodies[1], $bodies[3]]));
    $this->postAnnotation($this->textAnnotationData($target->id(), $user->id(), '#s3', [$bodies[0]]));

    $annotations = array_column($this->decodeAnnotations($this->getAnnotations($target->id())), NULL, 'id');
    // "Light" has the lowest weight of the styled tags; its invalid underline
    // style falls back to the configured default.
    $this->assertEquals([
      'text_color' => '#abc',
      'background_color' => '#ff0000',
      'underline_style' => 'solid',
      'underline_stroke' => 2,
      'underline_color' => '#0000ff',
      'background_transparency' => 0.5,
    ], $annotations['#s1']['style']);
    $this->assertSame('#00ff00', $annotations['#s2']['style']['text_color']);
    $this->assertSame('dashed', $annotations['#s2']['style']['underline_style']);
    // A tag whose style is switched off gives the default style.
    $this->assertSame('#000000', $annotations['#s3']['style']['text_color']);
    $this->assertSame('solid', $annotations['#s3']['style']['underline_style']);
  }

  /**
   * Tests updating an annotation's bodies and image position.
   */
  public function testUpdateAnnotation(): void {
    $target = $this->createTargetNode();
    $user = $this->setUpCurrentUser([], array_merge(self::ANNOTATOR, ['recogito edit annotations']));
    $this->postAnnotation($this->textAnnotationData($target->id(), $user->id()));
    $this->assertCount(2, $this->loadTextualBodies());

    // Three bodies: the comment changes, the tag becomes a comment and a new
    // tag is added.
    $creator = ['id' => $user->id()];
    $data = $this->textAnnotationData($target->id(), $user->id(), '#a1b2c3', [
      [
        'value' => 'Changed',
        'purpose' => 'commenting',
        'creator' => $creator,
        'created' => '2024-05-01',
        'modified' => '2024-06-01',
      ],
      [
        'value' => 'Now a comment',
        'purpose' => 'commenting',
        'creator' => $creator,
        'created' => '2024-05-01',
      ],
      [
        'value' => 'new%20tag',
        'purpose' => 'tagging',
        'creator' => $creator,
        'created' => '2024-06-01',
      ],
    ]);
    $response = $this->putAnnotation($data);
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('"Successfully updated annotation!"', $response->getContent());

    $annotations = $this->loadAnnotationNodes();
    $bodies = reset($annotations)->get('field_annotation_textualbody')->referencedEntities();
    $this->assertCount(3, $bodies);
    $this->assertSame('Changed', $bodies[0]->get('field_annotation_comment')->value);
    $this->assertSame('2024-06-01', $bodies[0]->get('field_annotation_last_modified')->value);
    $this->assertSame('Now a comment', $bodies[1]->get('field_annotation_comment')->value);
    $this->assertTrue($bodies[1]->get('field_annotation_tag_reference')->isEmpty());
    $this->assertSame('new tag', $bodies[2]->get('field_annotation_tag_reference')->entity->getName());
    $this->assertCount(3, $this->loadTextualBodies());

    // One body left: the other paragraphs are deleted.
    $data['textualbodies'] = [$data['textualbodies'][2]];
    $this->assertSame(200, $this->putAnnotation($data)->getStatusCode());
    $annotations = $this->loadAnnotationNodes();
    $bodies = reset($annotations)->get('field_annotation_textualbody')->referencedEntities();
    $this->assertCount(1, $bodies);
    $this->assertSame('new tag', $bodies[0]->get('field_annotation_tag_reference')->entity->getName());
    $this->assertCount(1, $this->loadTextualBodies());

    // An image annotation's position is updated.
    $image = $this->imageAnnotationData($target->id(), $user->id());
    $this->postAnnotation($image);
    $image['image_value'] = 'xywh=pixel:1,2,3,4';
    $this->assertSame(200, $this->putAnnotation($image)->getStatusCode());
    $images = \Drupal::entityTypeManager()->getStorage('node')
      ->loadByProperties(['field_annotation_id' => '#img1']);
    $this->assertSame('xywh=pixel:1,2,3,4', reset($images)->get('field_image_annotation_position')->value);
  }

  /**
   * Tests who may update an annotation.
   */
  public function testUpdatePermissions(): void {
    $target = $this->createTargetNode();
    $owner = $this->setUpCurrentUser([], array_merge(self::ANNOTATOR, ['recogito edit own annotations']));
    $data = $this->textAnnotationData($target->id(), $owner->id());
    $this->postAnnotation($data);
    $data['textualbodies'][0]['value'] = 'Edited';

    // Unknown annotation.
    $response = $this->putAnnotation(['id' => '#unknown'] + $data);
    $this->assertSame(404, $response->getStatusCode());

    // Another user with only "edit own" or no edit permission.
    foreach ([['recogito edit own annotations'], []] as $permissions) {
      $this->setUpCurrentUser([], array_merge(self::ANNOTATOR, $permissions));
      $response = $this->putAnnotation($data);
      $this->assertSame(403, $response->getStatusCode());
      $this->assertStringContainsString('cannot edit this annotation', $response->getContent());
    }
    $this->assertSame('A comment & more', $this->commentOf('#a1b2c3'));

    // The owner with "edit own".
    $this->setCurrentUser($owner);
    $this->assertSame(200, $this->putAnnotation($data)->getStatusCode());
    $this->assertSame('Edited', $this->commentOf('#a1b2c3'));

    // Another user with "edit any".
    $this->setUpCurrentUser([], array_merge(self::ANNOTATOR, ['recogito edit annotations']));
    $data['textualbodies'][0]['value'] = 'Edited again';
    $this->assertSame(200, $this->putAnnotation($data)->getStatusCode());
    $this->assertSame('Edited again', $this->commentOf('#a1b2c3'));
  }

  /**
   * Tests who may delete an annotation, and what is deleted.
   */
  public function testDeletePermissions(): void {
    $target = $this->createTargetNode();
    $owner = $this->setUpCurrentUser([], array_merge(self::ANNOTATOR, ['recogito delete own annotations']));
    $this->postAnnotation($this->textAnnotationData($target->id(), $owner->id(), '#d1'));
    $this->postAnnotation($this->textAnnotationData($target->id(), $owner->id(), '#d2'));
    $this->assertCount(4, $this->loadTextualBodies());

    $this->assertSame(404, $this->deleteAnnotation('#unknown')->getStatusCode());

    foreach ([['recogito delete own annotations'], []] as $permissions) {
      $this->setUpCurrentUser([], array_merge(self::ANNOTATOR, $permissions));
      $response = $this->deleteAnnotation('#d1');
      $this->assertSame(403, $response->getStatusCode());
      $this->assertStringContainsString('cannot delete this annotation', $response->getContent());
    }
    $this->assertCount(2, $this->loadAnnotationNodes());

    // The owner with "delete own": the annotation and its bodies are gone.
    $this->setCurrentUser($owner);
    $response = $this->deleteAnnotation('#d1');
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('"Successfully deleted annotation!"', $response->getContent());
    $this->assertCount(1, $this->loadAnnotationNodes());
    $this->assertCount(2, $this->loadTextualBodies());

    // Another user with "delete any".
    $this->setUpCurrentUser([], array_merge(self::ANNOTATOR, ['recogito delete annotations']));
    $this->assertSame(200, $this->deleteAnnotation('#d2')->getStatusCode());
    $this->assertSame([], $this->loadAnnotationNodes());
    $this->assertSame([], $this->loadTextualBodies());
    // The annotated node itself is kept.
    $this->assertNotNull(\Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($target->id()));
  }

  /**
   * Tests that the vocabulary check uses the configured vocabulary.
   */
  public function testCreateWithOtherVocabulary(): void {
    Vocabulary::create(['vid' => 'subjects', 'name' => 'Subjects'])->save();
    $this->setRecogitoSettings(['vocabulary_name' => 'subjects']);
    $target = $this->createTargetNode();
    $user = $this->setUpCurrentUser([], self::ANNOTATOR);
    $this->postAnnotation($this->textAnnotationData($target->id(), $user->id()));
    $bodies = $this->loadTextualBodies();
    $tags = array_filter($bodies, fn($body) => !$body->get('field_annotation_tag_reference')->isEmpty());
    $this->assertSame('subjects', reset($tags)->get('field_annotation_tag_reference')->entity->bundle());
  }

  /**
   * Returns the comment of an annotation's first textual body.
   *
   * @param string $id
   *   The annotation ID.
   *
   * @return string|null
   *   The comment.
   */
  protected function commentOf(string $id): ?string {
    $this->loadTextualBodies();
    $nodes = $this->loadAnnotationNodes();
    foreach ($nodes as $node) {
      if ($node->get('field_annotation_id')->value === $id) {
        return $node->get('field_annotation_textualbody')->entity->get('field_annotation_comment')->value;
      }
    }
    return NULL;
  }

}
