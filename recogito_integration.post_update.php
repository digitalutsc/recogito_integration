<?php

/**
 * @file
 * Post update functions for Recogito Integration.
 */

/**
 * Store the settings with the types of the new config schema.
 */
function recogito_integration_post_update_settings_schema_types() {
  // Before the module had a complete schema, the settings form stored the
  // checkboxes as the integers 1 and 0, the numbers as strings and the
  // default tag IDs as strings. Saving casts each value to its schema type.
  $config = \Drupal::configFactory()->getEditable('recogito_integration.settings');
  if (!$config->isNew()) {
    $config->save();
  }
}
