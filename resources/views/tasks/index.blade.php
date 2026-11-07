@extends('layouts.master')

@section('title', 'Tasks')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">Tasks</h1>
            <small class="text-muted">General, Project, Work Order, CRM &amp; Procurement tasks in one place</small>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('admin.tasks.analytics.index') }}" class="btn btn-outline-primary">
                <i class="fas fa-chart-line"></i> Analytics
            </a>
            <button class="btn btn-primary" id="createBtn">
                <i class="fas fa-plus"></i> New Task
            </button>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex gap-2 mb-3 flex-wrap">
                <button class="btn btn-outline-primary btn-sm quick-filter active" data-quick="all" type="button">All Tasks</button>
                <button class="btn btn-outline-info btn-sm quick-filter" data-quick="mine" type="button"><i class="fas fa-user"></i> My Tasks</button>
                <button class="btn btn-outline-info btn-sm quick-filter" data-quick="supervising" type="button"><i class="fas fa-user-shield"></i> Supervising</button>
                <button class="btn btn-outline-danger btn-sm quick-filter" data-quick="overdue" type="button"><i class="fas fa-exclamation-triangle"></i> Overdue</button>
            </div>

            <div class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="text-muted small">Subject</label>
                    <select class="form-control" id="f_subject">
                        <option value="">All</option>
                        <option value="general">General</option>
                        <option value="project">Project</option>
                        @foreach($taskableTypes as $key => $meta)
                            <option value="{{ $key }}">{{ $meta['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="text-muted small">Status</label>
                    <select class="form-control" id="f_status">
                        <option value="">All</option>
                        <option value="pending">Pending</option>
                        <option value="in_progress">In Progress</option>
                        <option value="blocked">Blocked</option>
                        <option value="submitted_for_review">Submitted for Review</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="text-muted small">Priority</label>
                    <select class="form-control" id="f_priority">
                        <option value="">All</option>
                        <option value="low">Low</option>
                        <option value="medium">Medium</option>
                        <option value="high">High</option>
                        <option value="critical">Critical</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="text-muted small">Assignee</label>
                    <select class="form-control" id="f_assigned_to" style="width:100%"></select>
                </div>

                <div class="col-md-3">
                    <label class="text-muted small">Search</label>
                    <input type="text" class="form-control" id="f_q" placeholder="task, code, assignee...">
                </div>
            </div>

            <div class="d-flex gap-2 mt-2">
                <button class="btn btn-outline-primary" id="applyBtn">
                    <i class="fas fa-filter"></i> Apply
                </button>
                <button class="btn btn-outline-secondary" id="resetBtn">
                    <i class="fas fa-undo"></i> Reset
                </button>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle" id="tasksTable" style="width:100%">
                    <thead class="bg-light">
                        <tr>
                            <th style="width:70px;">ID</th>
                            <th style="width:130px;">Code</th>
                            <th>Task</th>
                            <th style="width:200px;">Subject</th>
                            <th style="width:180px;">Assignees</th>
                            <th style="width:110px;">Due</th>
                            <th style="width:140px;">Progress</th>
                            <th style="width:100px;">Priority</th>
                            <th style="width:140px;">Status</th>
                            <th style="width:230px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@include('tasks.partials.modal')
@include('projects.tasks.partials.detail', ['documentCategories' => $documentCategories, 'documentTypes' => $documentTypes])
@endsection

@push('styles')
<style>
    .select2-container--bootstrap-5 .select2-dropdown { z-index: 2060 !important; }
    .select2-container--open { z-index: 2060 !important; }
    .modal-open .modal { overflow: visible !important; }
    .modal .modal-body { overflow: visible !important; }
</style>
@endpush

@push('scripts')
<script>
$.ajaxSetup({
    headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}
});

const dtUrl        = "{{ route('admin.tasks.datatable') }}";
const baseUrl       = "{{ url('admin/tasks') }}";
const projectsUrl   = "{{ route('admin.tasks.lookups.projects') }}";
const parentTasksUrl = "{{ route('admin.tasks.lookups.parent_tasks') }}";
const usersUrl      = "{{ route('admin.tasks.lookups.users') }}";
const subjectsUrl   = "{{ route('admin.tasks.lookups.subjects') }}";
const componentsUrl = "{{ route('admin.project_components.select2') }}";

let DT = null;
let quickFilter = 'all';

function swalOk(msg){
    if (window.Swal?.fire) return Swal.fire({icon:'success', title:'Success', text: msg || 'Done.'});
    alert(msg || 'Done.');
}

function swalErr(msg){
    if (window.Swal?.fire) return Swal.fire({icon:'error', title:'Error', text: msg || 'Something went wrong.'});
    alert(msg || 'Error');
}

function swalAsk(opts){
    if (window.Swal?.fire) return Swal.fire(opts);
    return Promise.resolve({isConfirmed: confirm(opts?.title || 'Confirm?')});
}

function s2($el, url, placeholder, extraDataFn = null, dropdownParent = null){
    const isMultiple = $el.prop('multiple');

    if ($el.hasClass('select2-hidden-accessible')) {
        $el.select2('destroy');
    }

    $el.select2({
        theme:'bootstrap-5',
        width:'100%',
        placeholder,
        allowClear: !isMultiple,
        dropdownParent: dropdownParent || $('#taskModal'),
        ajax:{
            url,
            dataType:'json',
            delay:200,
            data:function(params){
                let payload = { q: params.term || '' };
                if (typeof extraDataFn === 'function') {
                    payload = Object.assign(payload, extraDataFn());
                }
                return payload;
            },
            processResults: d => {
                if (!isMultiple) return d;
                const selected = ($el.val() || []).map(String);
                return { results: (d.results || []).filter(r => !selected.includes(String(r.id))) };
            },
            cache:true
        }
    });
}

function setSelect2Value($el, id, text){
    if (!id) return;
    const opt = new Option(text || id, id, true, true);
    $el.append(opt).trigger('change');
}

function initDT(){
    DT = $('#tasksTable').DataTable({
        processing: true,
        serverSide: true,
        responsive: true,
        pageLength: 10,
        ajax: {
            url: dtUrl,
            data: function(d){
                d.subject     = $('#f_subject').val();
                d.status      = $('#f_status').val();
                d.priority    = $('#f_priority').val();
                d.assigned_to = $('#f_assigned_to').val();
                d.q           = $('#f_q').val();
                d.mine        = quickFilter === 'mine' ? 1 : 0;
                d.supervising = quickFilter === 'supervising' ? 1 : 0;
                d.overdue     = quickFilter === 'overdue' ? 1 : 0;
            }
        },
        columns: [
            {data:'id'},
            {data:'task_code'},
            {data:'task_name'},
            {data:'subject'},
            {data:'assignees'},
            {data:'due_date'},
            {data:'progress', orderable:false, searchable:false},
            {data:'priority', orderable:false, searchable:false},
            {data:'status', orderable:false, searchable:false},
            {data:'actions', orderable:false, searchable:false},
        ],
        order: [[0, 'desc']]
    });
}

function refreshDT(){
    if (DT) DT.ajax.reload(null, false);
}

$('#applyBtn').on('click', refreshDT);

$('.quick-filter').on('click', function(){
    $('.quick-filter').removeClass('active');
    $(this).addClass('active');
    quickFilter = $(this).data('quick');
    refreshDT();
});

$('#resetBtn').on('click', function(){
    $('#f_subject').val('');
    $('#f_status').val('');
    $('#f_priority').val('');
    $('#f_assigned_to').empty().trigger('change');
    $('#f_q').val('');
    $('.quick-filter').removeClass('active');
    $('.quick-filter[data-quick="all"]').addClass('active');
    quickFilter = 'all';
    refreshDT();
});

function scopeComponentPicker(projectId){
    $('#project_component_id').empty().trigger('change');
    s2($('#project_component_id'), componentsUrl, 'Select component...', function(){
        return { project_id: projectId || '' };
    });
}

$(document).on('change', '#subject_type', function(){
    const type = $(this).val();
    $('#subject_project_id').empty().trigger('change');
    $('#subject_taskable_id').empty().trigger('change');

    if (type === 'project') {
        $('#subject_project_id').show();
        $('#subject_taskable_id').hide();
        s2($('#subject_project_id'), projectsUrl, 'Select project...');
        $('#task_component_row').show();
        scopeComponentPicker(null);
    } else if (type) {
        $('#subject_project_id').hide();
        $('#subject_taskable_id').show();
        s2($('#subject_taskable_id'), subjectsUrl, 'Search...', function(){ return { type }; });
        $('#task_component_row').hide();
        $('#project_component_id').empty().trigger('change');
    } else {
        $('#subject_project_id').hide();
        $('#subject_taskable_id').hide();
        $('#task_component_row').hide();
        $('#project_component_id').empty().trigger('change');
    }
});

$(document).on('change', '#subject_project_id', function(){
    scopeComponentPicker($(this).val());
});

function resetModal(){
    $('#taskForm')[0].reset();
    $('#task_id').val('');
    $('#task_status_badge').html('');
    $('#parent_task_id').empty().trigger('change');
    $('#supervisor_ids').empty().trigger('change');
    $('#assignee_ids').empty().trigger('change');
    $('#progress_percent').val(0);
    $('#estimated_hours').val(0);
    $('#estimated_cost').val(0);
    $('#actual_cost').val(0);
    $('#sort_order').val(0);
    $('#is_confirmation_required').prop('checked', true);
    $('#task_subject_card').html(`
        <label class="text-muted small mb-1">Link to <small>(optional - leave as General for a standalone task)</small></label>
        <div class="row g-2">
            <div class="col-md-4">
                <select class="form-control" id="subject_type">
                    <option value="">General (no link)</option>
                    <option value="project">Project</option>
                    @foreach($taskableTypes as $key => $meta)
                        <option value="{{ $key }}">{{ $meta['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-8">
                <select class="form-control" id="subject_project_id" style="width:100%"></select>
                <select class="form-control" id="subject_taskable_id" style="width:100%; display:none"></select>
            </div>
        </div>
    `);
    $('#subject_type').val('').trigger('change');
    $('#task_component_row').hide();
    $('#project_component_id').empty();
}

$('#createBtn').on('click', function(){
    resetModal();
    $('#taskModalTitle').text('New Task');
    $('#taskModal').modal('show');
});

$('#saveTaskBtn').on('click', function(){
    const id = $('#task_id').val();
    const method = id ? 'PUT' : 'POST';
    const url = id ? `${baseUrl}/${id}` : baseUrl;

    const payload = $('#taskForm').serializeArray();
    ($('#assignee_ids').val() || []).forEach(v => payload.push({name: 'assignee_ids[]', value: v}));
    ($('#supervisor_ids').val() || []).forEach(v => payload.push({name: 'supervisor_ids[]', value: v}));

    if (!id) {
        const subjectType = $('#subject_type').val();
        if (subjectType === 'project') {
            payload.push({name: 'project_id', value: $('#subject_project_id').val() || ''});
        } else if (subjectType) {
            payload.push({name: 'taskable_type_key', value: subjectType});
            payload.push({name: 'taskable_id', value: $('#subject_taskable_id').val() || ''});
        }
    }

    $.ajax({
        url,
        method,
        data: $.param(payload)
    })
    .done(function(res){
        $('#taskModal').modal('hide');
        swalOk(res.message || 'Saved.');
        refreshDT();
    })
    .fail(function(xhr){
        swalErr(xhr?.responseJSON?.message || 'Save failed.');
    });
});

$(document).on('click', '.btn-edit-task', function(){
    resetModal();

    const task = $(this).data('json');

    $('#taskModalTitle').text('Edit Task');
    $('#task_id').val(task.id);
    $('#task_code').val(task.task_code || '');
    $('#task_name').val(task.task_name || '');
    $('#description').val(task.description || '');
    $('#status').val(task.status || 'pending');
    $('#priority').val(task.priority || 'medium');
    $('#start_date').val(task.start_date || '');
    $('#due_date').val(task.due_date || '');
    $('#estimated_hours').val(task.estimated_hours || 0);
    $('#estimated_cost').val(task.estimated_cost || 0);
    $('#actual_cost').val(task.actual_cost || 0);
    $('#progress_percent').val(task.progress_percent || 0);
    $('#sort_order').val(task.sort_order || 0);
    $('#notes').val(task.notes || '');
    $('#is_confirmation_required').prop('checked', !!task.is_confirmation_required);

    $('#task_status_badge').html(
        task.status ? `<span class="badge bg-secondary">${String(task.status).toUpperCase().replace('_',' ')}</span>` : ''
    );

    // The subject (Project / taskable link) is fixed at creation and can't
    // be changed from this form - show it read-only instead of a picker.
    $('#task_subject_card').html(`<label class="text-muted small mb-1">Subject</label><div>${task.subject_label || 'General'}</div>`);

    s2($('#parent_task_id'), parentTasksUrl, 'Select parent task...', function(){ return { exclude_id: task.id }; });
    s2($('#supervisor_ids'), usersUrl, 'Select supervisors...');
    s2($('#assignee_ids'), usersUrl, 'Select assignees...');

    if (task.parent_task_id) {
        setSelect2Value($('#parent_task_id'), task.parent_task_id, task.parent_task_id);
    }
    (task.supervisor_ids || []).forEach((id, i) => {
        setSelect2Value($('#supervisor_ids'), id, (task.supervisor_labels || [])[i]);
    });

    // Component (within the task's Project) can still be edited even though
    // the Project link itself can't - only shown when the task is Project-linked.
    if (task.project_id) {
        $('#task_component_row').show();
        scopeComponentPicker(task.project_id);
        if (task.project_component_id) {
            setSelect2Value($('#project_component_id'), task.project_component_id, task.component_label);
        }
    } else {
        $('#task_component_row').hide();
    }

    $('#taskModal').modal('show');
});

$(document).on('click', '.btn-del-task', async function(){
    const id = $(this).data('id');

    const r = await swalAsk({
        icon:'warning',
        title:'Delete task?',
        text:'This will soft-delete the task.',
        showCancelButton:true,
        confirmButtonText:'Yes, delete'
    });

    if (!r.isConfirmed) return;

    $.ajax({
        url: `${baseUrl}/${id}`,
        method: 'DELETE'
    })
    .done(function(res){
        swalOk(res.message || 'Deleted.');
        refreshDT();
    })
    .fail(function(xhr){
        swalErr(xhr?.responseJSON?.message || 'Delete failed.');
    });
});

$(document).on('click', '.btn-manage-task', function(){
    const id = $(this).data('id');
    window.openTaskDetail(id);
});

$(function(){
    s2($('#f_assigned_to'), usersUrl, 'Assignee...', null, $(document.body));
    s2($('#parent_task_id'), parentTasksUrl, 'Select parent task...');
    s2($('#supervisor_ids'), usersUrl, 'Select supervisors...');
    s2($('#assignee_ids'), usersUrl, 'Select assignees...');

    initDT();

    // Deep link target for notification emails and QR codes (see
    // ManagesTaskLifecycle::taskViewUrl()) - auto-opens the Manage modal
    // for the task named in ?open=, same modal the "Manage" row button uses.
    const openId = new URLSearchParams(window.location.search).get('open');
    if (openId && window.openTaskDetail) {
        window.openTaskDetail(openId);
    }
});
</script>
@endpush
