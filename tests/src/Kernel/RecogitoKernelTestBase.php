<?php

namespace Drupal\Tests\recogito_integration\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\recogito_integration\Traits\RecogitoIntegrationTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\recogito_integration\Controller\AnnotationStorage;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Base class: the module installed as on a site, with its optional config.
 */
abstract class RecogitoKernelTestBase extends KernelTestBase {

  use RecogitoIntegrationTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'file',
    'node',
    'taxonomy',
    'entity_reference_revisions',
    'paragraphs',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('file');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'field', 'filter', 'node', 'user']);
    // Install the module as a site does, so that its optional config (the
    // annotation content type, the textual body paragraph type and their
    // fields) is created.
    $this->container->get('module_installer')->install(['recogito_integration']);
    $this->container = \Drupal::getContainer();

    // Anonymous (uid 0) and an unused uid 1, so that test users are not the
    // super user.
    User::create(['uid' => 0, 'name' => ''])->save();
    $this->createUser([], 'admin');

    $this->createAnnotatableType();
    $this->createTagVocabulary();
    $this->setRecogitoSettings();
  }

  /**
   * Returns a new annotation storage controller.
   *
   * @return \Drupal\recogito_integration\Controller\AnnotationStorage
   *   The controller, created as the router does.
   */
  protected function controller(): AnnotationStorage {
    return AnnotationStorage::create($this->container);
  }

  /**
   * Creates an annotation through the controller as the current user.
   *
   * @param array $data
   *   The request body.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The response.
   */
  protected function postAnnotation(array $data): JsonResponse {
    $request = Request::create('/recogito_integration/create', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));
    return $this->controller()->createAnnotation($request);
  }

  /**
   * Updates an annotation through the controller as the current user.
   *
   * @param array $data
   *   The request body (its "id" names the annotation).
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The response.
   */
  protected function putAnnotation(array $data): JsonResponse {
    $id = substr($data['id'], 1);
    $request = Request::create('/recogito_integration/update/' . $id, 'PUT', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));
    return $this->controller()->updateAnnotation($id, $request);
  }

  /**
   * Deletes an annotation through the controller as the current user.
   *
   * @param string $id
   *   The annotation ID, with its leading "#".
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The response.
   */
  protected function deleteAnnotation(string $id): JsonResponse {
    $request = Request::create('/recogito_integration/delete/' . substr($id, 1), 'DELETE');
    return $this->controller()->deleteAnnotation(substr($id, 1), $request);
  }

  /**
   * Reads the annotations of a node through the controller.
   *
   * @param int|string|null $nid
   *   The value of the nodeId header, NULL to leave it out.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The response.
   */
  protected function getAnnotations($nid): JsonResponse {
    $server = $nid === NULL ? [] : ['HTTP_NODEID' => (string) $nid];
    $request = Request::create('/recogito_integration/get', 'GET', [], [], [], $server);
    return $this->controller()->getAnnotations($request);
  }

  /**
   * Decodes a response of the get endpoint.
   *
   * The endpoint returns the JSON encoding of a JSON string, which the
   * JavaScript parses a second time.
   *
   * @param \Symfony\Component\HttpFoundation\JsonResponse $response
   *   The response.
   *
   * @return array
   *   The annotations.
   */
  protected function decodeAnnotations(JsonResponse $response): array {
    return json_decode(json_decode($response->getContent(), TRUE), TRUE);
  }

}
