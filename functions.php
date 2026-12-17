<?php /*

  This file is part of a child theme called Assets Collection.
  Functions in this file will be loaded before the parent theme's functions.
  For more information, please read
  https://developer.wordpress.org/themes/advanced-topics/child-themes/

*/

// this code loads the parent's stylesheet (leave it in place unless you know what you're doing)

function your_theme_enqueue_styles() {

    $parent_style = 'parent-style';

    wp_enqueue_style( $parent_style, 
      get_template_directory_uri() . '/style.css'); 

    wp_enqueue_style( 'child-style', 
      get_stylesheet_directory_uri() . '/style.css', 
      array($parent_style), 
      wp_get_theme()->get('Version') 
    );
}

add_action('wp_enqueue_scripts', 'your_theme_enqueue_styles');

// contact-sheet lightbox, only on Asset posts that have contact sheets
function guru_enqueue_asset_lightbox() {
  if (is_singular('assets') && get_post_meta(get_queried_object_id(), 'contact_sheet_ids', true)) {
    wp_enqueue_script('asset-lightbox',
      get_stylesheet_directory_uri() . '/js/asset-lightbox.js',
      array(),
      wp_get_theme()->get('Version'),
      array('in_footer' => true)
    );
  }
}
add_action('wp_enqueue_scripts', 'guru_enqueue_asset_lightbox');

// searchable item list, only on Asset posts that have a manifest
function guru_enqueue_asset_items() {
  if (is_singular('assets') && get_post_meta(get_queried_object_id(), 'manifest_url', true)) {
    wp_enqueue_script('asset-items',
      get_stylesheet_directory_uri() . '/js/asset-items.js',
      array(),
      wp_get_theme()->get('Version'),
      array('in_footer' => true)
    );
  }
}
add_action('wp_enqueue_scripts', 'guru_enqueue_asset_items');

/*  Add your own functions below this line.
  ======================================== */ 

// includes (presentation only - post type, taxonomy and meta live in the Assets Data mu-plugin, see mu-plugins/)
// include plugin_dir_path(__FILE__).'includes/debug.php';
include plugin_dir_path(__FILE__).'includes/meta.php';
include plugin_dir_path(__FILE__).'includes/footer-tweak.php';
include plugin_dir_path(__FILE__).'includes/pull-image.php';
include plugin_dir_path(__FILE__).'includes/product-link.php';
include plugin_dir_path(__FILE__).'includes/shortcodes.php';
include plugin_dir_path(__FILE__).'includes/content-queries.php';
include plugin_dir_path(__FILE__).'includes/archive-queries.php';

// add Asset posts to regular WordPress queries
function guru_add_assets_to_query( $query ) {
  if ( $query->is_archive() && $query->is_main_query() ) {
      $query->set( 'post_type', array('post', 'assets') );
  }
}
if (!is_admin()) {
  add_action( 'pre_get_posts', 'guru_add_assets_to_query' );
}

// make links in the content clickable
function guru_clickable_content ($content){
  $content = make_clickable($content);
  return $content;
}
add_filter ('the_content', 'guru_clickable_content');

