<div class="modal fade" id="taskDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="td_task_name">Task</h5>
                    <small class="text-muted" id="td_task_code"></small>
                    <span id="td_status_badge"></span>
                    <span id="td_blocked_badge"></span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="d-flex gap-2 mb-3 flex-wrap" id="td_lifecycle_actions">
                    <button class="btn btn-sm btn-outline-primary" id="td_btn_start"><i class="fas fa-play"></i> Start</button>
                    <button class="btn btn-sm btn-outline-info" id="td_btn_submit"><i class="fas fa-paper-plane"></i> Submit for Review</button>
                    <button class="btn btn-sm btn-outline-success" id="td_btn_confirm"><i class="fas fa-check"></i> Confirm</button>
                    <button class="btn btn-sm btn-outline-danger" id="td_btn_reject"><i class="fas fa-undo"></i> Reject</button>
                    <button class="btn btn-sm btn-outline-secondary" id="td_btn_cancel"><i class="fas fa-ban"></i> Cancel Task</button>
                </div>

                <ul class="nav nav-tabs" id="td_tabs">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#td_overview">Overview</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#td_assignees">Assignees</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#td_checklists">Checklists / QA</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#td_blockers">Blockers</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#td_timelogs">Time Logs</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#td_dependencies">Dependencies</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#td_documents">Documents</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#td_qr">QR Code</button></li>
                </ul>

                <div class="tab-content pt-3">
                    <div class="tab-pane fade show active" id="td_overview">
                        <div class="row g-3">
                            <div class="col-md-3"><strong>Project:</strong><div id="td_ov_project">—</div></div>
                            <div class="col-md-3"><strong>Supervisors:</strong><div id="td_ov_supervisor">—</div></div>
                            <div class="col-md-3"><strong>Start / Due:</strong><div id="td_ov_dates">—</div></div>
                            <div class="col-md-3"><strong>Progress:</strong><div id="td_ov_progress">—</div></div>
                            <div class="col-md-3"><strong>Estimated Hours / Cost:</strong><div id="td_ov_estimates">—</div></div>
                            <div class="col-md-3"><strong>Actual Hours / Cost:</strong><div id="td_ov_actuals">—</div></div>
                            <div class="col-md-3"><strong>Confirmed By:</strong><div id="td_ov_confirmed">—</div></div>
                            <div class="col-md-3"><strong>Last Rejection Reason:</strong><div id="td_ov_rejection">—</div></div>
                            <div class="col-md-12">
                                <strong>Confirmation History</strong>
                                <table class="table table-sm table-bordered mt-1"><thead><tr><th>When</th><th>Action</th><th>By</th><th>Notes</th></tr></thead><tbody id="td_ov_confirmations"></tbody></table>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="td_assignees">
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-md-6"><select class="form-control" id="td_new_assignee" style="width:100%"></select></div>
                            <div class="col-md-3">
                                <select class="form-control" id="td_new_assignee_role">
                                    <option value="assignee">Assignee</option>
                                    <option value="reviewer">Reviewer</option>
                                </select>
                            </div>
                            <div class="col-md-3"><button class="btn btn-primary w-100" id="td_add_assignee">Add</button></div>
                        </div>
                        <table class="table table-sm table-bordered"><thead><tr><th>User</th><th>Role</th><th>Assigned By</th><th></th></tr></thead><tbody id="td_assignees_body"></tbody></table>

                        @can('core.master_data.contractors.view')
                        <hr>
                        <strong>Contractors</strong>
                        <div class="row g-2 align-items-end mb-2 mt-1">
                            <div class="col-md-6"><select class="form-control" id="td_new_contractor" style="width:100%"></select></div>
                            <div class="col-md-3"><input class="form-control" id="td_new_contractor_role" placeholder="Role (optional)"></div>
                            <div class="col-md-3"><button class="btn btn-primary w-100" id="td_add_contractor">Add</button></div>
                        </div>
                        <table class="table table-sm table-bordered"><thead><tr><th>Contractor</th><th>Role</th><th></th></tr></thead><tbody id="td_contractors_body"></tbody></table>
                        @endcan
                    </div>

                    <div class="tab-pane fade" id="td_checklists">
                        <div class="card card-body bg-light mb-3">
                            <div class="row g-2">
                                <div class="col-md-4"><input class="form-control" id="td_cl_name" placeholder="Checklist name"></div>
                                <div class="col-md-2">
                                    <select class="form-control" id="td_cl_type">
                                        <option value="plain">Plain</option>
                                        <option value="graded">Graded</option>
                                    </select>
                                </div>
                                <div class="col-md-2"><input type="number" class="form-control" id="td_cl_threshold" placeholder="Pass % (graded)"></div>
                                <div class="col-md-2">
                                    <div class="form-check mt-2">
                                        <input type="checkbox" class="form-check-input" id="td_cl_required" checked>
                                        <label class="form-check-label small">Required</label>
                                    </div>
                                </div>
                                <div class="col-md-2"><button class="btn btn-primary w-100" id="td_add_checklist">Add Checklist</button></div>
                                <div class="col-md-12">
                                    <textarea class="form-control" id="td_cl_items" rows="2" placeholder="One item label per line (optional, can add more later)"></textarea>
                                </div>
                            </div>
                        </div>
                        <div id="td_checklists_body"></div>
                    </div>

                    <div class="tab-pane fade" id="td_blockers">
                        <div class="card card-body bg-light mb-3">
                            <div class="row g-2">
                                <div class="col-md-3">
                                    <select class="form-control" id="td_bl_category">
                                        <option value="">Category...</option>
                                        <option value="material">Material</option>
                                        <option value="approval">Approval</option>
                                        <option value="access">Access</option>
                                        <option value="weather">Weather</option>
                                        <option value="resource">Resource</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <select class="form-control" id="td_bl_severity">
                                        <option value="low">Low</option>
                                        <option value="medium" selected>Medium</option>
                                        <option value="high">High</option>
                                        <option value="critical">Critical</option>
                                    </select>
                                </div>
                                <div class="col-md-5"><input class="form-control" id="td_bl_reason" placeholder="Reason..."></div>
                                <div class="col-md-2"><button class="btn btn-danger w-100" id="td_add_blocker">Report</button></div>
                            </div>
                        </div>
                        <table class="table table-sm table-bordered"><thead><tr><th>Reason</th><th>Category</th><th>Severity</th><th>Status</th><th>Reported</th><th></th></tr></thead><tbody id="td_blockers_body"></tbody></table>
                    </div>

                    <div class="tab-pane fade" id="td_timelogs">
                        <div class="card card-body bg-light mb-3">
                            <div class="row g-2">
                                <div class="col-md-3"><input type="datetime-local" class="form-control" id="td_tl_start"></div>
                                <div class="col-md-3"><input type="datetime-local" class="form-control" id="td_tl_end"></div>
                                <div class="col-md-2"><input type="number" min="0" class="form-control" id="td_tl_minutes" placeholder="Minutes (if no end)"></div>
                                <div class="col-md-2"><input class="form-control" id="td_tl_note" placeholder="Note"></div>
                                <div class="col-md-2"><button class="btn btn-primary w-100" id="td_add_timelog">Log</button></div>
                            </div>
                        </div>
                        <table class="table table-sm table-bordered"><thead><tr><th>User</th><th>Start</th><th>End</th><th>Minutes</th><th>Note</th><th></th></tr></thead><tbody id="td_timelogs_body"></tbody></table>
                    </div>

                    <div class="tab-pane fade" id="td_dependencies">
                        <div class="row g-2 mb-3">
                            <div class="col-md-8"><select class="form-control" id="td_new_dependency" style="width:100%"></select></div>
                            <div class="col-md-4"><button class="btn btn-primary w-100" id="td_add_dependency">Add Dependency</button></div>
                        </div>
                        <strong>Depends on (predecessors)</strong>
                        <table class="table table-sm table-bordered mt-1"><thead><tr><th>Task</th><th>Status</th><th></th></tr></thead><tbody id="td_deps_body"></tbody></table>
                        <strong>Blocking (dependents)</strong>
                        <table class="table table-sm table-bordered mt-1"><thead><tr><th>Task</th><th>Status</th></tr></thead><tbody id="td_dependents_body"></tbody></table>
                    </div>

                    <div class="tab-pane fade" id="td_documents">
                        <div class="d-flex justify-content-end gap-2 mb-2">
                            @can('documents.create')
                                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#td_uploadDocumentModal">
                                    <i class="fas fa-upload me-1"></i> Upload &amp; Attach
                                </button>
                            @endcan
                            @can('documents.links.create')
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#td_attachExistingDocumentModal">
                                    <i class="fas fa-paperclip me-1"></i> Attach Existing
                                </button>
                            @endcan
                        </div>
                        <table class="table table-sm table-bordered"><thead><tr><th>Title</th><th>File</th><th>Uploaded</th><th></th></tr></thead><tbody id="td_documents_body"></tbody></table>
                    </div>

                    <div class="tab-pane fade text-center" id="td_qr">
                        <img id="td_qr_img" src="" alt="QR code for this task" width="220" height="220">
                        <div class="small text-muted mt-2">
                            Scan to open this task directly - handy printed on a work-order traveler or task sheet
                            to jump straight to Start/Submit/Time Log without hunting through the list.
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="td_rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h6 class="modal-title">Reject Task</h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="small text-muted">Reason for rejection</label>
                <textarea class="form-control" id="td_reject_reason" rows="3"></textarea>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger" id="td_confirm_reject">Reject</button>
            </div>
        </div>
    </div>
