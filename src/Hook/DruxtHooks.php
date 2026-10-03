<?php

namespace Drupal\druxt\Hook;

use Drupal\jsonapi\JsonApiFilter;
use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for druxt.
 */
class DruxtHooks {

  /**
   * Implements hook_entity_access().
   */
  #[Hook('entity_access')]
  public function entityAccess(EntityInterface $entity, string $operation, AccountInterface $account) {
    $access = druxt_access_check($account) ? AccessResult::allowed() : AccessResult::neutral();
    // The answer was read from the resource list, so anything that caches it
    // has to be invalidated when that list changes. While the list was
    // hardcoded there was nothing to depend on.
    return $access->addCacheableDependency(\Drupal::config('druxt.settings'));
  }

  /**
   * Implements hook_entity_bundle_create().
   */
  #[Hook('entity_bundle_create')]
  public function entityBundleCreate(string $entity_type_id, string $bundle): void {
    if (\Drupal::isConfigSyncing()) {
      return;
    }
    druxt_ensure_entity_view_display($entity_type_id, $bundle);
  }

  /**
   * Implements hook_jsonapi_entity_filter_access().
   */
  #[Hook('jsonapi_entity_filter_access')]
  public function jsonapiEntityFilterAccess(EntityTypeInterface $entity_type, AccountInterface $account): ?array {
    if (!druxt_access_check($account)) {
      return NULL;
    }
    $jsonapi_filter = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.3.0', fn(): string => JsonApiFilter::AMONG_ALL, fn() => JSONAPI_FILTER_AMONG_ALL);
    return [
      $jsonapi_filter => AccessResult::allowed()->addCacheableDependency(\Drupal::config('druxt.settings')),
    ];
  }

  /**
   * Implements hook_condition_info_alter().
   */
  #[Hook('condition_info_alter')]
  public function conditionInfoAlter(array &$info): void {
    // Use custom 'request_path' plugin to allow setting of the path from DruxtJS
    // frontend.
    $info['request_path']['class'] = 'Drupal\druxt\Plugin\Condition\DruxtRequestPath';
    $info['request_path']['provider'] = 'druxt';
  }

}
