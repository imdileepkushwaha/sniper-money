<?php
/**
 * DB credentials — managed by Super Admin → Settings → Online & Offline DB.
 * Do not commit real production secrets to public repos.
 */
return array (
  'mode' => 'auto',
  'online' => 
  array (
    'host' => 'localhost',
    'port' => '3306',
    'name' => 'snipermoney_db',
    'user' => 'snipermoney_db',
    'pass' => 'iu9^09tuNBc!Pysp',
  ),
  'offline' => 
  array (
    'host' => 'localhost',
    'port' => '3306',
    'name' => 'snipermoney_db',
    'user' => 'root',
    'pass' => '',
  ),
);
