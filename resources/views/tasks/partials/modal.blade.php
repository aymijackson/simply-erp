<div class="modal fade" id="taskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="taskModalTitle">New Task</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="taskForm">
                    <input type="hidden" id="task_id" name="id">

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div id="task_status_badge"></div>
                    </div>

                    <div class="card card-body bg-light mb-3">
                        <div id="task_subject_card">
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
                        </div>

                        <div class="row g-2 mt-2" id="task_component_row" style="display:none">
                            <div class="col-md-12">
                                <label class="text-muted small">Component <small>(optional - within the linked project)</small></label>
                                <select class="form-control" id="project_component_id" name="project_component_id" style="width:100%"></select>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="text-muted small">Task Code</label>
                            <input type="text" class="form-control" id="task_code" name="task_code" placeholder="Auto if blank">
                        </div>

                        <div class="col-md-8">
                            <label class="text-muted small">Task Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="task_name" name="task_name" required>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Parent Task</label>
                            <select class="form-control" id="parent_task_id" name="parent_task_id" style="width:100%"></select>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Supervisors <small>(confirm/reject - multiple allowed)</small></label>
                            <select class="form-control" id="supervisor_ids" name="supervisor_ids[]" multiple style="width:100%"></select>
                        </div>

                        <div class="col-md-12">
                            <label class="text-muted small">Assignees <small>(multiple people can be assigned)</small></label>
                            <select class="form-control" id="assignee_ids" name="assignee_ids[]" multiple style="width:100%"></select>
                        </div>

                        <div class="col-md-2">
                            <label class="text-muted small">Status</label>
                            <select class="form-control" id="status" name="status">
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
                            <select class="form-control" id="priority" name="priority">
                                <option value="low">Low</option>
                                <option value="medium" selected>Medium</option>
                                <option value="high">High</option>
                                <option value="critical">Critical</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="text-muted small">Start Date</label>
                            <input type="date" class="form-control" id="start_date" name="start_date">
                        </div>

                        <div class="col-md-3">
                            <label class="text-muted small">Due Date</label>
                            <input type="date" class="form-control" id="due_date" name="due_date">
                        </div>

                        <div class="col-md-2">
                            <label class="text-muted small">Estimated Hours</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="estimated_hours" name="estimated_hours" value="0">
                        </div>

                        <div class="col-md-2">
                            <label class="text-muted small">Estimated Cost</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="estimated_cost" name="estimated_cost" value="0">
                        </div>

                        <div class="col-md-2">
                            <label class="text-muted small">Actual Cost</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="actual_cost" name="actual_cost" value="0">
                        </div>

                        <div class="col-md-2">
                            <label class="text-muted small">Progress %</label>
                            <input type="number" step="0.01" min="0" max="100" class="form-control" id="progress_percent" name="progress_percent" value="0">
                        </div>

                        <div class="col-md-2">
                            <label class="text-muted small">Sort Order</label>
                            <input type="number" min="0" class="form-control" id="sort_order" name="sort_order" value="0">
                        </div>

                        <div class="col-md-2 d-flex align-items-center">
                            <div class="form-check mt-3">
                                <input type="hidden" name="is_confirmation_required" value="0">
                                <input type="checkbox" class="form-check-input" id="is_confirmation_required" name="is_confirmation_required" value="1" checked>
                                <label class="form-check-label small" for="is_confirmation_required">Requires confirmation</label>
                            </div>
                        </div>

                        <div class="col-md-12">
                            <label class="text-muted small">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                        </div>

                        <div class="col-md-12">
                            <label class="text-muted small">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="2"></textarea>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="saveTaskBtn">
                    <i class="fas fa-save"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
