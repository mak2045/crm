<?php

defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();

if ($CI->db->table_exists(db_prefix() . 'ae_action_queue')) {
    $CI->db->query('DROP TABLE `' . db_prefix() . 'ae_action_queue`');
}

if ($CI->db->table_exists(db_prefix() . 'ae_run_log')) {
    $CI->db->query('DROP TABLE `' . db_prefix() . 'ae_run_log`');
}

if ($CI->db->table_exists(db_prefix() . 'ae_workflows')) {
    $CI->db->query('DROP TABLE `' . db_prefix() . 'ae_workflows`');
}

$CI->db->where('slug', 'automation-engine-generic');
$CI->db->delete(db_prefix() . 'emailtemplates');

