<?php

namespace Drupal\Tests\recogito_integration\Traits;

use Drupal\Core\Session\AccountInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;

/**
 * Shared setup for the Recogito Integration tests.
 *
 * Creates a content type "page" with a plain text field "field_text" (the
 * annotatable field), a "tags" vocabulary for tagging, and the module
 * settings as a site configures them on its settings form.
 */
trait RecogitoIntegrationTestTrait {

  /**
   * Creates the "page" content type with its annotatable text field.
   *
   * @param string $type
   *   The content type ID.
   */
  protected function createAnnotatableType(string $type = 'page'): void {
    NodeType::create(['type' => $type, 'name' => ucfirst($type)])->save();
    if (!FieldStorageConfig::loadByName('node', 'field_text')) {
      FieldStorageConfig::create([
        'field_name' => 'field_text',
        'entity_type' => 'node',
        'type' => 'string_long',
      ])->save();
    }
    FieldConfig::create([
      'field_name' => 'field_text',
      'entity_type' => 'node',
      'bundle' => $type,
      'label' => 'Annotatable text',
    ])->save();
    \Drupal::service('entity_display.repository')
      ->getViewDisplay('node', $type)
      ->setComponent('field_text', ['type' => 'basic_string'])
      ->save();
  }

  /**
   * Creates the vocabulary used for tagging.
   *
   * @param string $vid
   *   The vocabulary ID.
   */
  protected function createTagVocabulary(string $vid = 'tags'): void {
    Vocabulary::create(['vid' => $vid, 'name' => ucfirst($vid)])->save();
  }

  /**
   * Creates a tag term.
   *
   * @param string $name
   *   The term name.
   * @param string $vid
   *   The vocabulary ID.
   * @param array $values
   *   Extra field values.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   The saved term.
   */
  protected function createTag(string $name, string $vid = 'tags', array $values = []): TermInterface {
    $term = Term::create(['name' => $name, 'vid' => $vid] + $values);
    $term->save();
    return $term;
  }

  /**
   * Saves the module settings.
   *
   * @param array $values
   *   Settings under "recogito_integration", overriding the defaults: "page"
   *   annotatable on field_text, tagging with "tags", tag creation on.
   */
  protected function setRecogitoSettings(array $values = []): void {
    $defaults = [
      'annotatables' => [
        'page' => [
          'enabled' => TRUE,
          'fields' => ['field_text' => 'field_text'],
        ],
      ],
      'vocabulary_name' => 'tags',
      'create_nonexistent_tag' => TRUE,
    ];
    $config = \Drupal::configFactory()->getEditable('recogito_integration.settings');
    foreach ($values + $defaults as $key => $value) {
      $config->set('recogito_integration.' . $key, $value);
    }
    $config->save();
  }

  /**
   * Creates a node of an annotatable type.
   *
   * @param array $values
   *   Values overriding the defaults.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createTargetNode(array $values = []): NodeInterface {
    $node = Node::create($values + [
      'type' => 'page',
      'title' => 'Target page',
      'field_text' => 'The quick brown fox jumps over the lazy dog.',
      'status' => 1,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Builds a text annotation as the annotate page's JavaScript sends it.
   *
   * This is AnnotationConverter.convertW3CToData() of a Recogito annotation:
   * textual body values and the quoted text are URI-encoded.
   *
   * @param int|string $nid
   *   The annotated node ID.
   * @param int|string|null $creator
   *   The user ID of the creator of the textual bodies.
   * @param string $id
   *   The annotation ID (Recogito uses "#" + a UUID).
   * @param array|null $bodies
   *   The textual bodies, or NULL for one comment and one tag.
   *
   * @return array
   *   The request body.
   */
  protected function textAnnotationData($nid, $creator, string $id = '#a1b2c3', ?array $bodies = NULL): array {
    $creator_data = ['type' => 'Person', 'id' => $creator, 'name' => 'Someone'];
    return [
      'id' => $id,
      'textualbodies' => $bodies ?? [
        [
          'type' => 'TextualBody',
          'value' => rawurlencode('A comment & more'),
          'purpose' => 'commenting',
          'creator' => $creator_data,
          'created' => '2024-05-01T10:00:00.000Z',
        ],
        [
          'type' => 'TextualBody',
          'value' => 'history',
          'purpose' => 'tagging',
          'creator' => $creator_data,
          'created' => '2024-05-01T10:00:00.000Z',
        ],
      ],
      'target_exact' => rawurlencode('quick brown'),
      'target_start' => 4,
      'target_end' => 15,
      'type' => 'Text',
      'target_element' => 'field_text',
      'nodeId' => $nid,
    ];
  }

