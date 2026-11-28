<?php

namespace Modules\CRM\Http\Controllers;

use App\Http\Controllers\BaseController;

class CrmDocsController extends BaseController
{
    public function workflowPrivileges()
    {
        // Optional: audit page view
        $this->audit(
            module: 'crm',
            action: 'docs.workflow_privileges.viewed',
            description: 'Viewed CRM Workflow & Privileges SOP',
            subject: null,
            meta: []
        );

        return view('crm.docs.work_flow.workflow_privileges');
    }

    /**
     * These were always going to 404 - public/docs/ (where a pre-built
     * export was meant to be dropped in) has never existed in this repo.
     * No standalone (non-master-layout) template exists to generate a real
     * PDF/HTML export from, so rather than leave a dead link, send the
     * user to the live page - it has the exact same content, just viewed
     * in-app instead of downloaded.
     */
    public function downloadPdf()
    {
        return redirect()->route('admin.crm.docs.workflow_privileges.index')
            ->with('info', 'A downloadable PDF export isn\'t available yet - showing the live SOP page instead.');
    }

    public function downloadHtml()
    {
        return redirect()->route('admin.crm.docs.workflow_privileges.index')
            ->with('info', 'A downloadable HTML export isn\'t available yet - showing the live SOP page instead.');
    }
}
