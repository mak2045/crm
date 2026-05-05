<?php

defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();

if (!$CI->db->table_exists(db_prefix() . 'ae_workflows')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "ae_workflows` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `priority` int(11) NOT NULL DEFAULT 10,
  `event_type` varchar(64) NOT NULL,
  `event_filter` text,
  `conditions` text,
  `actions` text NOT NULL,
  `addedfrom` int(11) NOT NULL DEFAULT 0,
  `datecreated` datetime NOT NULL,
  `dateupdated` datetime NOT NULL,
  `last_cron_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `active` (`active`),
  KEY `event_type` (`event_type`),
  KEY `priority` (`priority`)
) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ';');
}

if (!$CI->db->table_exists(db_prefix() . 'ae_action_queue')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "ae_action_queue` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `workflow_id` int(11) NOT NULL,
  `next_action_index` int(11) NOT NULL DEFAULT 0,
  `context` longtext NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `attempts` tinyint(4) NOT NULL DEFAULT 0,
  `next_run_at` datetime NOT NULL,
  `last_error` text,
  `datecreated` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `status_next` (`status`,`next_run_at`),
  KEY `workflow_id` (`workflow_id`)
) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ';');
}

if (!$CI->db->table_exists(db_prefix() . 'ae_run_log')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "ae_run_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `workflow_id` int(11) NOT NULL,
  `event` varchar(64) DEFAULT NULL,
  `action_type` varchar(64) DEFAULT NULL,
  `entity_type` varchar(32) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `status` varchar(20) NOT NULL,
  `message` varchar(500) DEFAULT NULL,
  `datecreated` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `workflow_event` (`workflow_id`,`event`),
  KEY `entity` (`entity_type`,`entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ';');
}

$CI->load->helper('email_templates');

if (function_exists('create_email_template')) {
    create_email_template(
        '{automation_subject}',
        '{automation_message}',
        'automation_engine',
        'Automation Engine (generic)',
        'automation-engine-generic',
        1
    );
}
