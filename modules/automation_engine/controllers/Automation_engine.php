<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Automation_engine extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('ae_workflows_model');
    }

    public function index()
    {
        if (!has_permission('automation_engine', '', 'view')) {
            access_denied('automation_engine');
        }

        $data['workflows'] = $this->ae_workflows_model->get();
        $data['title']    = _l('ae_module_name');
        $this->load->view('manage', $data);
    }

    public function workflow($id = '')
    {
        if (!has_permission('automation_engine', '', 'view')) {
            access_denied('automation_engine');
        }

        if ($this->input->post()) {
            if ($id === '') {
                if (!has_permission('automation_engine', '', 'create')) {
                    access_denied('automation_engine');
                }
            } else {
                if (!has_permission('automation_engine', '', 'edit')) {
                    access_denied('automation_engine');
                }
            }

            $name   = trim((string) $this->input->post('name'));
            $event  = (string) $this->input->post('event_type');
            $active = $this->input->post('active') ? 1 : 0;

            $priority = (int) $this->input->post('priority');
            if ($priority < 0) {
                $priority = 10;
            }

            $event_filter = $this->input->post('event_filter', false);
            $conditions   = $this->input->post('conditions', false);
            $actions      = $this->input->post('actions', false);

            $ef = $this->validate_json_field($event_filter, 'event_filter');
            if ($ef === false) {
                set_alert('danger', _l('ae_invalid_json', 'event_filter'));
                redirect(admin_url('automation_engine/workflow/' . $id));
            }
            $cd = $this->validate_json_field($conditions, 'conditions');
            if ($cd === false) {
                set_alert('danger', _l('ae_invalid_json', 'conditions'));
                redirect(admin_url('automation_engine/workflow/' . $id));
            }
            $ac = $this->validate_json_field($actions, 'actions');
            if ($ac === false) {
                set_alert('danger', _l('ae_invalid_json', 'actions'));
                redirect(admin_url('automation_engine/workflow/' . $id));
            }

            if ($ac === '[]' || $ac === '') {
                set_alert('danger', _l('ae_actions_required'));
                redirect(admin_url('automation_engine/workflow/' . $id));
            }

            $save = [
                'name'         => $name !== '' ? $name : 'Workflow',
                'active'       => $active,
                'priority'     => $priority,
                'event_type'   => $event,
                'event_filter' => $ef,
                'conditions'   => $cd,
                'actions'      => $ac,
            ];

            if ($id === '') {
                $save['addedfrom'] = get_staff_user_id();
                $newId             = $this->ae_workflows_model->add($save);
                if ($newId) {
                    set_alert('success', _l('added_successfully', _l('ae_workflow')));
                    redirect(admin_url('automation_engine/workflow/' . $newId));
                }
                set_alert('danger', _l('ae_save_failed'));
                redirect(admin_url('automation_engine/workflow'));
            }

            $this->ae_workflows_model->update($save, $id);
            set_alert('success', _l('updated_successfully', _l('ae_workflow')));
            redirect(admin_url('automation_engine/workflow/' . $id));
        }

        if ($id === '') {
            if (!has_permission('automation_engine', '', 'create')) {
                access_denied('automation_engine');
            }
            $data['title'] = _l('ae_new_workflow');
        } else {
            $data['workflow'] = $this->ae_workflows_model->get($id);
            if (!$data['workflow']) {
                show_404();
            }
            $data['title'] = _l('ae_edit_workflow');
        }

        $this->load->model('leads_model');
        $data['statuses'] = $this->leads_model->get_status();

        $this->load->model('tasks_model');
        $data['task_statuses'] = $this->tasks_model->get_statuses();

        $this->load->view('workflow_form', $data);
    }

    public function delete($id)
    {
        if (!has_permission('automation_engine', '', 'delete')) {
            access_denied('automation_engine');
        }
        $id = (int) $id;
        if ($id < 1) {
            redirect(admin_url('automation_engine'));
        }
        $this->ae_workflows_model->delete($id);
        $this->db->where('workflow_id', $id);
        $this->db->delete(db_prefix() . 'ae_action_queue');
        $this->db->where('workflow_id', $id);
        $this->db->delete(db_prefix() . 'ae_run_log');
        set_alert('success', _l('deleted', _l('ae_workflow')));
        redirect(admin_url('automation_engine'));
    }

    /**
     * @param string|false $raw
     * @param string       $label
     * @return string|false normalized JSON string or false on error
     */
    protected function validate_json_field($raw, $label)
    {
        if ($raw === null || (string) $raw === '') {
            if ($label === 'conditions' || $label === 'actions') {
                return $label === 'actions' ? false : '[]';
            }

            return '{}';
        }
        $decoded = json_decode((string) $raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }
        if ($label === 'actions' && (!is_array($decoded) || count($decoded) === 0)) {
            return false;
        }

        return (string) json_encode($decoded, JSON_UNESCAPED_UNICODE);
    }
}
