<?php

declare(strict_types=1);

namespace Drupal\druxt\EventSubscriber;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Url;
use Drupal\decoupled_router\EventSubscriber\RouterPathTranslatorSubscriber;
use Drupal\decoupled_router\PathTranslatorEvent;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

/**
 * Event subscriber that processes a path translation with the router info.
 */
class ContactPathTranslatorSubscriber extends RouterPathTranslatorSubscriber {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function onPathTranslation(PathTranslatorEvent $event): void {
    $response = $event->getResponse();
    if (!$this->moduleHandler->moduleExists('contact')) {
      return;
    }

    $path = $event->getPath();
    $path = $this->cleanSubdirInPath($path, $event->getRequest());
    try {
      $match_info = $this->router->match($path);
    }
    catch (ResourceNotFoundException) {
      // If URL is external, we won't perform checks for content in Drupal,
      // but assume that it's working.
      if (UrlHelper::isExternal($path)) {
        $response->setStatusCode(200);
        $response->setData([
          'resolved' => $path,
        ]);
      }
      return;
    }
    catch (MethodNotAllowedException) {
      $response->setStatusCode(403);
      return;
    }

    if ($match_info['_route'] !== 'contact.site_page') {
      return;
    }

    $config = $this->configFactory->get('contact.settings');
    $response->addCacheableDependency($config);
    $entity_type_manager = $this->container->get('entity_type.manager');
    $contact_storage = $entity_type_manager->getStorage('contact_form');
    /** @var \Drupal\Core\Config\Entity\ConfigEntityInterface|null $contact_form */
    $contact_form = $contact_storage->load($config->get('default_form'));
    if (!$contact_form) {
      // The answer changes when the missing form is created.
      $response->addCacheableDependency(
        (new CacheableMetadata())->setCacheTags($contact_storage->getEntityType()->getListCacheTags())
      );
      return;
    }

    $route_name = $match_info[RouteObjectInterface::ROUTE_NAME];
    $resolved_url = Url::fromRoute($route_name, [], ['absolute' => TRUE])->toString(TRUE);
    $response->addCacheableDependency($resolved_url);

    $is_home_path = $this->resolvedPathIsHomePath($resolved_url->getGeneratedUrl());
    $response->addCacheableDependency(
      (new CacheableMetadata())->setCacheContexts(['url.path.is_front'])
    );

    $output = [
      'resolved' => $resolved_url->getGeneratedUrl(),
      'isHomePath' => $is_home_path,
      'entity' => [
        'canonical' => $resolved_url->getGeneratedUrl(),
        'type' => $contact_form->getEntityTypeId(),
        'bundle' => $contact_form->bundle(),
        'id' => $contact_form->id(),
        'uuid' => $contact_form->get('uuid'),
      ],
      'label' => $match_info['_title'],
    ];

    // If the route is JSON API, it means that JSON API is installed and its
    // services can be used.
    if ($this->moduleHandler->moduleExists('jsonapi')) {
      $contact_form_type_id = $contact_form->getEntityTypeId();

      /** @var \Drupal\jsonapi\ResourceType\ResourceTypeRepositoryInterface $rt_repo */
      $rt_repo = $this->container->get('jsonapi.resource_type.repository');
      $rt = $rt_repo->get($contact_form_type_id, $contact_form->bundle());
      $type_name = $rt->getTypeName();
      $jsonapi_base_path = $this->container->getParameter('jsonapi.base_path');
      if (!is_string($jsonapi_base_path)) {
        $jsonapi_base_path = '';
      }
      $entry_point_url = Url::fromRoute('jsonapi.resource_list', [], ['absolute' => TRUE])->toString(TRUE);
      $route_name = sprintf('jsonapi.%s.individual', $type_name);
      $individual = Url::fromRoute(
        $route_name,
        [
          static::getEntityRouteParameterName($route_name, $contact_form_type_id) => $contact_form->uuid(),
        ],
        ['absolute' => TRUE]
      )->toString(TRUE);
      $response->addCacheableDependency($entry_point_url);
      $response->addCacheableDependency($individual);

      $output['jsonapi'] = [
        'individual' => $individual->getGeneratedUrl(),
        'resourceName' => $type_name,
        'pathPrefix' => trim($jsonapi_base_path, '/'),
        'basePath' => $jsonapi_base_path,
        'entryPoint' => $entry_point_url->getGeneratedUrl(),
      ];
      $deprecation_message = 'This property has been deprecated and will be removed in the next version of Decoupled Router. Use @alternative instead.';
      $output['meta'] = [
        'deprecated' => [
          //phpcs:disable
          'jsonapi.pathPrefix' => $this->t($deprecation_message, ['@alternative' => 'basePath']),
        ],
      ];
    }

    $response->addCacheableDependency($contact_form);
    $response->setStatusCode(200);
    $response->setData($output);

    $event->stopPropagation();
  }

}
