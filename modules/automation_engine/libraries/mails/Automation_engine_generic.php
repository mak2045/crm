<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Automation_engine_generic extends App_mail_template
{
    public $slug = 'automation-engine-generic';

    /**
     * @var string
     */
    protected $to_email;

    /**
     * @var array
     */
    protected $extra_merge_fields = [];

    public function __construct($to_email, $merge_fields = [])
    {
        parent::__construct();
        $this->to_email           = $to_email;
        $this->extra_merge_fields = is_array($merge_fields) ? $merge_fields : [];
    }

    public function build()
    {
        $this->to($this->to_email);
        if (!empty($this->extra_merge_fields)) {
            $this->set_merge_fields($this->extra_merge_fields);
        }
    }
}
