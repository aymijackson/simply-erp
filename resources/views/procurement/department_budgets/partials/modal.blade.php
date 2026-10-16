<div class="modal fade" id="budgetModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="budgetForm">
      <input type="hidden" id="budget_id">
      <div class="modal-header">
        <h5 class="modal-title" id="budgetModalTitle">New Department Budget</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12">
          <label class="text-muted small">Department <span class="text-danger">*</span></label>
          <select class="form-control" id="budget_department_id" required>
            <option value="">-- Select Department --</option>
            @foreach($departments as $dept)
              <option value="{{ $dept->id }}">{{ $dept->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-6">
          <label class="text-muted small">Fiscal Year <span class="text-danger">*</span></label>
          <input type="number" class="form-control" id="budget_fiscal_year" min="2000" max="2100" required>
        </div>
        <div class="col-md-6">
          <label class="text-muted small">Allocated Amount <span class="text-danger">*</span></label>
          <input type="number" step="0.01" min="0" class="form-control" id="budget_amount" required>
        </div>
        <div class="col-12">
          <label class="text-muted small">Notes</label>
          <textarea class="form-control" id="budget_notes" rows="2" placeholder="Optional..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="submit" class="btn btn-primary" id="saveBudgetBtn">Save</button>
      </div>
    </form>
  </div>
</div>
