<?php

declare(strict_types=1);

namespace Drupal\druxt\Hook;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ConfigInstallerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\druxt\Plugin\Condition\DruxtRequestPath;
use Drupal\jsonapi\JsonApiFilter;

/**
 * Hook implementations for druxt.
 */
class DruxtHooks {

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly ConfigInstallerInterface $configInstaller,
    protected readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Implements hook_entity_access().
   */
  #[Hook('entity_access')]
  public function entityAccess(EntityInterface $entity, string $operation, AccountInterface $account): AccessResult {
    $access = druxt_access_check($account) ? AccessResult::allowed() : AccessResult::neutral();

    // The answer was read from the resource list, so anything that caches it
    // has to be invalidated when that list changes. While the list was
    // hardcoded there was nothing to depend on. It also depends on whether
    // the account has the Druxt permission.
    return $access
      ->cachePerPermissions()
      ->addCacheableDependency($this->configFactory->get('druxt.settings'));
  }

  /**
   * Implements hook_entity_bundle_create().
   */
  #[Hook('entity_bundle_create')]
  public function entityBundleCreate(string $entity_type_id, string $bundle): void {
    if ($this->configInstaller->isSyncing()) {
      return;
    }
    druxt_ensure_entity_view_display($entity_type_id, $bundle);
  }

  /**
   * Implements hook_jsonapi_entity_filter_access().
   *
   * @return array<string, \Drupal\Core\Access\AccessResultInterface>|null
   *   The filter access results, or NULL when the account has no Druxt access.
   */
  #[Hook('jsonapi_entity_filter_access')]
  public function jsonapiEntityFilterAccess(EntityTypeInterface $entity_type, AccountInterface $account): ?array {
    if (!druxt_access_check($account)) {
      return NULL;
    }

    // @phpstan-ignore class.notFound (Only core 11.3 and later have this class. DeprecationHelper does not call it on an older core.)
    $jsonapi_filter = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.3.0', fn(): string => JsonApiFilter::AMONG_ALL, fn() => JSONAPI_FILTER_AMONG_ALL);
    return [
      $jsonapi_filter => AccessResult::allowed()
        ->cachePerPermissions()
        ->addCacheableDependency($this->configFactory->get('druxt.settings')),
    ];
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * @return array<string, array<string, mixed>>
   *   The status report entries.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $this->moduleHandler->loadInclude('druxt', 'install');
    return druxt_requirements('runtime');
  }

  /**
   * Implements hook_update_requirements().
   *
   * @return array<string, array<string, mixed>>
   *   The update page entries.
   */
  #[Hook('update_requirements')]
  public function updateRequirements(): array {
    $this->moduleHandler->loadInclude('druxt', 'install');
    return druxt_requirements('update');
  }

  /**
   * Implements hook_condition_info_alter().
   *
   * @param array<string, array<string, mixed>> $info
   *   The condition plugin definitions, keyed by plugin ID.
   */
  #[Hook('condition_info_alter')]
  public function conditionInfoAlter(array &$info): void {
    // Use custom 'request_path' plugin to allow setting of the path from
    // DruxtJS frontend.
    $info['request_path']['class'] = DruxtRequestPath::class;
    $info['request_path']['provider'] = 'druxt';
  }

}
