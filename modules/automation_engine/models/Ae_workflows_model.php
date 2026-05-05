<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Ae_workflows_model extends App_Model
{
    public function __construct()
    {
        parent::__construct();
    }

    public function get($id = '')
    {
        if (is_numeric($id)) {
            $this->db->where('id', (int) $id);

            return $this->db->get(db_prefix() . 'ae_workflows')->row();
        }

        return $this->db->get(db_prefix() . 'ae_workflows')->result_array();
    }

    /**
     * @param string $eventType
     * @return array
     */
    public function get_active_by_event($eventType)
    {
        $this->db->where('active', 1);
        $this->db->where('event_type', $eventType);
        $this->db->order_by('priority', 'asc');
        $this->db->order_by('id', 'asc');

        return $this->db->get(db_prefix() . 'ae_workflows')->result_array();
    }

    /**
     * @param array $data
     * @return int|false
     */
    public function add($data)
    {
        $data['datecreated'] = date('Y-m-d H:i:s');
        $data['dateupdated'] = $data['datecreated'];
        $this->db->insert(db_prefix() . 'ae_workflows', $data);

        return $this->db->insert_id() ?: false;
    }

    /**
     * @param array $data
     * @param int   $id
     * @return bool
     */
    public function update($data, $id)
    {
        $data['dateupdated'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id);

        return $this->db->update(db_prefix() . 'ae_workflows', $data);
    }

    /**
     * @param int $id
     * @return bool
     */
    public function delete($id)
    {
        $this->db->where('id', (int) $id);

        return $this->db->delete(db_prefix() . 'ae_workflows');
    }

    /**
     * @param int $workflowId
     * @return bool
     */
    public function touch_cron($workflowId)
    {
        $this->db->where('id', (int) $workflowId);

        return $this->db->update(db_prefix() . 'ae_workflows', [
            'last_cron_at' => date('Y-m-d H:i:s'),
            'dateupdated'  => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array $row
     * @return int|false
     */
    public function enqueue($row)
    {
        if (!isset($row['datecreated'])) {
            $row['datecreated'] = date('Y-m-d H:i:s');
        }
        $this->db->insert(db_prefix() . 'ae_action_queue', $row);

        return $this->db->insert_id() ?: false;
    }

    /**
     * @param int $limit
     * @return array
     */
    public function get_due_queue($limit = 50)
    {
        $now = date('Y-m-d H:i:s');
        $this->db->where('status', 'pending');
        $this->db->where('next_run_at <=', $now);
        $this->db->order_by('next_run_at', 'asc');
        $this->db->limit((int) $limit);

        return $this->db->get(db_prefix() . 'ae_action_queue')->result_array();
    }

    /**
     * @param int    $id
     * @param array  $data
     * @return bool
     */
    public function update_queue($id, $data)
    {
        $this->db->where('id', (int) $id);

        return $this->db->update(db_prefix() . 'ae_action_queue', $data);
    }

    /**
     * @param int $workflowId
     * @param string $event
     * @param string $entityType
     * @param int|null $entityId
     * @param string $status
     * @param string|null $message
     */
    public function log_run($workflowId, $event, $entityType, $entityId, $status, $message = null)
    {
        $this->db->insert(db_prefix() . 'ae_run_log', [
            'workflow_id' => (int) $workflowId,
            'event'       => (string) $event,
            'entity_type' => (string) $entityType,
            'entity_id'   => $entityId !== null ? (int) $entityId : null,
            'status'      => (string) $status,
            'message'     => $message !== null ? substr((string) $message, 0, 500) : null,
            'datecreated' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param int    $workflowId
     * @param string $entityType
     * @param int    $entityId
     * @param int    $sinceSeconds
     * @return bool
     */
    public function was_recent_run($workflowId, $entityType, $entityId, $sinceSeconds)
    {
        $since = date('Y-m-d H:i:s', time() - (int) $sinceSeconds);
        $this->db->where('workflow_id', (int) $workflowId);
        $this->db->where('entity_type', (string) $entityType);
        $this->db->where('entity_id', (int) $entityId);
        $this->db->where('datecreated >=', $since);

        return $this->db->count_all_results(db_prefix() . 'ae_run_log') > 0;
    }
}
