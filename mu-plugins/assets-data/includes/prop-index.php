<?php
/************************************/
/*
/* PROP INDEX
/* One search table with the items of every pack, so props can be found across
/* packs. Filled from each pack's manifest whenever its manifest_url changes; the
/* manifest stays the source, so the table can be rebuilt at any time:
/* wp assets-data reindex
/*
/* Search it at /wp-json/assets-data/v1/props?q=popcorn
/*
/************************************/

define('ASSETS_DATA_PROP_TABLE_VERSION', '1');

function assets_data_prop_table()
{
  global $wpdb;
  return $wpdb->prefix . 'asset_props';
}

// lowercase words with a space before each one, so LIKE '% cat%' finds "cat" and "cats" but not "scatter"
function assets_data_prop_words($text)
{
  return ' ' . trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $text)));
}

// create or update the table, then fill it from the manifests already on the site
function assets_data_install_prop_table()
{
  if (ASSETS_DATA_PROP_TABLE_VERSION === get_option('assets_data_prop_table')) {
    return;
  }
  // set first, so parallel requests don't all start indexing
  update_option('assets_data_prop_table', ASSETS_DATA_PROP_TABLE_VERSION);

  global $wpdb;
  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  dbDelta('CREATE TABLE ' . assets_data_prop_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  tier varchar(20) NOT NULL DEFAULT '',
  category varchar(40) NOT NULL DEFAULT '',
  label varchar(191) NOT NULL DEFAULT '',
  names text NOT NULL,
  description text NOT NULL,
  title_words text NOT NULL,
  words text NOT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY tier (tier)
) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';');
  assets_data_reindex_all_props();
}
add_action('admin_init', 'assets_data_install_prop_table');

// the items of a pack's manifest, or an error. Only manifests in this site's media library count.
function assets_data_manifest_items($post_id)
{
  $url = (string) get_post_meta($post_id, 'manifest_url', true);
  $file = '' === $url ? '' : get_attached_file(attachment_url_to_postid($url));
  if (!$file || !is_readable($file)) {
    return new WP_Error('assets_data_no_manifest', 'The manifest is not a file in the media library.');
  }
  $manifest = json_decode((string) file_get_contents($file), true);
  if (!is_array($manifest['items'] ?? null)) {
    return new WP_Error('assets_data_bad_manifest', 'The manifest has no item list.');
  }
  return $manifest['items'];
}

// table rows for a list of items. A prop's low-poly and Nanite (NN) versions share one row.
function assets_data_prop_rows($items)
{
  $rows = array();
  foreach ($items as $n => $item) {
    $name = is_string($item['name'] ?? null) ? $item['name'] : '';
    if ('' === $name) {
      continue;
    }
    $tier = (string) ($item['tier'] ?? '');
    $base = 'prop' === $tier ? preg_replace('/_NN(?=_|$)/', '', $name) : $name . '#' . $n;
    $is_nanite = 'prop' === $tier && $base !== $name;

    $row = $rows[$base] ?? array('names' => array(), 'title' => array(), 'words' => array());
    $row['names'][] = $name;
    $row['title'][] = str_replace('_', ' ', $name) . ' ' . ($item['label'] ?? '');
    $row['words'][] = implode(' ', array(
      $item['description'] ?? '', str_replace('_', ' ', $item['category'] ?? ''), implode(' ', (array) ($item['tags'] ?? array())),
    ));
    // the Nanite version's text wins, like on the contact sheets
    if ($is_nanite || !isset($row['label'])) {
      $row['tier'] = $tier;
      $row['label'] = (string) ($item['label'] ?? '');
      $row['description'] = (string) ($item['description'] ?? '');
      $row['category'] = (string) ($item['category'] ?? '');
    }
    $rows[$base] = $row;
  }
  return $rows;
}

/**
 * Replace a post's rows in the prop table. Without a usable manifest its rows are just removed.
 *
 * @return int|WP_Error number of rows written
 */
function assets_data_index_props($post_id)
{
  global $wpdb;
  $table = assets_data_prop_table();
  $items = ASSETS_DATA_POST_TYPE === get_post_type($post_id) ? assets_data_manifest_items($post_id) : array();

  $wpdb->query('START TRANSACTION');
  $ok = false !== $wpdb->delete($table, array('post_id' => $post_id), array('%d'));
  $written = 0;
  foreach (array_chunk(is_wp_error($items) ? array() : assets_data_prop_rows($items), 200) as $chunk) {
    $values = array();
    foreach ($chunk as $row) {
      $title = assets_data_prop_words(implode(' ', $row['title']));
      array_push($values, $post_id, $row['tier'], $row['category'], mb_substr($row['label'], 0, 191),
        implode(', ', array_unique($row['names'])), $row['description'], $title, $title . assets_data_prop_words(implode(' ', $row['words'])));
    }
    $marks = implode(',', array_fill(0, count($chunk), '(%d,%s,%s,%s,%s,%s,%s,%s)'));
    $ok = $ok && false !== $wpdb->query($wpdb->prepare(
      "INSERT INTO $table (post_id, tier, category, label, names, description, title_words, words) VALUES $marks", $values));
    $written += count($chunk);
  }
  $wpdb->query($ok ? 'COMMIT' : 'ROLLBACK');

  if (!$ok) {
    return new WP_Error('assets_data_index_failed', 'The prop table could not be written; its old rows were kept.');
  }
  return is_wp_error($items) ? $items : $written;
}