</div>

@can('documents.create')
<div class="modal fade" id="td_uploadDocumentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <form id="td_uploadDocumentForm" action="{{ route('admin.documents.store') }}" method="POST" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="hidden" name="linkable_type" value="App\Models\Task">
            <input type="hidden" name="linkable_id" id="td_upload_linkable_id" value="">
            <input type="hidden" name="auto_attach" value="1">

            <div class="modal-header">
                <h5 class="modal-title">Upload and Attach Document</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" required>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Category</label>
                        <select name="category_id" class="form-select">
                            <option value="">-- Select --</option>
                            @foreach($documentCategories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Type</label>
                        <select name="type_id" class="form-select">
                            <option value="">-- Select --</option>
                            @foreach($documentTypes as $type)
                                <option value="{{ $type->id }}">{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="draft">Draft</option>
                            <option value="active" selected>Active</option>
                            <option value="archived">Archived</option>
                            <option value="obsolete">Obsolete</option>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Confidentiality</label>
                        <select name="confidentiality_level" class="form-select" required>
                            <option value="public">Public</option>
                            <option value="internal" selected>Internal</option>
                            <option value="restricted">Restricted</option>
                            <option value="confidential">Confidential</option>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Relation Type</label>
                        <input type="text" name="relation_type" class="form-control" placeholder="e.g. design_drawing, boq">
                    </div>
                    <div class="col-md-12 mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="col-md-12 mb-3">
                        <label class="form-label">File <span class="text-danger">*</span></label>
                        <input type="file" name="file" class="form-control" required>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" data-bs-dismiss="modal" class="btn btn-light">Close</button>
                <button type="submit" class="btn btn-primary">Upload &amp; Attach</button>
            </div>
        </form>
    </div>
</div>
@endcan

@can('documents.links.create')
<div class="modal fade" id="td_attachExistingDocumentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('admin.document-links.store') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="linkable_type" value="App\Models\Task">
            <input type="hidden" name="linkable_id" id="td_attach_linkable_id" value="">

            <div class="modal-header">
                <h5 class="modal-title">Attach Existing Document</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Document</label>
                    <select name="document_id" class="form-select" required>
                        <option value="">-- Select Document --</option>
                        @foreach(\Modules\Document\Models\Document::where('is_latest', 1)->orderByDesc('id')->limit(300)->get() as $doc)
                            <option value="{{ $doc->id }}">{{ $doc->document_no }} - {{ $doc->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Relation Type</label>
                    <input type="text" name="relation_type" class="form-control" placeholder="e.g. design_drawing, boq">
                </div>
                <div class="mb-3">
                    <label class="form-label">Remarks</label>
                    <input type="text" name="remarks" class="form-control" placeholder="Optional note">
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" data-bs-dismiss="modal" class="btn btn-light">Close</button>
                <button type="submit" class="btn btn-primary">Attach</button>
            </div>
        </form>
    </div>
</div>
@endcan

@push('scripts')
<script>
const taskDetailBaseUrl = "{{ url('admin/project-tasks') }}";
const canDeleteDocumentLinks = @json(auth()->user()->can('documents.links.delete'));
let currentTaskId = null;
let currentTask = null;

function td_api(method, path, data) {
    return $.ajax({ url: `${taskDetailBaseUrl}/${currentTaskId}${path}`, method, data });
}

function fmtDt(v) {
    if (!v) return '—';
    return new Date(v).toLocaleString();
}

function fmtDate(v) {
    if (!v) return '—';
    // start_date/due_date are date-cast, so the API serializes them as a
    // full ISO datetime at midnight UTC - parsing that with `new Date()`
    // and formatting in the browser's local timezone can roll the date
    // back a day west of UTC. Taking just the YYYY-MM-DD prefix and
    // building the Date from local-midnight parts avoids that shift.
    const [y, m, d] = String(v).slice(0, 10).split('-').map(Number);
    if (!y || !m || !d) return '—';
    return new Date(y, m - 1, d).toLocaleDateString();
}

window.openTaskDetail = function(id) {
    currentTaskId = id;
    $.get(`${taskDetailBaseUrl}/${id}`).done(function (res) {
        currentTask = res.task;
        renderTaskDetail(currentTask);
        $('#taskDetailModal').modal('show');
    }).fail(function (xhr) {
        swalErr(xhr?.responseJSON?.message || 'Could not load task.');
    });
};

function statusBadgeHtml(status) {
    const map = {
        in_progress: 'bg-primary', submitted_for_review: 'bg-info text-dark', blocked: 'bg-warning text-dark',
        completed: 'bg-success', cancelled: 'bg-danger', pending: 'bg-secondary',
    };
    return `<span class="badge ${map[status] || 'bg-secondary'} ms-2">${String(status).toUpperCase().replace('_',' ')}</span>`;
}

function renderTaskDetail(t) {
    $('#td_upload_linkable_id').val(t.id);
    $('#td_attach_linkable_id').val(t.id);
    $('#td_qr_img').attr('src', `${taskDetailBaseUrl}/${t.id}/qr`);

    $('#td_task_name').text(t.task_name);
    $('#td_task_code').text(t.task_code || '');
    $('#td_status_badge').html(statusBadgeHtml(t.status));
    $('#td_blocked_badge').html(t.is_blocked ? '<span class="badge bg-danger ms-2"><i class="fas fa-ban"></i> Blocked</span>' : '');

    $('#td_btn_start').toggle(['pending','blocked'].includes(t.status));
    $('#td_btn_submit').toggle(t.status === 'in_progress');
    $('#td_btn_confirm').toggle(t.status === 'submitted_for_review');
    $('#td_btn_reject').toggle(t.status === 'submitted_for_review');
    $('#td_btn_cancel').toggle(!['completed','cancelled'].includes(t.status));

    $('#td_ov_project').text(t.project ? `${t.project.project_code || ''} - ${t.project.project_name || ''}` : '—');
    $('#td_ov_supervisor').text((t.supervisors || []).map(s => s.name).join(', ') || '—');
    $('#td_ov_dates').text(`${fmtDate(t.start_date)} → ${fmtDate(t.due_date)}`);
    $('#td_ov_progress').text(`${t.progress_percent || 0}%`);
    $('#td_ov_estimates').text(`${t.estimated_hours || 0} hrs / ${Number(t.estimated_cost || 0).toFixed(2)}`);
    $('#td_ov_actuals').text(`${t.actual_hours || 0} hrs / ${Number(t.actual_cost || 0).toFixed(2)}`);
    $('#td_ov_confirmed').text((t.confirmed_by && t.confirmed_by.name) ? `${t.confirmed_by.name} @ ${fmtDt(t.confirmed_at)}` : '—');
    $('#td_ov_rejection').text(t.rejection_reason || '—');

    $('#td_ov_confirmations').empty();
    (t.confirmations || []).forEach(c => {
        $('#td_ov_confirmations').append(`<tr><td>${fmtDt(c.created_at)}</td><td>${c.action}</td><td>${c.actor?.name || '—'}</td><td>${c.notes || ''}</td></tr>`);
    });

    renderAssignees(t);
    renderContractors(t);
    renderChecklists(t);
    renderBlockers(t);
    renderTimeLogs(t);
    renderDependencies(t);
    renderDocuments(t);

    s2($('#td_new_assignee'), usersUrl, 'Add assignee...', null, $('#taskDetailModal'));
    if ($('#td_new_contractor').length) {
        s2($('#td_new_contractor'), "{{ route('admin.contractors.select2') }}", 'Add contractor...', null, $('#taskDetailModal'));
    }
    s2($('#td_new_dependency'), "{{ route('admin.project_tasks.select2') }}", 'Add dependency (predecessor task)...', function(){
        return { project_id: t.project_id, exclude_id: t.id };
    }, $('#taskDetailModal'));
}

function renderAssignees(t) {
    const body = $('#td_assignees_body').empty();

    // pivot.assigned_by is a raw user id - t.assignments carries the same
    // rows with the assignedBy relation eager-loaded, keyed by the same id
    // as pivot.id. Loading that relation makes Eloquent's JSON serialize
    // assigned_by as the nested {id,name} object instead of the raw id
    // (the relation's snake-cased name collides with - and overwrites -
    // the plain column of the same name), so a.assigned_by is already the
    // user object here, not the id.
    const assignedByName = {};
    (t.assignments || []).forEach(a => { assignedByName[a.id] = a.assigned_by?.name; });

    (t.assignees || []).forEach(u => {
        const pivot = u.pivot || {};
        const assignedBy = assignedByName[pivot.id] || '—';
        body.append(`<tr><td>${u.name}</td><td>${pivot.role || 'assignee'}</td><td>${assignedBy}</td>
            <td><button class="btn btn-sm btn-outline-danger td-remove-assignee" data-assignment="${pivot.id}"><i class="fas fa-times"></i></button></td></tr>`);
    });
}

function renderContractors(t) {
    const body = $('#td_contractors_body');
    if (!body.length) return;
    body.empty();
    (t.contractors || []).forEach(c => {
        const pivot = c.pivot || {};
        body.append(`<tr><td>${c.name} (${c.type})</td><td>${pivot.role || '—'}</td>
            <td><button class="btn btn-sm btn-outline-danger td-remove-contractor" data-assignment="${pivot.id}"><i class="fas fa-times"></i></button></td></tr>`);
    });
}

function renderChecklists(t) {
    const body = $('#td_checklists_body').empty();
    (t.checklists || []).forEach(cl => {
        const isGraded = cl.type === 'graded';
        let itemsHtml = '';
        (cl.items || []).forEach(it => {
            if (isGraded) {
                itemsHtml += `<tr>
                    <td>${it.label}</td>
                    <td><input type="number" class="form-control form-control-sm td-item-score" data-item="${it.id}" style="width:90px" value="${it.achieved_score ?? ''}" placeholder="/ ${it.max_score ?? 100}"></td>
                    <td><button class="btn btn-sm btn-outline-primary td-save-item-score" data-item="${it.id}">Save</button>
                        <button class="btn btn-sm btn-outline-danger td-remove-item" data-item="${it.id}"><i class="fas fa-trash"></i></button></td>
                </tr>`;
            } else {
                itemsHtml += `<tr>
                    <td><div class="form-check"><input type="checkbox" class="form-check-input td-item-check" data-item="${it.id}" ${it.is_checked ? 'checked' : ''}><label class="form-check-label">${it.label}</label></div></td>
                    <td></td>
                    <td><button class="btn btn-sm btn-outline-danger td-remove-item" data-item="${it.id}"><i class="fas fa-trash"></i></button></td>
                </tr>`;
            }
        });

        body.append(`
            <div class="card mb-2">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>${cl.name}</strong>
                            <span class="badge bg-${isGraded ? 'info text-dark' : 'secondary'}">${cl.type}</span>
                            ${cl.is_required ? '<span class="badge bg-warning text-dark">Required</span>' : ''}
                            ${cl.is_passed ? '<span class="badge bg-success">Passed</span>' : '<span class="badge bg-secondary">Not Passed</span>'}
                        </div>
                        <div>
                            <small class="text-muted">${cl.progress_percent}%${isGraded && cl.pass_threshold_percent ? ' (threshold ' + cl.pass_threshold_percent + '%)' : ''}</small>
                            <button class="btn btn-sm btn-outline-danger td-remove-checklist" data-checklist="${cl.id}"><i class="fas fa-trash"></i></button>
                        </div>
                    </div>
                    <table class="table table-sm mt-2 mb-1"><tbody>${itemsHtml}</tbody></table>
                    <div class="input-group input-group-sm" style="max-width:400px">
                        <input class="form-control td-new-item-label" data-checklist="${cl.id}" placeholder="Add item...">
                        <button class="btn btn-outline-primary td-add-item" data-checklist="${cl.id}">Add</button>
                    </div>
                </div>
            </div>
        `);
    });
}

function renderBlockers(t) {
    const body = $('#td_blockers_body').empty();
    (t.blockers || []).forEach(b => {
        const sevBadge = {low:'bg-light text-dark border', medium:'bg-info text-dark', high:'bg-warning text-dark', critical:'bg-danger'}[b.severity] || 'bg-secondary';
        body.append(`<tr>
            <td>${b.reason}${b.resolution_notes ? '<br><small class="text-muted">Resolved: ' + b.resolution_notes + '</small>' : ''}</td>
            <td>${b.category || '—'}</td>
            <td><span class="badge ${sevBadge}">${b.severity}</span></td>
            <td><span class="badge ${b.status === 'open' ? 'bg-danger' : 'bg-success'}">${b.status}</span></td>
            <td>${b.reported_by?.name || '—'} @ ${fmtDt(b.reported_at)}</td>
            <td>${b.status === 'open' ? `<button class="btn btn-sm btn-outline-success td-resolve-blocker" data-blocker="${b.id}">Resolve</button>` : ''}</td>
        </tr>`);
    });
}

function renderTimeLogs(t) {
    const body = $('#td_timelogs_body').empty();
    (t.time_logs || []).forEach(l => {
        body.append(`<tr><td>${l.user?.name || '—'}</td><td>${fmtDt(l.started_at)}</td><td>${fmtDt(l.ended_at)}</td><td>${l.minutes}</td><td>${l.note || ''}</td>
            <td><button class="btn btn-sm btn-outline-danger td-remove-timelog" data-log="${l.id}"><i class="fas fa-trash"></i></button></td></tr>`);
    });
}

function renderDependencies(t) {
    const depsBody = $('#td_deps_body').empty();
    (t.dependencies || []).forEach(d => {
        depsBody.append(`<tr><td>${d.depends_on?.task_name || '#' + d.depends_on_task_id}</td><td>${d.depends_on?.status || ''}</td>
            <td><button class="btn btn-sm btn-outline-danger td-remove-dependency" data-dependency="${d.id}"><i class="fas fa-trash"></i></button></td></tr>`);
    });

    const dependentsBody = $('#td_dependents_body').empty();
    (t.dependents || []).forEach(d => {
        dependentsBody.append(`<tr><td>${d.task?.task_name || '#' + d.task_id}</td><td>${d.task?.status || ''}</td></tr>`);
    });
}

function renderDocuments(t) {
    const body = $('#td_documents_body').empty();
    (t.document_links || []).forEach(l => {
        const doc = l.document || {};
        const viewUrl = doc.id ? `{{ url('admin/documents') }}/${doc.id}` : null;
        const detachBtn = canDeleteDocumentLinks
            ? `<button class="btn btn-sm btn-outline-danger td-detach-document" data-link="${l.id}"><i class="fas fa-unlink"></i></button>`
            : '';
        body.append(`<tr>
            <td>${viewUrl ? `<a href="${viewUrl}" target="_blank">${doc.title || '—'}</a>` : (doc.title || '—')}</td>
            <td>${doc.original_file_name || '—'}</td>
            <td>${fmtDt(doc.created_at)}</td>
            <td>${detachBtn}</td>
        </tr>`);
    });
}

$(document).on('click', '.td-detach-document', async function(){
    const linkId = $(this).data('link');
    const r = await swalAsk({icon:'warning', title:'Detach this document?', showCancelButton:true, confirmButtonText:'Yes, detach'});
    if (!r.isConfirmed) return;
    $.ajax({ url: `{{ url('admin/document-links') }}/${linkId}`, method: 'DELETE' })
        .always(() => td_reloadAndRerender());
});

function td_reloadAndRerender() {
    $.get(`${taskDetailBaseUrl}/${currentTaskId}`).done(function (res) {
        currentTask = res.task;
        renderTaskDetail(currentTask);
        refreshDT();
    });
}

$('#td_btn_start').on('click', () => td_api('POST', '/start').done(() => { swalOk('Started.'); td_reloadAndRerender(); }).fail(xhr => swalErr(xhr.responseJSON?.message)));
$('#td_btn_submit').on('click', () => td_api('POST', '/submit').done(res => { swalOk(res.message); td_reloadAndRerender(); }).fail(xhr => swalErr(xhr.responseJSON?.message)));
$('#td_btn_confirm').on('click', () => td_api('POST', '/confirm').done(() => { swalOk('Confirmed.'); td_reloadAndRerender(); }).fail(xhr => swalErr(xhr.responseJSON?.message)));
$('#td_btn_cancel').on('click', async () => {
    const r = await swalAsk({icon:'warning', title:'Cancel this task?', showCancelButton:true});
    if (!r.isConfirmed) return;
    td_api('POST', '/cancel').done(() => { swalOk('Cancelled.'); td_reloadAndRerender(); }).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$('#td_btn_reject').on('click', () => $('#td_rejectModal').modal('show'));
$('#td_confirm_reject').on('click', () => {
    const reason = $('#td_reject_reason').val();
    if (!reason) return swalErr('Reason is required.');
    td_api('POST', '/reject', {reason}).done(() => { $('#td_rejectModal').modal('hide'); swalOk('Rejected.'); td_reloadAndRerender(); }).fail(xhr => swalErr(xhr.responseJSON?.message));
});

$('#td_add_assignee').on('click', () => {
    const userId = $('#td_new_assignee').val();
    if (!userId) return;
    td_api('POST', '/assignments', {user_id: userId, role: $('#td_new_assignee_role').val()}).done(() => td_reloadAndRerender()).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$(document).on('click', '.td-remove-assignee', function () {
    td_api('DELETE', `/assignments/${$(this).data('assignment')}`).done(() => td_reloadAndRerender());
});

$('#td_add_contractor').on('click', () => {
    const contractorId = $('#td_new_contractor').val();
    if (!contractorId) return;
    td_api('POST', '/contractors', {contractor_id: contractorId, role: $('#td_new_contractor_role').val()}).done(() => td_reloadAndRerender()).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$(document).on('click', '.td-remove-contractor', function () {
    td_api('DELETE', `/contractors/${$(this).data('assignment')}`).done(() => td_reloadAndRerender());
});

$('#td_add_checklist').on('click', () => {
    const items = ($('#td_cl_items').val() || '').split('\n').map(s => s.trim()).filter(Boolean).map(label => ({label}));
    td_api('POST', '/checklists', {
        name: $('#td_cl_name').val(), type: $('#td_cl_type').val(),
        pass_threshold_percent: $('#td_cl_threshold').val() || null,
        is_required: $('#td_cl_required').is(':checked') ? 1 : 0,
        items,
    }).done(() => { $('#td_cl_name,#td_cl_threshold,#td_cl_items').val(''); td_reloadAndRerender(); }).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$(document).on('click', '.td-remove-checklist', function () {
    td_api('DELETE', `/checklists/${$(this).data('checklist')}`).done(() => td_reloadAndRerender());
});
$(document).on('click', '.td-add-item', function () {
    const checklistId = $(this).data('checklist');
    const label = $(this).closest('.card-body').find('.td-new-item-label').val();
    if (!label) return;
    td_api('POST', `/checklists/${checklistId}/items`, {label}).done(() => td_reloadAndRerender());
});
$(document).on('click', '.td-item-check', function () {
    $.ajax({ url: `{{ url('admin/project-tasks/checklist-items') }}/${$(this).data('item')}`, method: 'PUT', data: {is_checked: this.checked ? 1 : 0} })
        .done(() => td_reloadAndRerender()).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$(document).on('click', '.td-save-item-score', function () {
    const itemId = $(this).data('item');
    const score = $(`.td-item-score[data-item="${itemId}"]`).val();
    $.ajax({ url: `{{ url('admin/project-tasks/checklist-items') }}/${itemId}`, method: 'PUT', data: {achieved_score: score} })
        .done(() => td_reloadAndRerender()).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$(document).on('click', '.td-remove-item', function () {
    $.ajax({ url: `{{ url('admin/project-tasks/checklist-items') }}/${$(this).data('item')}`, method: 'DELETE' })
        .done(() => td_reloadAndRerender());
});

$('#td_add_blocker').on('click', () => {
    const reason = $('#td_bl_reason').val();
    if (!reason) return swalErr('Reason is required.');
    td_api('POST', '/blockers', {reason, category: $('#td_bl_category').val(), severity: $('#td_bl_severity').val()})
        .done(() => { $('#td_bl_reason').val(''); td_reloadAndRerender(); }).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$(document).on('click', '.td-resolve-blocker', function () {
    td_api('PATCH', `/blockers/${$(this).data('blocker')}/resolve`, {}).done(() => td_reloadAndRerender());
});

$('#td_add_timelog').on('click', () => {
    const started = $('#td_tl_start').val();
    if (!started) return swalErr('Start time is required.');
    td_api('POST', '/time-logs', {started_at: started, ended_at: $('#td_tl_end').val() || null, minutes: $('#td_tl_minutes').val() || null, note: $('#td_tl_note').val()})
        .done(() => { $('#td_tl_start,#td_tl_end,#td_tl_minutes,#td_tl_note').val(''); td_reloadAndRerender(); }).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$(document).on('click', '.td-remove-timelog', function () {
    td_api('DELETE', `/time-logs/${$(this).data('log')}`).done(() => td_reloadAndRerender());
});

$('#td_add_dependency').on('click', () => {
    const dependsOn = $('#td_new_dependency').val();
    if (!dependsOn) return;
    td_api('POST', '/dependencies', {depends_on_task_id: dependsOn}).done(() => td_reloadAndRerender()).fail(xhr => swalErr(xhr.responseJSON?.message));
});
$(document).on('click', '.td-remove-dependency', function () {
    td_api('DELETE', `/dependencies/${$(this).data('dependency')}`).done(() => td_reloadAndRerender());
});
</script>
@endpush
