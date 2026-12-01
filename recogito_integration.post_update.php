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

/**
 * Remove settings that earlier versions stored and nothing reads any more.
 */
function recogito_integration_post_update_remove_legacy_settings() {
  // The 1.x settings form stored these; the module no longer uses them, and
  // the config schema doesn't describe them.
  $legacy = [
    'attach_attribute_name',
    'background',
    'content-type-to-annotated',
    'custom_dom',
    'default_term',
    'fields_to_annotate',
    'initialsetup',
    'text_colour',
    'underline_colour',
    'underline_thickness',
  ];
  $config = \Drupal::configFactory()->getEditable('recogito_integration.settings');
  if ($config->isNew()) {
    return;
  }
  foreach ($legacy as $key) {
    $config->clear("recogito_integration.$key");
  }
  $config->save();
}
