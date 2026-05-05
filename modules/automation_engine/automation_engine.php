<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Automation Engine
Description: Event-driven workflows (triggers, conditions, actions) for leads and tasks.
Version: 1.0.0
Requires at least: 2.3.*
*/

define('AE_MODULE_NAME', 'automation_engine');

register_activation_hook(AE_MODULE_NAME, 'ae_module_activation_hook');
register_language_files(AE_MODULE_NAME, [AE_MODULE_NAME]);

hooks()->add_action('admin_init', 'ae_module_permissions');
hooks()->add_action('admin_init', 'ae_module_init_menu_items');

hooks()->add_action('lead_created', 'ae_hook_lead_created', 50);
hooks()->add_action('lead_status_changed', 'ae_hook_lead_status_changed', 50);
hooks()->add_action('task_status_changed', 'ae_hook_task_status_changed', 50);

register_cron_task('ae_cron_runner');

/**
 * @param int $leadId
 */
function ae_hook_lead_created($leadId)
{
    ae_engine_dispatch('lead_created', ['lead_id' => (int) $leadId]);
}

/**
 * @param array $payload
 */
function ae_hook_lead_status_changed($payload)
{
    ae_engine_dispatch('lead_status_changed', [
        'lead_id'    => (int) ($payload['lead_id'] ?? 0),
        'old_status' => $payload['old_status'] ?? null,
        'new_status' => $payload['new_status'] ?? null,
    ]);
}

/**
 * @param array $payload
 */
function ae_hook_task_status_changed($payload)
{
    ae_engine_dispatch('task_status_changed', [
        'task_id' => (int) ($payload['task_id'] ?? 0),
        'status'  => $payload['status'] ?? null,
    ]);
}

function ae_cron_runner()
{
    $CI = &get_instance();
    if (!$CI->db->table_exists(db_prefix() . 'ae_workflows')) {
        return;
    }
    $CI->load->library('automation_engine/ae_engine');
    $CI->ae_engine->process_due_cron_workflows();
    $CI->ae_engine->process_queue(50);
}

/**
 * @param string $event
 * @param array  $payload
 */
function ae_engine_dispatch($event, array $payload)
{
    $CI = &get_instance();
    if (!$CI->db->table_exists(db_prefix() . 'ae_workflows')) {
        return;
    }
    $CI->load->library('automation_engine/ae_engine');
    $CI->ae_engine->dispatch($event, $payload);
}

function ae_module_activation_hook()
{
    $CI = &get_instance();
    require_once __DIR__ . '/install.php';
}

function ae_module_permissions()
{
    $capabilities = [
        'capabilities' => [
            'view'   => _l('permission_view') . '(' . _l('permission_global') . ')',
            'create' => _l('permission_create'),
            'edit'   => _l('permission_edit'),
            'delete' => _l('permission_delete'),
        ],
    ];

    register_staff_capabilities('automation_engine', $capabilities, _l('ae_module_name'));
}

function ae_module_init_menu_items()
{
    $CI = &get_instance();

    if (has_permission('automation_engine', '', 'view')) {
        $CI->app_menu->add_sidebar_children_item('utilities', [
            'slug'     => 'automation-engine',
            'name'     => _l('ae_module_name'),
            'href'     => admin_url('automation_engine'),
            'position' => 26,
        ]);
    }
}