function assets_data_reindex_all_props()
{
  global $wpdb;
  $wpdb->query('DELETE FROM ' . assets_data_prop_table());
  $results = array();
  $posts = get_posts(array(
    'post_type' => ASSETS_DATA_POST_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids',
    'meta_query' => array(array('key' => 'manifest_url', 'value' => '', 'compare' => '!=')),
  ));
  foreach ($posts as $post_id) {
    $results[$post_id] = assets_data_index_props($post_id);
  }
  return $results;
}

// keep the table in step with manifest_url, however it's changed (connector, post editor, REST)
function assets_data_manifest_changed($meta_id, $post_id, $meta_key)
{
  if ('manifest_url' === $meta_key && get_option('assets_data_prop_table')) {
    assets_data_index_props($post_id);
  }
}
add_action('added_post_meta', 'assets_data_manifest_changed', 10, 3);
add_action('updated_post_meta', 'assets_data_manifest_changed', 10, 3);
add_action('deleted_post_meta', 'assets_data_manifest_changed', 10, 3);

function assets_data_search_props($request)
{
  global $wpdb;
  $words = array_slice(array_unique(array_filter(explode(' ', assets_data_prop_words($request['q'])), 'strlen')), 0, 8);
  $per_page = 60;
  if (!get_option('assets_data_prop_table') || mb_strlen(implode('', $words)) < 2) {
    return array('total' => 0, 'packs' => 0, 'pages' => 0, 'items' => array());
  }

  $all = array();
  $title = array();
  foreach ($words as $word) {
    $like = '% ' . $wpdb->esc_like($word) . '%';
    $all[] = $wpdb->prepare('p.words LIKE %s', $like);
    $title[] = $wpdb->prepare('p.title_words LIKE %s', $like);
  }
  $from = 'FROM ' . assets_data_prop_table() . " p JOIN {$wpdb->posts} posts ON posts.ID = p.post_id AND posts.post_status = 'publish' AND posts.post_password = ''"
    . ' WHERE ' . implode(' AND ', $all);
  if ('all' !== $request['tier']) {
    $from .= $wpdb->prepare(' AND p.tier = %s', $request['tier']);
  }

  $totals = $wpdb->get_row("SELECT COUNT(*) AS total, COUNT(DISTINCT p.post_id) AS packs $from");
  $rows = $wpdb->get_results("SELECT p.post_id, p.tier, p.category, p.label, p.names, p.description $from ORDER BY ("
    . implode(' AND ', $title) . ') DESC, p.label = \'\', p.label, p.names LIMIT ' . $per_page . ' OFFSET ' . ($per_page * ($request['page'] - 1)));

  $items = array();
  foreach ($rows as $row) {
    $items[] = array(
      'label' => $row->label,
      'names' => explode(', ', $row->names),
      'description' => $row->description,
      'category' => $row->category,
      'tier' => $row->tier,
      'pack' => html_entity_decode(get_the_title($row->post_id), ENT_QUOTES, 'UTF-8'),
      'link' => get_permalink($row->post_id),
    );
  }
  return array(
    'total' => (int) $totals->total,
    'packs' => (int) $totals->packs,
    'pages' => (int) ceil($totals->total / $per_page),
    'items' => $items,
  );
}

add_action('rest_api_init', function () {
  register_rest_route('assets-data/v1', '/props', array(
    'methods' => 'GET',
    'callback' => 'assets_data_search_props',
    'permission_callback' => '__return_true', // same data as the public manifests
    'args' => array(
      'q' => array('type' => 'string', 'required' => true, 'maxLength' => 100),
      'tier' => array('type' => 'string', 'enum' => array('prop', 'material', 'texture', 'helper', 'all'), 'default' => 'prop'),
      'page' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'default' => 1),
    ),
  ));
});

if (defined('WP_CLI') && WP_CLI) {
  WP_CLI::add_command('assets-data reindex', function () {
    delete_option('assets_data_prop_table');
    assets_data_install_prop_table();
    foreach (assets_data_reindex_all_props() as $post_id => $result) {
      WP_CLI::log($post_id . ' ' . get_the_title($post_id) . ': ' . (is_wp_error($result) ? $result->get_error_message() : $result . ' rows'));
    }
  }, array('shortdesc' => 'Rebuild the prop search table from the manifests.'));
}
