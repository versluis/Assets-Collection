<?php 
/************************************/
/*
/* SHORTCODES
/* Jay's Assets Collection
/* @since 1.1
/*
/************************************/

// create your shortcode function
function guru_my_shortcode() {

    // do something here

    $output = '';
    return $output;
}

// [prop_search]: search the items of every pack. js/prop-search.js does the work.
function guru_prop_search_shortcode() {
  wp_enqueue_script('prop-search',
    get_stylesheet_directory_uri() . '/js/prop-search.js',
    array(),
    wp_get_theme()->get('Version'),
    array('in_footer' => true)
  );
  return '<div class="prop-search" data-api="' . esc_url(rest_url('assets-data/v1/props')) . '"><noscript>The prop search needs JavaScript.</noscript></div>';
}
add_shortcode('prop_search', 'guru_prop_search_shortcode');
