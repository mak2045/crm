<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<?php
$is_edit = isset($workflow) && $workflow;
$name = $is_edit ? $workflow->name : '';
$active = $is_edit ? (int) $workflow->active : 1;
$priority = $is_edit ? (int) $workflow->priority : 10;
$event_type = $is_edit ? $workflow->event_type : 'lead_created';
$event_filter = $is_edit ? $workflow->event_filter : '{}';
$conditions = $is_edit ? $workflow->conditions : '[]';
$actions = $is_edit ? $workflow->actions : '[
  {
    "type": "send_email",
    "to": "lead_email",
    "subject": "Hello {lead.name}",
    "body": "<p>Lead status or task automation fired.</p>"
  }
]';
if ($is_edit && $event_filter) {
    $d = json_decode($event_filter, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $event_filter = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
if ($is_edit && $conditions) {
    $d = json_decode($conditions, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $conditions = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
if ($is_edit && $actions) {
    $d = json_decode($actions, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $actions = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-10 col-md-offset-1">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4 class="tw-font-semibold tw-mb-3"><?php echo html_escape($title); ?></h4>
                        <?php echo form_open(admin_url('automation_engine/workflow' . ($is_edit ? '/' . (int) $workflow->id : ''))); ?>
                        <div class="form-group">
                            <label><?php echo _l('ae_name'); ?></label>
                            <input type="text" name="name" class="form-control" required value="<?php echo html_escape($name); ?>">
                        </div>
                        <div class="form-group">
                            <label><?php echo _l('ae_priority'); ?></label>
                            <input type="number" name="priority" class="form-control" value="<?php echo (int) $priority; ?>">
                        </div>
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="active" value="1" <?php echo $active ? 'checked' : ''; ?>>
                                <?php echo _l('ae_active'); ?>
                            </label>
                        </div>
                        <div class="form-group">
                            <label><?php echo _l('ae_event_type'); ?></label>
                            <select name="event_type" class="form-control selectpicker">
                                <option value="lead_created" <?php echo $event_type === 'lead_created' ? 'selected' : ''; ?>><?php echo _l('ae_event_lead_created'); ?></option>
                                <option value="lead_status_changed" <?php echo $event_type === 'lead_status_changed' ? 'selected' : ''; ?>><?php echo _l('ae_event_lead_status_changed'); ?></option>
                                <option value="task_status_changed" <?php echo $event_type === 'task_status_changed' ? 'selected' : ''; ?>><?php echo _l('ae_event_task_status_changed'); ?></option>
                                <option value="cron" <?php echo $event_type === 'cron' ? 'selected' : ''; ?>><?php echo _l('ae_event_cron'); ?></option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><?php echo _l('ae_event_filter'); ?></label>
                            <textarea name="event_filter" class="form-control" rows="5" spellcheck="false"><?php echo html_escape($event_filter); ?></textarea>
                            <p class="text-muted small tw-mt-1"><?php echo _l('ae_help_event_filter'); ?></p>
                            <?php if (!empty($statuses)) { ?>
                                <p class="text-muted small"><?php echo _l('leads'); ?> status IDs:
                                    <?php foreach ($statuses as $s) {
                                        echo '<code>' . (int) $s['id'] . '</code>=' . html_escape($s['name']) . ' &nbsp;';
                                    } ?>
                                </p>
                            <?php } ?>
                            <?php if (!empty($task_statuses)) { ?>
                                <p class="text-muted small"><?php echo _l('tasks'); ?> status IDs:
                                    <?php foreach ($task_statuses as $s) {
                                        echo '<code>' . (int) $s['id'] . '</code>=' . html_escape($s['name']) . ' &nbsp;';
                                    } ?>
                                </p>
                            <?php } ?>
                        </div>
                        <div class="form-group">
                            <label><?php echo _l('ae_conditions'); ?></label>
                            <textarea name="conditions" class="form-control" rows="8" spellcheck="false"><?php echo html_escape($conditions); ?></textarea>
                            <p class="text-muted small tw-mt-1"><?php echo _l('ae_help_conditions'); ?></p>
                        </div>
                        <div class="form-group">
                            <label><?php echo _l('ae_actions'); ?></label>
                            <textarea name="actions" class="form-control" rows="14" spellcheck="false"><?php echo html_escape($actions); ?></textarea>
                            <p class="text-muted small tw-mt-1"><?php echo _l('ae_help_actions'); ?></p>
                            <pre class="small tw-bg-neutral-50 tw-p-2">assign_user: {"type":"assign_user","entity":"lead","staff_id":1}
create_task: {"type":"create_task","name":"Follow up {lead.name}","rel_type":"lead","rel_id_from":"{lead.id}","assignees":[1],"startdate":"today","duedate":"+7 days"}
delay: {"type":"delay","minutes":10}
webhook: {"type":"webhook","url":"https://example.com/hook","method":"POST","include_context":true,"secret":"optional-shared-secret"}</pre>
                        </div>
                        <button type="submit" class="btn btn-primary"><?php echo _l('ae_save'); ?></button>
                        <a href="<?php echo admin_url('automation_engine'); ?>" class="btn btn-default"><?php echo _l('cancel'); ?></a>
                        <?php echo form_close(); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
