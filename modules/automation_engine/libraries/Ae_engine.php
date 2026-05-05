<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Ae_engine
{
    /** @var CI_Controller */
    protected $ci;

    /** @var int */
    protected static $dispatchDepth = 0;

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ci->load->model('automation_engine/ae_workflows_model');
    }

    /**
     * Entry point from application hooks.
     *
     * @param string $event
     * @param array  $payload
     */
    public function dispatch($event, array $payload)
    {
        if (self::$dispatchDepth > 6) {
            return;
        }
        self::$dispatchDepth++;

        try {
            $workflows = $this->ci->ae_workflows_model->get_active_by_event($event);
            if (empty($workflows)) {
                return;
            }

            $context = $this->build_context($event, $payload);
            if ($context === null) {
                return;
            }

            foreach ($workflows as $wf) {
                $this->maybe_enqueue_workflow($wf, $event, $context, $payload);
            }

            $this->process_queue(25);
        } finally {
            self::$dispatchDepth--;
        }
    }

    /**
     * Cron-type workflows (event_type = cron).
     */
    public function process_due_cron_workflows()
    {
        $workflows = $this->ci->ae_workflows_model->get_active_by_event('cron');
        $now       = time();

        foreach ($workflows as $wf) {
            $filter = $this->decode_json($wf['event_filter'], []);
            $mins   = isset($filter['interval_minutes']) ? (int) $filter['interval_minutes'] : 60;
            $mins   = max(5, min(1440, $mins));

            $last = !empty($wf['last_cron_at']) ? strtotime($wf['last_cron_at']) : 0;
            if ($last && ($now - $last) < ($mins * 60)) {
                continue;
            }

            $ctx = [
                'trigger' => [
                    'event' => 'cron',
                ],
                'lead'    => null,
                'task'    => null,
            ];

            if ($this->conditions_pass($wf, $ctx)) {
                $this->ci->ae_workflows_model->enqueue([
                    'workflow_id'       => (int) $wf['id'],
                    'next_action_index' => 0,
                    'context'           => json_encode($ctx),
                    'status'            => 'pending',
                    'attempts'          => 0,
                    'next_run_at'       => date('Y-m-d H:i:s'),
                ]);
            }

            $this->ci->ae_workflows_model->touch_cron($wf['id']);
        }
    }

    /**
     * @param int $limit
     */
    public function process_queue($limit = 50)
    {
        $rows = $this->ci->ae_workflows_model->get_due_queue($limit);
        foreach ($rows as $row) {
            $this->ci->ae_workflows_model->update_queue($row['id'], ['status' => 'processing']);

            $wf = $this->ci->ae_workflows_model->get($row['workflow_id']);
            if (!$wf || !(int) $wf->active) {
                $this->ci->ae_workflows_model->update_queue($row['id'], [
                    'status'     => 'cancelled',
                    'last_error' => 'Workflow missing or inactive',
                ]);
                continue;
            }

            $actions = $this->decode_json($wf->actions, []);
            if (!is_array($actions) || $actions === []) {
                $this->ci->ae_workflows_model->update_queue($row['id'], ['status' => 'done']);
                continue;
            }

            $context = json_decode($row['context'], true);
            if (!is_array($context)) {
                $context = [];
            }

            $idx = (int) $row['next_action_index'];
            $ok  = $this->run_actions_from($wf, $actions, $idx, $context, $row);

            if ($ok === 'waiting') {
                continue;
            }
            if ($ok === true) {
                $this->ci->ae_workflows_model->update_queue($row['id'], ['status' => 'done', 'last_error' => null]);
            } else {
                $this->ci->ae_workflows_model->update_queue($row['id'], [
                    'status'     => 'failed',
                    'last_error' => is_string($ok) ? $ok : 'Action failed',
                ]);
            }
        }
    }

    /**
     * @param object $wf
     * @param array  $actions
     * @param int    $startIndex
     * @param array  $context
     * @param array $queueRow
     * @return true|string|'waiting'
     */
    protected function run_actions_from($wf, array $actions, $startIndex, array $context, array $queueRow)
    {
        $queueId = (int) $queueRow['id'];
        $wfId    = is_object($wf) ? (int) $wf->id : (int) $wf['id'];
        $n       = count($actions);
        for ($i = $startIndex; $i < $n; $i++) {
            $action = isset($actions[$i]) && is_array($actions[$i]) ? $actions[$i] : [];
            $type   = isset($action['type']) ? $action['type'] : '';

            if ($type === 'delay') {
                $minutes = isset($action['minutes']) ? (int) $action['minutes'] : 5;
                $minutes = max(1, min(10080, $minutes));
                $when    = date('Y-m-d H:i:s', strtotime('+' . $minutes . ' minutes'));
                $this->ci->ae_workflows_model->update_queue($queueId, [
                    'next_action_index' => $i + 1,
                    'next_run_at'       => $when,
                    'status'            => 'pending',
                ]);

                return 'waiting';
            }

            if ($type === 'webhook') {
                $err = $this->action_webhook($action, $context);
                if ($err !== true) {
                    $attempts = (int) $queueRow['attempts'] + 1;
                    $this->ci->ae_workflows_model->update_queue($queueId, [
                        'attempts'    => $attempts,
                        'last_error'  => $err,
                        'status'      => $attempts >= 5 ? 'failed' : 'pending',
                        'next_run_at' => date('Y-m-d H:i:s', strtotime('+5 minutes')),
                    ]);

                    return $attempts >= 5 ? $err : 'waiting';
                }
                
                $this->ci->db->insert(db_prefix() . 'ae_run_log', [
                    'workflow_id' => $wfId,
                    'action_type' => $type,
                    'status'      => 'success',
                    'message'     => 'Webhook sent successfully',
                    'datecreated' => date('Y-m-d H:i:s'),
                ]);
                
                continue;
            }

            $err = $this->run_single_sync_action($type, $action, $context);
            if ($err !== true) {
                return $err;
            }
            
            $msg = ucfirst(str_replace('_', ' ', $type)) . ' executed successfully';
            if ($type === 'create_task') {
                $msg = 'Task created successfully';
            }
            $this->ci->db->insert(db_prefix() . 'ae_run_log', [
                'workflow_id' => $wfId,
                'action_type' => $type,
                'status'      => 'success',
                'message'     => $msg,
                'datecreated' => date('Y-m-d H:i:s'),
            ]);
        }

        return true;
    }

    /**
     * @param string $type
     * @param array  $action
     * @param array  $context
     * @return true|string error message
     */
    protected function run_single_sync_action($type, array $action, array $context)
    {
        if ($type === 'send_email') {
            return $this->action_send_email($action, $context);
        }
        if ($type === 'assign_user') {
            return $this->action_assign_user($action, $context);
        }
        if ($type === 'create_task') {
            return $this->action_create_task($action, $context);
        }

        if ($type === '' || $type === 'delay' || $type === 'webhook') {
            return true;
        }

        return 'Unknown action type: ' . $type;
    }

    /**
     * @param array $wf
     * @param string $event
     * @param array $context
     * @param array $payload
     */
    protected function maybe_enqueue_workflow($wf, $event, array $context, array $payload)
    {
        if (!$this->event_filter_matches($wf, $event, $payload)) {
            return;
        }

        if (!$this->conditions_pass($wf, $context)) {
            $this->log_entity($wf['id'], $event, $context, 'skipped', 'Conditions not met');
            return;
        }

        $filter = $this->decode_json($wf['event_filter'], []);
        if (!empty($filter['dedupe_seconds'])) {
            $sec = (int) $filter['dedupe_seconds'];
            $ent = $this->infer_entity($context);
            if ($ent && $this->ci->ae_workflows_model->was_recent_run($wf['id'], $ent['type'], $ent['id'], $sec)) {
                $this->log_entity($wf['id'], $event, $context, 'skipped', 'Dedupe window');
                return;
            }
        }

        $this->ci->ae_workflows_model->enqueue([
            'workflow_id'       => (int) $wf['id'],
            'next_action_index' => 0,
            'context'           => json_encode($context),
            'status'            => 'pending',
            'attempts'          => 0,
            'next_run_at'       => date('Y-m-d H:i:s'),
        ]);

        $this->log_entity($wf['id'], $event, $context, 'queued', null);
    }

    /**
     * @param array $wf
     * @param string $event
     * @param array $payload
     * @return bool
     */
    protected function event_filter_matches($wf, $event, array $payload)
    {
        $filter = $this->decode_json($wf['event_filter'], []);

        if ($event === 'lead_status_changed') {
            if (!empty($filter['new_status_ids']) && is_array($filter['new_status_ids'])) {
                $nid = isset($payload['new_status']) ? (int) $payload['new_status'] : 0;
                if (!in_array($nid, array_map('intval', $filter['new_status_ids']), true)) {
                    return false;
                }
            }
        }

        if ($event === 'task_status_changed') {
            $sid = isset($payload['status']) ? (int) $payload['status'] : 0;
            if (isset($filter['status_ids']) && is_array($filter['status_ids']) && count($filter['status_ids']) > 0) {
                if (!in_array($sid, array_map('intval', $filter['status_ids']), true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param object|array $wf
     * @param array        $context
     * @return bool
     */
    protected function conditions_pass($wf, array $context)
    {
        $raw = is_array($wf) ? ($wf['conditions'] ?? '[]') : ($wf->conditions ?? '[]');
        $conds = $this->decode_json($raw, []);
        if (!is_array($conds) || $conds === []) {
            return true;
        }

        foreach ($conds as $c) {
            if (!is_array($c)) {
                continue;
            }
            $left  = isset($c['left']) ? $c['left'] : '';
            $op    = isset($c['op']) ? $c['op'] : '=';
            $right = isset($c['right']) ? $c['right'] : '';

            $lv = $this->resolve_condition_value($left, $context);
            $rv = $this->resolve_condition_value($right, $context);

            if (!$this->compare_condition($lv, $op, $rv)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param mixed  $leftVal
     * @param string $op
     * @param mixed  $rightVal
     * @return bool
     */
    protected function compare_condition($leftVal, $op, $rightVal)
    {
        switch ($op) {
            case '=':
                return (string) $leftVal === (string) $rightVal;
            case '!=':
                return (string) $leftVal !== (string) $rightVal;
            case '>':
                return (float) $leftVal > (float) $rightVal;
            case '<':
                return (float) $leftVal < (float) $rightVal;
            case '>=':
                return (float) $leftVal >= (float) $rightVal;
            case '<=':
                return (float) $leftVal <= (float) $rightVal;
            case 'in':
                $list = is_array($rightVal) ? $rightVal : array_map('trim', explode(',', (string) $rightVal));

                return in_array((string) $leftVal, array_map('strval', $list), false);
            case 'not_in':
                $list = is_array($rightVal) ? $rightVal : array_map('trim', explode(',', (string) $rightVal));

                return !in_array((string) $leftVal, array_map('strval', $list), false);
            case 'empty':
                return $leftVal === null || $leftVal === '' || $leftVal === false;
            case 'not_empty':
                return !($leftVal === null || $leftVal === '' || $leftVal === false);
        }

        return false;
    }

    /**
     * @param mixed $token
     * @param array $context
     * @return mixed
     */
    protected function resolve_condition_value($token, array $context)
    {
        if (!is_string($token)) {
            return $token;
        }
        $token = trim($token);
        if ($token === '') {
            return '';
        }
        if ($token[0] === '{' && substr($token, -1) === '}') {
            return $this->placeholder($token, $context);
        }

        return $token;
    }

    /**
     * @param string $event
     * @param array  $payload
     * @return array|null
     */
    protected function build_context($event, array $payload)
    {
        $ctx = [
            'trigger' => array_merge(['event' => (string) $event], $payload),
            'lead'    => null,
            'task'    => null,
        ];

        if (in_array($event, ['lead_created', 'lead_status_changed'], true)) {
            $leadId = isset($payload['lead_id']) ? (int) $payload['lead_id'] : 0;
            if ($leadId < 1) {
                return null;
            }
            $this->ci->load->model('leads_model');
            $lead = $this->ci->leads_model->get($leadId);
            if (!$lead) {
                return null;
            }
            // Normalize to array for consistency
            $ctx['lead'] = (array) $lead;
        }

        if ($event === 'task_status_changed') {
            $taskId = isset($payload['task_id']) ? (int) $payload['task_id'] : 0;
            if ($taskId < 1) {
                return null;
            }
            $this->ci->load->model('tasks_model');
            $task = $this->ci->tasks_model->get($taskId);
            if (!$task) {
                return null;
            }
            // Normalize to array for consistency
            $ctx['task'] = (array) $task;
            
            if (isset($task->rel_type) && $task->rel_type === 'lead' && !empty($task->rel_id)) {
                $this->ci->load->model('leads_model');
                $lead = $this->ci->leads_model->get((int) $task->rel_id);
                if ($lead) {
                    $ctx['lead'] = (array) $lead;
                }
            }
        }

        return $ctx;
    }

    /**
     * @param string $path e.g. {lead.email}
     * @param array  $context
     * @return mixed
     */
    public function placeholder($path, array $context)
    {
        $path  = trim($path, "{} \t\n\r\0\x0B");
        $parts = explode('.', $path);
        if (count($parts) < 2) {
            return '';
        }
        $root = $parts[0];
        $prop = $parts[1];

        if ($root === 'trigger') {
            $tr = isset($context['trigger']) && is_array($context['trigger']) ? $context['trigger'] : [];

            return isset($tr[$prop]) ? $tr[$prop] : '';
        }

        if ($root === 'lead' || $root === 'task') {
            return $this->resolve_path(isset($context[$root]) ? $context[$root] : null, $prop);
        }

        return '';
    }

    /**
     * @param string $str
     * @param array  $context
     * @return string
     */
    protected function merge_string($str, array $context)
    {
        $str = (string) $str;
        if ($str === '' || strpos($str, '{') === false) {
            return $str;
        }

        return preg_replace_callback('/\{[^}]+\}/', function ($m) use ($context) {
            $v = $this->placeholder((string) $m[0], $context);

            return is_scalar($v) ? (string) $v : '';
        }, $str);
    }

    /**
     * @param array $action
     * @param array $context
     * @return true|string
     */
    protected function action_send_email(array $action, array $context)
    {
        $toMode = isset($action['to']) ? $action['to'] : 'lead_email';
        $toMode = $this->merge_string($toMode, $context);

        $toEmail = '';
        if ($toMode === 'lead_email' && !empty($context['lead'])) {
            $toEmail = (string) $this->resolve_path($context['lead'], 'email');
        } elseif (strpos((string)$toMode, 'email:') === 0) {
            $toEmail = trim(substr((string)$toMode, 6));
        } elseif (strpos((string)$toMode, 'staff_id:') === 0) {
            $sid = (int) trim(substr((string)$toMode, 9));
            $this->ci->load->model('staff_model');
            $s = $this->ci->staff_model->get($sid);
            $toEmail = $s ? (string) $this->resolve_path($s, 'email') : '';
        } elseif ($toMode === 'assigned_staff' && !empty($context['lead'])) {
            $assigned = $this->resolve_path($context['lead'], 'assigned');
            if ($assigned) {
                $this->ci->load->model('staff_model');
                $s = $this->ci->staff_model->get((int) $assigned);
                $toEmail = $s ? (string) $this->resolve_path($s, 'email') : '';
            }
        }

        if ($toEmail === '' || !valid_email($toEmail)) {
            return 'send_email: invalid or empty recipient';
        }

        $subject = $this->merge_string(isset($action['subject']) ? $action['subject'] : 'Notification', $context);
        $body    = $this->merge_string(isset($action['body']) ? $action['body'] : '', $context);

        if (!class_exists('mail_template', false)) {
            $this->ci->load->helper('email_templates');
        }

        $merge = [
            '{automation_subject}' => $subject,
            '{automation_message}' => $body,
        ];

        try {
            $sent = mail_template('Automation_engine_generic', 'automation_engine', $toEmail, $merge)->send();
            if (!$sent) {
                return 'send_email: transport returned false';
            }
        } catch (Exception $e) {
            return 'send_email: ' . $e->getMessage();
        }

        return true;
    }

    /**
     * @param array $action
     * @param array $context
     * @return true|string
     */
    protected function action_assign_user(array $action, array $context)
    {
        $entity = isset($action['entity']) ? $action['entity'] : 'lead';
        $staffToken = isset($action['staff_id']) ? $action['staff_id'] : 0;
        $staffId    = (int) $this->merge_string((string) $staffToken, $context);
        if ($staffId < 1) {
            return 'assign_user: invalid staff_id';
        }

        if ($entity === 'lead') {
            if (empty($context['lead'])) {
                return 'assign_user: no lead in context';
            }
            $leadId = (int) $this->resolve_path($context['lead'], 'id');
            $this->ci->load->model('leads_model');
            $ok = $this->ci->leads_model->update(['assigned' => $staffId], $leadId);
            if ($ok) {
                return true;
            }
            $re = $this->ci->leads_model->get($leadId);
            if ($re && (int) $this->resolve_path($re, 'assigned') === $staffId) {
                return true;
            }

            return 'assign_user: lead update failed';
        }

        if ($entity === 'task') {
            if (empty($context['task'])) {
                return 'assign_user: no task in context';
            }
            $taskId = (int) $this->resolve_path($context['task'], 'id');
            $this->ci->load->model('tasks_model');
            $this->ci->tasks_model->add_task_assignees([
                'taskid'   => $taskId,
                'assignee' => $staffId,
            ]);

            return true;
        }

        return 'assign_user: unknown entity';
    }

    /**
     * @param array $action
     * @param array $context
     * @return true|string
     */
    protected function action_create_task(array $action, array $context)
    {
        $name = $this->merge_string(isset($action['name']) ? $action['name'] : 'Automated task', $context);
        $desc = $this->merge_string(isset($action['description']) ? $action['description'] : '', $context);

        $relType = isset($action['rel_type']) ? $action['rel_type'] : '';
        $relId   = 0;
        if (!empty($action['rel_id'])) {
            $relId = (int) $this->merge_string((string) $action['rel_id'], $context);
        } elseif (!empty($action['rel_id_from'])) {
            $relId = (int) $this->merge_string((string) $action['rel_id_from'], $context);
        }

        $start = isset($action['startdate']) ? $action['startdate'] : 'today';
        $due   = isset($action['duedate']) ? $action['duedate'] : '+7 days';

        $startYmd = $this->parse_relative_date($start);
        $dueYmd   = $this->parse_relative_date($due);

        $data = [
            'name'        => (string) $name,
            'description' => (string) $desc,
            'startdate'   => (string) $this->format_date_for_task_field($startYmd),
            'duedate'     => (string) $this->format_date_for_task_field($dueYmd),
            'priority'    => isset($action['priority']) ? (int) $action['priority'] : 2,
        ];

        if ($relType !== '' && $relId > 0) {
            $data['rel_type'] = $relType;
            $data['rel_id']   = $relId;
        }

        if (!empty($action['assignees']) && is_array($action['assignees'])) {
            $ids = [];
            foreach ($action['assignees'] as $a) {
                $ids[] = (int) $this->merge_string((string) $a, $context);
            }
            $ids = array_filter($ids);
            if ($ids) {
                $data['assignees'] = $ids;
            }
        }

        $this->ci->load->model('tasks_model');
        $tid = $this->ci->tasks_model->add($data);

        return $tid ? true : 'create_task: add() failed';
    }

    /**
     * @param string $token today | +N days | Y-m-d
     * @return string sql date
     */
    protected function parse_relative_date($token)
    {
        $token = trim((string) $token);
        if ($token === '' || strtolower($token) === 'today') {
            return date('Y-m-d');
        }
        if (preg_match('/^\+(\d+)\s*days?$/i', $token, $m)) {
            return date('Y-m-d', strtotime('+' . (int) $m[1] . ' days'));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $token)) {
            return $token;
        }

        $ts = strtotime($token);

        return $ts ? date('Y-m-d', $ts) : date('Y-m-d');
    }

    /**
     * Convert Y-m-d to the format expected by {@see Tasks_model::add()} (to_sql_date).
     *
     * @param string $ymd
     * @return string
     */
    protected function format_date_for_task_field($ymd)
    {
        if (!function_exists('to_sql_date') || !function_exists('get_current_date_format')) {
            return $ymd;
        }
        $ts = strtotime($ymd . ' 12:00:00');

        return to_sql_date(date(get_current_date_format(true), $ts));
    }

    /**
     * @param array $action
     * @param array $context
     * @return true|string
     */
    protected function action_webhook(array $action, array $context)
    {
        $url = isset($action['url']) ? $this->merge_string($action['url'], $context) : '';
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return 'webhook: invalid url';
        }

        $method  = strtoupper(isset($action['method']) ? $action['method'] : 'POST');
        $headers = isset($action['headers']) && is_array($action['headers']) ? $action['headers'] : [];
        $secret  = isset($action['secret']) ? (string) $action['secret'] : '';

        $bodyArr = [];
        if (!empty($action['include_context'])) {
            $bodyArr['context'] = $this->context_to_array($context);
        }
        if (!empty($action['payload']) && is_array($action['payload'])) {
            $bodyArr['payload'] = $action['payload'];
        }
        $body = (string) json_encode($bodyArr);

        if (!class_exists(\GuzzleHttp\Client::class, false)) {
            return 'webhook: Guzzle client not available';
        }

        try {
            $client = new GuzzleHttp\Client([
                'timeout'         => 15,
                'connect_timeout' => 5,
                'http_errors'     => false, // Handle codes manually
            ]);
            $reqHeaders = $headers;
            if ($secret !== '') {
                $reqHeaders['X-Automation-Signature'] = hash_hmac('sha256', $body, $secret);
            }
            $res = $client->request($method, $url, [
                'headers' => array_merge(['Content-Type' => 'application/json'], $reqHeaders),
                'body'    => $body,
            ]);

            $code = $res->getStatusCode();
            if ($code >= 200 && $code < 300) {
                return true;
            }

            return 'webhook: responded with ' . $code;
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            return 'webhook: ' . $e->getMessage();
        } catch (\Exception $e) {
            return 'webhook: ' . $e->getMessage();
        }

        return true;
    }

    /**
     * @param array $context
     * @return array
     */
    protected function context_to_array(array $context)
    {
        $out = $context;
        if (isset($out['lead'])) {
            $out['lead'] = (array) $out['lead'];
        }
        if (isset($out['task'])) {
            $out['task'] = (array) $out['task'];
        }

        return $out;
    }

    /**
     * @param mixed $json
     * @param array $default
     * @return array
     */
    protected function decode_json($json, array $default = [])
    {
        if ($json === null || (string) $json === '') {
            return $default;
        }
        $arr = json_decode((string) $json, true);

        return is_array($arr) ? $arr : $default;
    }

    /**
     * @param array $context
     * @return array{type:string,id:int}|null
     */
    protected function infer_entity(array $context)
    {
        if (!empty($context['lead'])) {
            $lid = $this->resolve_path($context['lead'], 'id');
            if ($lid) {
                return ['type' => 'lead', 'id' => (int) $lid];
            }
        }
        if (!empty($context['task'])) {
            $tid = $this->resolve_path($context['task'], 'id');
            if ($tid) {
                return ['type' => 'task', 'id' => (int) $tid];
            }
        }

        return null;
    }

    /**
     * @param int    $workflowId
     * @param string $event
     * @param array  $context
     * @param string $status
     * @param string|null $message
     */
    protected function log_entity($workflowId, $event, array $context, $status, $message)
    {
        $ent = $this->infer_entity($context);
        $this->ci->ae_workflows_model->log_run(
            $workflowId,
            $event,
            $ent ? $ent['type'] : 'none',
            $ent ? $ent['id'] : null,
            $status,
            $message
        );
    }

    /**
     * @param mixed  $data
     * @param string $path
     * @param mixed  $default
     * @return mixed
     */
    protected function resolve_path($data, $path, $default = '')
    {
        if ($data === null) {
            return $default;
        }

        if (is_object($data)) {
            return isset($data->$path) ? $data->$path : $default;
        }

        if (is_array($data)) {
            return isset($data[$path]) ? $data[$path] : $default;
        }

        return $default;
    }
}
