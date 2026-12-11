<?php

namespace App\Notifications;

use App\Models\CtoReport;

class ReportFiled extends AxisNotification
{
    public function __construct(public CtoReport $report) {}

    /**
     * @return array{kind: string, title: string, body: string, page: string, module_id?: int|null, task_id?: int|null}
     */
    public function summary(): array
    {
        $type = $this->report->report_type->value;

        return [
            'kind' => 'report_filed',
            'title' => 'New '.strtolower($type).' report',
            'body' => $this->report->handler_name.' filed a '.strtolower($type).' report'
                .($this->report->module_name ? ' for '.$this->report->module_name : '').'.',
            'page' => 'reports',
        ];
    }
}
