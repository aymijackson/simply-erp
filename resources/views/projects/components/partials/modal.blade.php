<div class="modal fade" id="componentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="componentModalTitle">New Component</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="componentForm">
                    <input type="hidden" id="component_id" name="id">

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="text-muted small">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="component_name" name="name" placeholder="e.g. Banquet Hall" required>
                        </div>

                        <div class="col-md-4">
                            <label class="text-muted small">Code</label>
                            <input type="text" class="form-control" id="component_code" name="code" placeholder="e.g. BH">
                        </div>

                        <div class="col-md-12">
                            <label class="text-muted small">Parent Component</label>
                            <select class="form-control" id="component_parent_component_id" name="parent_component_id">
                                <option value="">— None (top level) —</option>
                            </select>
                            <small class="text-muted">e.g. nest "Kitchen" under "First Floor" so components can mirror a building's layout.</small>
                        </div>

                        <div class="col-md-4">
                            <label class="text-muted small">Status</label>
                            <select class="form-control" id="component_status" name="status">
                                <option value="planning">Planning</option>
                                <option value="active">Active</option>
                                <option value="on_hold">On Hold</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="text-muted small">Estimated Cost</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="component_estimated_cost" name="estimated_cost" value="0">
                        </div>

                        <div class="col-md-4">
                            <label class="text-muted small">Sort Order</label>
                            <input type="number" min="0" class="form-control" id="component_sort_order" name="sort_order" value="0">
                        </div>

                        <div class="col-md-12">
                            <label class="text-muted small">Description</label>
                            <textarea class="form-control" id="component_description" name="description" rows="3"></textarea>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="saveComponentBtn">
                    <i class="fas fa-save"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
