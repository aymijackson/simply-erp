<div class="card shadow">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h6 class="mb-0 text-primary">Work Breakdown Structure</h6>
        <button type="button" class="btn btn-sm btn-outline-primary" id="addItemBtn"><i class="fas fa-plus mr-1"></i> Add Row</button>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-2">
            Use Indent/Outdent to nest a task under a phase. Check "Milestone" for a row that should become a
            project milestone instead of a task when this plan is converted - a milestone row can't be linked
            into a dependency chain. "Depends on" rows must finish before this one can start.
        </p>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle" id="itemsTable">
                <thead class="bg-light">
                    <tr>
                        <th style="width:30px;"></th>
                        <th style="width:70px;">Indent</th>
                        <th>Title / Description</th>
                        <th>Component</th>
                        <th class="text-center">Milestone</th>
                        <th>Est. Hours</th>
                        <th>Est. Cost</th>
                        <th>Planned Start</th>
                        <th>Planned End</th>
                        <th>Depends On</th>
                        <th style="width:40px;"></th>
                    </tr>
                </thead>
                <tbody id="itemsBody"></tbody>
            </table>
        </div>
        @error('items') <small class="text-danger d-block">{{ $message }}</small> @enderror
    </div>
</div>
