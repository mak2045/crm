<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <div class="_buttons tw-mb-4">
                            <?php if (has_permission('automation_engine', '', 'create')) { ?>
                                <a href="<?php echo admin_url('automation_engine/workflow'); ?>" class="btn btn-primary">
                                    <?php echo _l('ae_new_workflow'); ?>
                                </a>
                            <?php } ?>
                        </div>
                        <h4 class="tw-font-semibold tw-mb-3"><?php echo _l('ae_module_name'); ?></h4>
                        <?php if (empty($workflows)) { ?>
                            <p class="text-muted"><?php echo _l('ae_list_empty'); ?></p>
                        <?php } else { ?>
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th><?php echo _l('id'); ?></th>
                                            <th><?php echo _l('ae_name'); ?></th>
                                            <th><?php echo _l('ae_event_type'); ?></th>
                                            <th><?php echo _l('ae_priority'); ?></th>
                                            <th><?php echo _l('ae_active'); ?></th>
                                            <th><?php echo _l('options'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($workflows as $w) { ?>
                                            <tr>
                                                <td><?php echo (int) $w['id']; ?></td>
                                                <td><?php echo html_escape($w['name']); ?></td>
                                                <td><?php echo html_escape($w['event_type']); ?></td>
                                                <td><?php echo (int) $w['priority']; ?></td>
                                                <td><?php echo $w['active'] ? _l('settings_yes') : _l('settings_no'); ?></td>
                                                <td>
                                                    <?php if (has_permission('automation_engine', '', 'view')) { ?>
                                                        <a href="<?php echo admin_url('automation_engine/workflow/' . (int) $w['id']); ?>"><?php echo _l('edit'); ?></a>
                                                    <?php } ?>
                                                    <?php if (has_permission('automation_engine', '', 'delete')) { ?>
                                                        | <a href="<?php echo admin_url('automation_engine/delete/' . (int) $w['id']); ?>"
                                                             class="text-danger _delete"><?php echo _l('delete'); ?></a>
                                                    <?php } ?>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
