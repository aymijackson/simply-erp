<div class="modal fade" id="requirementModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="requirementModalTitle">New Requirement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="requirementForm">
                    <input type="hidden" id="requirement_id" name="id">

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="text-muted small">Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="requirement_title" name="title" placeholder="e.g. Cream coloured leather furniture" required>
                        </div>

                        <div class="col-md-4">
                            <label class="text-muted small">Category</label>
                            <input type="text" class="form-control" id="requirement_category" name="category" placeholder="e.g. Material, Finish, Functional">
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Component (optional)</label>
                            <select class="form-control" id="requirement_component_id" name="project_component_id" style="width:100%;">
                                <option value="">-- none --</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="text-muted small">Priority</label>
                            <select class="form-control" id="requirement_priority" name="priority">
                                <option value="low">Low</option>
                                <option value="medium" selected>Medium</option>
                                <option value="high">High</option>
                                <option value="critical">Critical</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="text-muted small">Requested By</label>
                            <input type="text" class="form-control" id="requirement_requested_by" name="requested_by" placeholder="e.g. Client, Architect">
                        </div>

                        <div class="col-md-12">
                            <label class="text-muted small">Description</label>
                            <textarea class="form-control" id="requirement_description" name="description" rows="3" placeholder="e.g. Glass panels for wardrobe doors throughout"></textarea>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="saveRequirementBtn">
                    <i class="fas fa-save"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
