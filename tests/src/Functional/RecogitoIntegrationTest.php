<?php

namespace Drupal\Tests\recogito_integration\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests for the Recogito Integration module.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class RecogitoIntegrationTest extends RecogitoBrowserTestBase {

  /**
   * The user to use during testing.
   *
   * @var \Drupal\user\UserInterface
   */
  private $user;

  /**
   * Perform initial setup tasks that run before every test method.
   */
  public function setUp(): void {
    parent::setUp();
    $this->user = $this->drupalCreateUser([
      'administer site configuration',
      'access content',
      'recogito view annotations',
      'recogito create annotations',
      'recogito edit annotations',
      'recogito edit own annotations',
      'recogito delete annotations',
      'recogito delete own annotations',
    ]);
  }

  /**
   * Tests creating, reading, updating and deleting an annotation over HTTP.
   */
  public function testAnnotationLifecycle(): void {
    $target = $this->createTargetNode();
    $this->drupalLogin($this->user);

    // The annotate page offers the annotation tools for the node.
    $this->drupalGet('node/' . $target->id() . '/annotate');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame($target->id(), (string) $this->recogitoSettings()['nodeId']);
    $this->assertContains('recogito_integration/recogito_admin', $this->pageLibraries());
    $this->assertSame([], $this->fetchAnnotations($target->id()));

    // Create.
    $data = $this->textAnnotationData($target->id(), $this->user->id());
    $content = $this->sendRequest('POST', '/recogito_integration/create', $data);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame('"Annotation created successfully."', $content);

    // Read.
    $annotations = $this->fetchAnnotations($target->id());
    $this->assertCount(1, $annotations);
    $this->assertSame('#a1b2c3', $annotations[0]['id']);
    $this->assertSame('Text', $annotations[0]['type']);
    $this->assertSame('field_text', $annotations[0]['target_element']);
    $this->assertSame('A comment &amp; more', $annotations[0]['textualbodies'][0]['value']);
    $this->assertSame('history', $annotations[0]['textualbodies'][1]['value']);
    $this->assertEquals($this->user->id(), $annotations[0]['textualbodies'][0]['creator']['id']);
    $this->assertSame($this->user->getDisplayName(), $annotations[0]['textualbodies'][0]['creator']['name']);

    // Update: drop the comment, keep the tag.
    $data['textualbodies'] = [$data['textualbodies'][1]];
    $content = $this->sendRequest('PUT', '/recogito_integration/update/a1b2c3', $data);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame('"Successfully updated annotation!"', $content);
    $annotations = $this->fetchAnnotations($target->id());
    $this->assertCount(1, $annotations[0]['textualbodies']);
    $this->assertSame('tagging', $annotations[0]['textualbodies'][0]['purpose']);
    $this->assertCount(1, $this->loadTextualBodies());

    // Delete.
    $content = $this->sendRequest('DELETE', '/recogito_integration/delete/a1b2c3');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame('"Successfully deleted annotation!"', $content);
    $this->assertSame([], $this->fetchAnnotations($target->id()));
    $this->assertSame([], $this->loadAnnotationNodes());
    $this->assertSame([], $this->loadTextualBodies());
  }

}
