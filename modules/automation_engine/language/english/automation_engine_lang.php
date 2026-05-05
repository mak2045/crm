<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['ae_module_name']       = 'Automation';
$lang['ae_workflow']         = 'Workflow';
$lang['ae_new_workflow']     = 'New workflow';
$lang['ae_edit_workflow']    = 'Edit workflow';
$lang['ae_name']             = 'Name';
$lang['ae_active']           = 'Active';
$lang['ae_priority']         = 'Priority (lower runs first)';
$lang['ae_event_type']       = 'Trigger';
$lang['ae_event_filter']     = 'Trigger filter (JSON)';
$lang['ae_conditions']       = 'Conditions (JSON array)';
$lang['ae_actions']          = 'Actions (JSON array)';
$lang['ae_save']             = 'Save';
$lang['ae_documentation']   = 'Documentation';
$lang['ae_invalid_json']     = 'Invalid JSON in field: %s';
$lang['ae_actions_required'] = 'At least one action is required.';
$lang['ae_save_failed']      = 'Could not save workflow.';
$lang['ae_list_empty']       = 'No workflows yet.';
$lang['ae_event_lead_created']         = 'Lead created';
$lang['ae_event_lead_status_changed'] = 'Lead status changed';
$lang['ae_event_task_status_changed'] = 'Task status changed';
$lang['ae_event_cron']                 = 'Scheduled (cron interval)';
$lang['ae_help_event_filter'] = 'Examples: restrict lead status changes with {"new_status_ids":[2,3]}; restrict task status with {"status_ids":[5]} (5 = complete in default Perfex). Cron: {"interval_minutes":60}. Optional dedupe: {"dedupe_seconds":300}.';
$lang['ae_help_conditions'] = 'Array of rules, all must pass. Each: {"left":"{lead.status}","op":"=","right":"1"} — operators: =, !=, >, <, >=, <=, in, not_in, empty, not_empty. Left/right can be placeholders or literals.';
$lang['ae_help_actions']     = 'Ordered list. Types: send_email, assign_user, create_task, delay, webhook. See module README on disk or inline examples below.';
