<?php
/************************************/
/*
/* WAREHOUSE TAXONOMY
/* Which of our own warehouse projects holds a local copy of an asset pack.
/* A pack without a warehouse hasn't been converted yet. The Assets list in
/* wp-admin can be filtered by marketplace and warehouse, so it can answer
/* "which Fab packs are still to do?"
/*
/************************************/

function assets_data_register_warehouse_tax()
{
  register_taxonomy('warehouse', array(ASSETS_DATA_POST_TYPE), array(
    'labels' => array(
      'name' => 'Warehouses',
      'singular_name' => 'Warehouse',
      'search_items' => 'Search Warehouses',
      'all_items' => 'All Warehouses',
      'edit_item' => 'Edit Warehouse',
      'update_item' => 'Update Warehouse',
      'add_new_item' => 'Add New Warehouse',
      'new_item_name' => 'New Warehouse Name',
      'menu_name' => 'Warehouses',
    ),
    'hierarchical' => true, // tick boxes in the editor, like Marketplace
    'show_ui' => true,
    'show_admin_column' => true,
    'query_var' => true,
    'rewrite' => array('slug' => 'warehouse'),
    'show_in_rest' => true,
  ));

  // the new /warehouse/ addresses need the permalink rules rebuilt once
  if ('1' !== get_option('assets_data_warehouse_rules')) {
    update_option('assets_data_warehouse_rules', '1');
    add_action('wp_loaded', 'flush_rewrite_rules');
  }
}
add_action('init', 'assets_data_register_warehouse_tax');

// names of the warehouses a pack is in
function assets_data_warehouses($post_id)
{
  $names = wp_get_object_terms($post_id, 'warehouse', array('fields' => 'names'));
  return is_wp_error($names) ? array() : array_map(function ($name) {
    return html_entity_decode($name, ENT_QUOTES, 'UTF-8');
  }, $names);
}

/**
 * Put a pack in exactly one warehouse, creating it if it's new. An empty name takes the pack out.
 *
 * @return true|WP_Error
 */
function assets_data_set_warehouse($post_id, $name)
{
  $name = sanitize_text_field((string) $name);
  $terms = array();
  if ('' !== $name) {
    $term = term_exists($name, 'warehouse') ?: wp_insert_term($name, 'warehouse');
    if (is_wp_error($term)) {
      return $term;
    }
    $terms[] = (int) $term['term_id'];
  }
  $result = wp_set_object_terms($post_id, $terms, 'warehouse');
  return is_wp_error($result) ? $result : true;
}

// marketplace and warehouse dropdowns above the Assets list
add_action('restrict_manage_posts', function ($post_type) {
  if (ASSETS_DATA_POST_TYPE !== $post_type) {
    return;
  }
  foreach (array('marketplace' => 'All marketplaces', 'warehouse' => 'All warehouses') as $taxonomy => $all) {
    wp_dropdown_categories(array(
      'taxonomy' => $taxonomy,
      'name' => $taxonomy,
      'value_field' => 'slug',
      'selected' => sanitize_title(wp_unslash($_GET[$taxonomy] ?? '')),
      'show_option_all' => 'warehouse' === $taxonomy ? '' : $all,
      'show_option_none' => 'warehouse' === $taxonomy ? $all : '',
      'option_none_value' => '',
      'hide_empty' => false,
      'hierarchical' => true,
      'orderby' => 'name',
    ));
  }
  printf('<label style="float:left;margin:6px 8px 0 0"><input type="checkbox" name="no_warehouse" value="1" %s> Not in a warehouse yet</label>',
    checked(!empty($_GET['no_warehouse']), true, false));
});

add_action('pre_get_posts', function ($query) {
  if (!is_admin() || !$query->is_main_query() || ASSETS_DATA_POST_TYPE !== $query->get('post_type') || empty($_GET['no_warehouse'])) {
    return;
  }
  $query->set('warehouse', ''); // "not in a warehouse" wins over a chosen warehouse
  $tax_query = (array) $query->get('tax_query');
  $tax_query[] = array('taxonomy' => 'warehouse', 'operator' => 'NOT EXISTS');
  $query->set('tax_query', array_filter($tax_query));
});
