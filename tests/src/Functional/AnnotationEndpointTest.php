<?php

namespace Drupal\Tests\recogito_integration\Functional;

use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the HTTP endpoints the annotation JavaScript calls.
 *
 * @group recogito_integration
 */
#[RunTestsInSeparateProcesses]
class AnnotationEndpointTest extends RecogitoBrowserTestBase {

  /**
   * The permissions of an annotator.
   */
  const ANNOTATOR = [
    'access content',
    'recogito view annotations',
    'recogito create annotations',
    'recogito edit own annotations',
    'recogito delete own annotations',
  ];

  /**
   * Tests the routes' methods and the "access content" requirement.
   */
  public function testRoutes(): void {
    $target = $this->createTargetNode();
    $this->drupalLogin($this->drupalCreateUser(self::ANNOTATOR));
    foreach (['create', 'update/x', 'delete/x'] as $path) {
      $this->sendRequest('GET', '/recogito_integration/' . $path);
      $this->assertSession()->statusCodeEquals(405);
    }
    $this->sendRequest('POST', '/recogito_integration/get', []);
    $this->assertSession()->statusCodeEquals(405);
    $this->drupalLogout();

    // Anonymous users have "access content" but not the module's permissions.
    $this->sendRequest('GET', '/recogito_integration/get', NULL, ['nodeId' => $target->id()]);
    $this->assertSession()->statusCodeEquals(403);
    $this->sendRequest('POST', '/recogito_integration/create', $this->textAnnotationData($target->id(), NULL));
    $this->assertSession()->statusCodeEquals(403);
    $this->sendRequest('PUT', '/recogito_integration/update/a1b2c3', $this->textAnnotationData($target->id(), NULL));
    $this->assertSession()->statusCodeEquals(404);
    $this->assertSame([], $this->loadAnnotationNodes());

    // Without "access content", the routes are closed.
    Role::load(RoleInterface::ANONYMOUS_ID)
      ->grantPermission('recogito view annotations')
      ->revokePermission('access content')
      ->save();
    $this->sendRequest('GET', '/recogito_integration/get', NULL, ['nodeId' => $target->id()]);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests that a request body that isn't annotation data is refused.
   */
  public function testCreateMalformedBody(): void {
    $target = $this->createTargetNode();
    $user = $this->drupalCreateUser(self::ANNOTATOR);
    $this->drupalLogin($user);
    $valid = $this->textAnnotationData($target->id(), $user->id());

    foreach (['', 'not json', '{"nodeId": 1,', '"a string"', '42'] as $body) {
      $this->sendRequest('POST', '/recogito_integration/create', $body);
      $this->assertSession()->statusCodeEquals(400);
    }
    // A JSON object without a node ID gets the existing answer.
    $this->sendRequest('POST', '/recogito_integration/create', '{}');
    $this->assertSession()->statusCodeEquals(500);
    $this->assertSession()->responseContains('no valid node ID');

    $invalid = [
      'no id' => ['id' => NULL],
      'id not a string' => ['id' => ['#x']],
      'no type' => ['type' => NULL],
      'no target element' => ['target_element' => NULL],
      'no bodies' => ['textualbodies' => NULL],
      'bodies not a list' => ['textualbodies' => 'text'],
      'body not an object' => ['textualbodies' => ['text']],
      'body without purpose' => ['textualbodies' => [['value' => 'x']]],
      'body value not text' => [
        'textualbodies' => [['purpose' => 'commenting', 'value' => ['x']]],
      ],
      'text without position' => ['target_start' => NULL],
      'text without quote' => ['target_exact' => NULL],
    ];
    foreach ($invalid as $case => $changes) {
      $data = array_filter($changes + $valid, fn($value) => $value !== NULL);
      $this->sendRequest('POST', '/recogito_integration/create', $data);
      $this->assertSame(400, $this->getSession()->getStatusCode(), $case);
    }
    $image = $this->imageAnnotationData($target->id(), $user->id());
    unset($image['image_value']);
    $this->sendRequest('POST', '/recogito_integration/create', $image);
    $this->assertSession()->statusCodeEquals(400);
    $this->assertSame([], $this->loadAnnotationNodes());

    // A body without creator or dates is still accepted (anonymous body).
    $valid['textualbodies'] = [['purpose' => 'commenting', 'value' => 'Hi']];
    $this->sendRequest('POST', '/recogito_integration/create', $valid);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCount(1, $this->loadAnnotationNodes());
  }

  /**
   * Tests that annotations can only be created with a JSON request.
   *
   * A cross-site form can POST a body that parses as JSON (enctype
   * text/plain) but cannot set a JSON content type without a CORS preflight.
   */
  public function testCreateRequiresJsonContentType(): void {
    $target = $this->createTargetNode();
    $user = $this->drupalCreateUser(self::ANNOTATOR);
    $this->drupalLogin($user);
    $body = $this->textAnnotationData($target->id(), $user->id());
    foreach (['text/plain', 'application/x-www-form-urlencoded'] as $type) {
      $this->sendRequest('POST', '/recogito_integration/create', $body, ['Content-Type' => $type]);
      $this->assertSession()->statusCodeEquals(415);
    }
    $this->assertSame([], $this->loadAnnotationNodes());

    $this->sendRequest('POST', '/recogito_integration/create', $body, ['Content-Type' => 'application/json; charset=UTF-8']);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCount(1, $this->loadAnnotationNodes());
  }

  /**
   * Tests creating annotations for nodes that are missing or hidden.
   */
  public function testCreateForMissingOrHiddenNode(): void {
    $owner = $this->drupalCreateUser();
    $unpublished = $this->createTargetNode(['status' => 0, 'uid' => $owner->id()]);
    $user = $this->drupalCreateUser(self::ANNOTATOR);
    $this->drupalLogin($user);

    $this->sendRequest('POST', '/recogito_integration/create', $this->textAnnotationData(987654, $user->id()));
    $this->assertSession()->statusCodeEquals(404);
    $this->sendRequest('POST', '/recogito_integration/create', $this->textAnnotationData($unpublished->id(), $user->id()));
    $this->assertSession()->statusCodeEquals(403);
    $this->assertSame([], $this->loadAnnotationNodes());

    // A user who can see the unpublished node can annotate it.
    $this->drupalLogin($this->drupalCreateUser(array_merge(self::ANNOTATOR, ['bypass node access'])));
    $this->sendRequest('POST', '/recogito_integration/create', $this->textAnnotationData($unpublished->id(), $user->id()));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCount(1, $this->loadAnnotationNodes());
  }

  /**
   * Tests reading annotations of nodes that are missing or hidden.
   */
  public function testGetForMissingOrHiddenNode(): void {
    $owner = $this->drupalCreateUser();
    $target = $this->createTargetNode(['uid' => $owner->id()]);
    $this->storeAnnotation($target, $owner);
    $this->drupalLogin($this->drupalCreateUser(['access content', 'recogito view annotations']));

    $annotations = $this->fetchAnnotations($target->id());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertCount(1, $annotations);
    $this->assertSame('quick%20brown', $annotations[0]['target_exact']);

    // Once the node is unpublished, its annotations (which quote its text)
    // are no longer readable by users who can't see the node.
    $target->setUnpublished()->save();
    $content = $this->sendRequest('GET', '/recogito_integration/get', NULL, ['nodeId' => $target->id()]);
    $this->assertSession()->statusCodeEquals(403);
    $this->assertStringNotContainsString('quick', $content);

    foreach (['987654', '1.5'] as $nid) {
      $this->sendRequest('GET', '/recogito_integration/get', NULL, ['nodeId' => $nid]);
      $this->assertSession()->statusCodeEquals(404);
    }
    $this->sendRequest('GET', '/recogito_integration/get');
    $this->assertSession()->statusCodeEquals(500);
  }

  /**
   * Tests that an update body that isn't annotation data is refused.
   */
  public function testUpdateMalformedBody(): void {
    $target = $this->createTargetNode();
    $user = $this->drupalCreateUser(self::ANNOTATOR);
    $this->storeAnnotation($target, $user, '#u1');
    $this->drupalLogin($user);

    foreach (['', 'not json', '"a string"', '{}'] as $body) {
      $this->sendRequest('PUT', '/recogito_integration/update/u1', $body);
      $this->assertSession()->statusCodeEquals(400);
    }
    $valid = $this->textAnnotationData($target->id(), $user->id(), '#u1');
    $invalid = [
      'no type' => ['type' => NULL],
      'no bodies' => ['textualbodies' => NULL],
      'body not an object' => ['textualbodies' => [NULL, 'x']],
      'body without value' => ['textualbodies' => [['purpose' => 'commenting']]],
    ];
    foreach ($invalid as $case => $changes) {
      $data = array_filter($changes + $valid, fn($value) => $value !== NULL);
      $this->sendRequest('PUT', '/recogito_integration/update/u1', $data);
      $this->assertSame(400, $this->getSession()->getStatusCode(), $case);
    }
    $image = $this->imageAnnotationData($target->id(), $user->id(), '#u1');
    unset($image['image_value']);
    $this->sendRequest('PUT', '/recogito_integration/update/u1', $image);
    $this->assertSession()->statusCodeEquals(400);

    $annotations = $this->loadAnnotationNodes();
    $bodies = reset($annotations)->get('field_annotation_textualbody')->referencedEntities();
    $this->assertCount(1, $bodies);
    $this->assertSame('Stored comment', $bodies[0]->get('field_annotation_comment')->value);

    // The annotation to update is looked up before the body is read.
    $this->sendRequest('PUT', '/recogito_integration/update/unknown', 'not json');
    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * Tests owners and other users updating and deleting over HTTP.
   */
  public function testUpdateAndDeleteOwnership(): void {
    $target = $this->createTargetNode();
    $owner = $this->drupalCreateUser(self::ANNOTATOR);
    $this->storeAnnotation($target, $owner, '#own');
    $data = $this->textAnnotationData($target->id(), $owner->id(), '#own');

    $this->drupalLogin($this->drupalCreateUser(self::ANNOTATOR));
    $this->sendRequest('PUT', '/recogito_integration/update/own', $data);
    $this->assertSession()->statusCodeEquals(403);
    $this->sendRequest('DELETE', '/recogito_integration/delete/own');
    $this->assertSession()->statusCodeEquals(403);
    $this->assertCount(1, $this->loadAnnotationNodes());

    $this->drupalLogin($owner);
    $this->sendRequest('PUT', '/recogito_integration/update/own', $data);
    $this->assertSession()->statusCodeEquals(200);
    $annotations = $this->loadAnnotationNodes();
    $this->assertCount(2, reset($annotations)->get('field_annotation_textualbody'));
    $this->sendRequest('DELETE', '/recogito_integration/delete/own');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame([], $this->loadAnnotationNodes());
    $this->assertSame([], $this->loadTextualBodies());
    $this->sendRequest('DELETE', '/recogito_integration/delete/own');
    $this->assertSession()->statusCodeEquals(404);
  }

}
