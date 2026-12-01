<?php

namespace Drupal\Tests\recogito_integration\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the warnings added to node and term forms.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class FormAlterTest extends RecogitoBrowserTestBase {

  /**
   * An editor of pages and tags.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $editor;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->editor = $this->drupalCreateUser([
      'access content',
      'edit any page content',
      'delete any page content',
      'delete terms in tags',
      'administer taxonomy',
    ]);
  }

  /**
   * Tests saving a node that has annotations.
   */
  public function testEditAnnotatedNode(): void {
    $plain = $this->createTargetNode(['title' => 'Plain page']);
    $target = $this->createTargetNode();
    $this->storeAnnotation($target, $this->editor);
    $this->drupalLogin($this->editor);

    $this->drupalGet('node/' . $plain->id() . '/edit');
    $button = $this->assertSession()->buttonExists('Save');
    $this->assertNull($button->getAttribute('onclick'));

    $this->drupalGet('node/' . $target->id() . '/edit');
    $button = $this->assertSession()->buttonExists('Save');
    $this->assertStringContainsString('This page contains annotations.', $button->getAttribute('onclick'));
    $this->assertStringStartsWith('if(!confirm("', $button->getAttribute('onclick'));
    $this->submitForm(['title[0][value]' => 'Renamed page'], 'Save');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Page Renamed page has been updated.');
    $node = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($target->id());
    $this->assertSame('Renamed page', $node->getTitle());
    $this->assertCount(1, $this->loadAnnotationNodes());
  }

  /**
   * Tests deleting a node that has annotations.
   */
  public function testDeleteAnnotatedNode(): void {
    $plain = $this->createTargetNode(['title' => 'Plain page']);
    $target = $this->createTargetNode();
    $this->storeAnnotation($target, $this->editor);
    $this->drupalLogin($this->editor);

    $this->drupalGet('node/' . $plain->id() . '/delete');
    $this->assertSession()->pageTextNotContains('This page contains annotations.');

    $this->drupalGet('node/' . $target->id() . '/delete');
    $this->assertSession()->pageTextContains('This page contains annotations. Deleting this page will also delete all associated annotations.');
    $this->submitForm([], 'Delete');
    $this->assertSession()->pageTextContains('has been deleted.');
    $this->assertSame([], $this->loadAnnotationNodes());
    $this->assertSame([], $this->loadTextualBodies());
  }

  /**
   * Tests deleting a tag that annotations use.
   */
  public function testDeleteUsedTag(): void {
    $used = $this->createTag('Used');
    $unused = $this->createTag('Unused');
    $this->storeAnnotation($this->createTargetNode(), $this->editor, '#t', $used);
    $this->drupalLogin($this->editor);

    $this->drupalGet('taxonomy/term/' . $unused->id() . '/delete');
    $this->assertSession()->pageTextNotContains('This term is used for tagging annotations.');

    $this->drupalGet('taxonomy/term/' . $used->id() . '/delete');
    $this->assertSession()->pageTextContains('This term is used for tagging annotations. Deleting this term will remove the tag from annotations.');
    $this->submitForm([], 'Delete');
    $bodies = $this->loadTextualBodies();
    $this->assertCount(1, $bodies);
    $this->assertSame('commenting', reset($bodies)->get('field_annotation_purpose')->value);
  }

}
