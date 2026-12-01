<?php

declare(strict_types=1);

namespace Drupal\druxt_resources_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for druxt_resources_test.
 */
class DruxtResourcesTestHooks {

  /**
   * Implements hook_druxt_resources_alter().
   *
   * @param string[] $resources
   *   The resource type ids Druxt exposes.
   */
  #[Hook('druxt_resources_alter')]
  public function druxtResourcesAlter(array &$resources): void {
    // A module may add a resource the user interface refuses to offer, because
    // code review is the gate there rather than a checkbox.
    $resources[] = 'user--user';
    // A module may also take one away.
    $resources = array_values(array_diff($resources, ['view--view']));
  }

}
