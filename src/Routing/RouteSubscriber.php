<?php

namespace Drupal\layout_builder_block_restrictions\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adds role restrictions without replacing Layout Builder's own access checks.
 */
final class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection) {
    $routes = [
      'layout_builder.update_block',
      'layout_builder.move_block_form',
      'layout_builder.move_block',
      'layout_builder.remove_block',
      'layout_builder.remove_section',
    ];
    foreach ($routes as $name) {
      if ($route = $collection->get($name)) {
        $route->setRequirement('_layout_builder_block_restrictions', 'TRUE');
      }
    }
  }

}
