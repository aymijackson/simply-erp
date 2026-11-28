<div class="modal fade" id="siteVisitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="siteVisitModalTitle">Log Site Visit</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="siteVisitForm">
                    <input type="hidden" id="visit_id" name="id">

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="text-muted small">Visit Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="visit_date" name="visit_date" required>
                        </div>

                        <div class="col-md-8" id="visit_component_wrap">
                            <label class="text-muted small">Component (optional)</label>
                            <select class="form-control" id="visit_component_id" name="project_component_id" style="width:100%;">
                                <option value="">-- none --</option>
                            </select>
                        </div>

                        <div class="col-md-12">
                            <label class="text-muted small">Purpose <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="visit_purpose" name="purpose" rows="2" placeholder="e.g. Take measurements for door schedule" required></textarea>
                        </div>

                        <div class="col-md-4">
                            <label class="text-muted small">Assignees <span class="text-danger">*</span></label>
                            <select class="form-control" id="visit_assignee_ids" name="assignee_ids[]" multiple style="width:100%;"></select>
                        </div>

                        <div class="col-md-4">
                            <label class="text-muted small">Transport</label>
                            <select class="form-control" id="visit_transport_mode" name="transport_mode">
                                <option value="company_vehicle">Company Vehicle</option>
                                <option value="personal_vehicle">Personal Vehicle</option>
                                <option value="public_transport">Public Transport</option>
                                <option value="flight">Flight</option>
                                <option value="other" selected>Other</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="text-muted small">Distance (km)</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="visit_distance_km" name="distance_km">
                        </div>

                        <div class="col-md-6" id="visit_vehicle_wrap">
                            <label class="text-muted small">Vehicle</label>
                            <select class="form-control" id="visit_vehicle_id" name="vehicle_id" style="width:100%;">
                                <option value="">-- none --</option>
                            </select>
                        </div>

                        <div class="col-md-6" id="visit_driver_wrap">
                            <label class="text-muted small">Driver</label>
                            <select class="form-control" id="visit_driver_id" name="driver_id" style="width:100%;">
                                <option value="">-- none --</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Cost Amount</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="visit_cost_amount" name="cost_amount" value="0">
                        </div>

                        <div class="col-md-6">
                            <label class="text-muted small">Cost Notes</label>
                            <input type="text" class="form-control" id="visit_cost_notes" name="cost_notes" placeholder="e.g. Fuel + toll">
                        </div>

                        <div class="col-md-12">
                            <label class="text-muted small">Measurement Schedules (optional, can pick several)</label>
                            <select class="form-control" id="visit_schedule_ids" name="measurement_schedule_ids[]" multiple style="width:100%;"></select>
                            <small class="text-muted">Attach existing schedules already created for this project/customer - e.g. door + window + floor all measured on this visit.</small>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="saveSiteVisitBtn">
                    <i class="fas fa-save"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
