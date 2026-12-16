<?php
/************************************/
/*
/* MANIFEST UPLOADS
/* WordPress rejects .json files by default. Pack manifests live in the media
/* library, attached to their Asset post, so Editors and Administrators may
/* upload them - and only if the file really is JSON.
/*
/************************************/

// roles that can edit other people's posts: Editor and Administrator
function assets_data_can_upload_manifests($user = null)
{
  return $user ? user_can($user, 'edit_others_posts') : current_user_can('edit_others_posts');
}

function assets_data_allow_json_mime($mimes, $user = null)
{
  if (assets_data_can_upload_manifests($user)) {
    $mimes['json'] = 'application/json';
  }
  return $mimes;
}
add_filter('upload_mimes', 'assets_data_allow_json_mime', 10, 2);

// Servers disagree on what a JSON file looks like (application/json or text/plain), and
// WordPress refuses text/plain for anything but a few extensions. So decide by parsing it.
function assets_data_check_json_file($data, $file, $filename, $mimes)
{
  if ('json' !== strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
    return $data;
  }

  $allowed = is_array($mimes) ? $mimes : get_allowed_mime_types();
  $valid = isset($allowed['json'])
    && is_readable($file)
    && is_array(json_decode((string) file_get_contents($file), true));

  return array(
    'ext' => $valid ? 'json' : false,
    'type' => $valid ? 'application/json' : false,
    'proper_filename' => false,
  );
}
add_filter('wp_check_filetype_and_ext', 'assets_data_check_json_file', 10, 4);