  /**
   * Builds an image annotation as the annotate page's JavaScript sends it.
   *
   * @param int|string $nid
   *   The annotated node ID.
   * @param int|string|null $creator
   *   The user ID of the creator of the textual body.
   * @param string $id
   *   The annotation ID.
   *
   * @return array
   *   The request body.
   */
  protected function imageAnnotationData($nid, $creator, string $id = '#img1'): array {
    return [
      'id' => $id,
      'textualbodies' => [
        [
          'type' => 'TextualBody',
          'value' => 'A%20face',
          'purpose' => 'commenting',
          'creator' => ['id' => $creator, 'name' => 'Someone'],
          'created' => '2024-05-01T10:00:00.000Z',
          'modified' => '2024-05-02T10:00:00.000Z',
        ],
      ],
      'image_value' => 'xywh=pixel:10,20,30,40',
      'image_source' => 'http://example.com/image.jpg',
      'type' => 'Image',
      'target_element' => 'field_image',
      'nodeId' => $nid,
    ];
  }

  /**
   * Stores a text annotation directly, as the create endpoint stores it.
   *
   * @param \Drupal\node\NodeInterface $target
   *   The annotated node.
   * @param \Drupal\Core\Session\AccountInterface $owner
   *   The annotation's owner and the creator of its bodies.
   * @param string $id
   *   The annotation ID.
   * @param \Drupal\taxonomy\TermInterface|null $tag
   *   A tag to add as a second body.
   *
   * @return \Drupal\node\NodeInterface
   *   The annotation node.
   */
  protected function storeAnnotation(NodeInterface $target, AccountInterface $owner, string $id = '#stored', ?TermInterface $tag = NULL): NodeInterface {
    $bodies = [
      Paragraph::create([
        'type' => 'annotation_textualbody',
        'field_annotation_purpose' => 'commenting',
        'field_annotation_comment' => 'Stored comment',
        'field_annotation_creator' => $owner->id(),
        'field_annotation_date_created' => '2024-05-01T10:00:00.000Z',
        'field_annotation_last_modified' => '2024-05-01T10:00:00.000Z',
      ]),
    ];
    if ($tag) {
      $bodies[] = Paragraph::create([
        'type' => 'annotation_textualbody',
        'field_annotation_purpose' => 'tagging',
        'field_annotation_tag_reference' => $tag->id(),
        'field_annotation_creator' => $owner->id(),
        'field_annotation_date_created' => '2024-05-01T10:00:00.000Z',
        'field_annotation_last_modified' => '2024-05-01T10:00:00.000Z',
      ]);
    }
    foreach ($bodies as $body) {
      $body->save();
    }
    $annotation = Node::create([
      'type' => 'annotation',
      'title' => $id,
      'uid' => $owner->id(),
      'field_annotation_id' => $id,
      'field_annotation_type' => 'Text',
      'field_annotation_target_field' => 'field_text',
      'field_annotation_node_reference' => $target->id(),
      'field_text_annotation_start' => 4,
      'field_text_annotation_end' => 15,
      'field_text_annotation_exact' => 'quick%20brown',
      'field_annotation_textualbody' => $bodies,
    ]);
    $annotation->save();
    return $annotation;
  }

  /**
   * Loads the stored annotation nodes, keyed by node ID.
   *
   * @return \Drupal\node\NodeInterface[]
   *   The annotation nodes.
   */
  protected function loadAnnotationNodes(): array {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache();
    return $storage->loadByProperties(['type' => 'annotation']);
  }

  /**
   * Loads all textual body paragraphs, keyed by paragraph ID.
   *
   * @return \Drupal\paragraphs\ParagraphInterface[]
   *   The paragraphs.
   */
  protected function loadTextualBodies(): array {
    $storage = \Drupal::entityTypeManager()->getStorage('paragraph');
    $storage->resetCache();
    return $storage->loadByProperties(['type' => 'annotation_textualbody']);
  }

}
