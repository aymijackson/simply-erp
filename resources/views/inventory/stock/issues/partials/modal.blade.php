{{-- resources/views/inventory/stock/issues/partials/modal.blade.php --}}
<div class="modal fade" id="issueModal" tabindex="-1" aria-labelledby="issueModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <form id="issueForm" class="modal-content">
        @csrf
        <input type="hidden" id="issueId" name="id">

        <div class="modal-header bg-primary text-white">
            <h5 class="modal-title" id="issueModalLabel"><i class="fas fa-dolly me-2"></i>New Stock Issue</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body bg-light">
            {{-- ── Header fields ─────────────────────────────────────────────────── --}}
            <div class="card shadow-sm mb-3">
              <div class="card-header py-2 bg-white">
                <h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-info-circle me-1"></i> Issue Details</h6>
              </div>
              <div class="card-body">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <label class="form-label">Issue type <span class="text-danger">*</span></label>
                        <select id="issue_type" name="issue_type" class="form-select form-control" required>
                            <option value="normal" selected>Normal</option>
                            <option value="bom">Material Issue (BOM)</option>
                            <option value="sales">Sales Issue</option>
                            <option value="scrap">Scrap / Write-off</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">From store <span class="text-danger">*</span></label>
                        <select id="from_store_id" name="from_store_id" class="form-select form-control select2-static" required>
                            <option value="">-- select --</option>
                            @foreach($stores as $s)
                                <option value="{{ $s->id }}">{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">Issue Date <span class="text-danger">*</span></label>
                        <input type="date" id="issue_date" name="issue_date" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>
                    {{-- BOM Header (for bom issues) --}}
                    <div class="col-6 col-md-3 bom-only d-none">
                        <label class="form-label">BOM header <span class="text-danger">*</span></label>
                        <select id="bom_header_id" name="bom_header_id" class="form-select"></select>
                    </div>
                    {{-- Sales Delivery (for sales issues) --}}
                    <div class="col-6 col-md-3 sales-only d-none">
                        <label class="form-label">Sales delivery <span class="text-danger">*</span></label>
                        <select id="sales_delivery_id" name="sales_delivery_id" class="form-select"></select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">Reference</label>
                        <input type="text" id="reference" name="reference" class="form-control">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">Reason</label>
                        <input type="text" id="reason" name="reason" class="form-control">
                    </div>
                    @can('projects.projects.costs.view')
                    <div class="col-6 col-md-3">
                        <label class="form-label">Project</label>
                        <select id="project_id" name="project_id" class="form-select"></select>
                        <small class="text-muted">Optional - tags this issue's cost to a project.</small>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">Project component</label>
                        <select id="project_component_id" name="project_component_id" class="form-select"></select>
                    </div>
                    @endcan
                </div>
              </div>
            </div>

            {{-- ── Lines table ─────────────────────────────────────────────────── --}}
            <div class="card shadow-sm mb-0">
              <div class="card-header py-2 bg-white d-flex justify-content-between align-items-center">
                <h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-list me-1"></i> Lines</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addLineBtn">
                    <i class="fas fa-plus"></i> Add Line
                </button>
              </div>
              <div class="card-body">
                <div class="table-responsive">
                  <table id="linesTbl" class="table table-bordered align-middle" style="min-width:700px">
                     <thead class="table-light">
                       <tr>
                         <th style="width:18%">Product</th>
                         <th style="width:18%">Variant</th>
                         <th style="width:10%" class="text-center">Qty *</th>
                         <th style="width:12%" class="text-end">Unit cost</th>
                         <th style="width:14%">Availability</th>
                         <th style="width:14%">Return by (if loan)</th>
                         <th style="width:8%"></th>
                       </tr>
                     </thead>
                     <tbody id="linesBody"></tbody>
                  </table>
                </div>
              </div>
            </div>
        </div>

        <div class="modal-footer bg-white">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                <i class="fas fa-times me-1"></i> Cancel
            </button>
            <button type="submit" class="btn btn-success">
                <i class="fas fa-save me-1"></i> Save
            </button>
        </div>
    </form>
  </div>
</div>

@push('scripts')
<script>
$(function () {
  const $issueModal = $('#issueModal');
  const $fromStore = $('#from_store_id');

  $fromStore.select2({ dropdownParent: $issueModal, width: '100%' });

  /* ▼ Toggle header visibility when issue_type changes */
  function toggleIssueMode(){
    const mode = $('#issue_type').val();
    $('.bom-only').toggleClass('d-none', mode!=='bom');
    $('.sales-only').toggleClass('d-none',mode!=='sales');
    $('#bom_header_id').prop('required', mode==='bom');
    $('#sales_delivery_id').prop('required', mode==='sales');
  }
  $('#issue_type').on('change', toggleIssueMode);

  /* ▼ Generic Select2 helper */
  function s2($el, cfg){ cfg.dropdownParent=$issueModal; cfg.width='100%'; $el.select2(cfg);}

  s2($('#bom_header_id'),{
     ajax:{url:'{{ route('admin.production.boms.headers.select2') }}',dataType:'json',delay:250,data:p=>({q:p.term}),processResults:d=>({results:d})},
     placeholder:'-- BOM --',minimumInputLength:1
  });

  s2($('#sales_delivery_id'),{
     ajax:{url:'{{ route('admin.sales.delivery.select2') }}',dataType:'json',delay:250,data:p=>({q:p.term}),processResults:d=>({results:d})},
     placeholder:'-- delivery --',minimumInputLength:1
  });

  /* ▼ Project -> Project Component cascade (optional cost-tracking tag) */
  const $project = $('#project_id');
  const $projectComponent = $('#project_component_id');

  if ($project.length) {
    // These two lookups (ProjectCostController::lookupProjects/lookupComponents)
    // already return {results: [...]} themselves - unlike this file's other
    // ajax selects (bom_header_id/sales_delivery_id/fetch_variants), whose
    // endpoints return a bare array and need wrapping. processResults must
    // pass the response through as-is here, not re-wrap it.
    s2($project, {
      ajax: { url: '{{ route('admin.project_costs.lookups.projects') }}', dataType: 'json', delay: 250, data: p => ({ q: p.term }), processResults: d => d },
      placeholder: '-- none --', allowClear: true, minimumInputLength: 0
    });

    s2($projectComponent, {
      ajax: {
        url: '{{ route('admin.project_costs.lookups.components') }}', dataType: 'json', delay: 250,
        data: p => ({ q: p.term, project_id: $project.val() || '' }),
        processResults: d => d
      },
      placeholder: '-- none --', allowClear: true, minimumInputLength: 0
    });

    $project.on('change', function () {
      $projectComponent.empty().trigger('change');
    });
  }

  /* ▼ Product -> Variant cascade, scoped to the From Store's on-hand
     stock, with live availability - same pattern as Stock Entries /
     Stock Transfers, so the catalog search stays fast and only shows
     what's actually issuable from the chosen store. */
  function initProductSelect($el){
    $el.select2({
      dropdownParent: $issueModal, width: '100%',
      placeholder: '-- select product --', allowClear: true, minimumInputLength: 0,
      ajax: {
        url: "{{ route('admin.inventory.products.select2') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => ({ results: d })
      }
    });
  }

  function initVariantSelect($el){
    const productId = $el.closest('tr').find('.product-select').val() || '';

    $el.select2({
      dropdownParent: $issueModal, width: '100%',
      placeholder: productId ? 'Search SKU…' : '-- select a product first --',
      allowClear: true, disabled: !productId, minimumInputLength: 0,
      ajax: {
        url: "{{ route('admin.inventory.stock_issues.fetch_variants') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '', store_id: $fromStore.val() || '', product_id: productId }),
        processResults: d => ({ results: d })
      }
    });

    $el.on('select2:select', function (e) {
      highlightIfTool($el.closest('tr'), e.params.data.item_type);
    });
    $el.on('select2:clear', function () {
      highlightIfTool($el.closest('tr'), null);
    });

    $el.on('select2:select select2:clear change', function () {
      const $row = $el.closest('tr');
      const variantId = $el.val();
      if (!variantId) return setAvailability($row, null);

      // A variant can only appear once per issue - two lines for the
      // same variant would each cap independently at the same available
      // balance and together over-issue it.
      const isDuplicate = $('#linesBody tr').toArray().some(tr =>
        tr !== $row[0] && $(tr).find('.variant').val() === variantId
      );
      if (isDuplicate) {
        Swal.fire('Already on this issue', 'That variant is already used in another line. Edit the quantity on that line instead of adding it twice.', 'warning');
        $el.val(null).trigger('change');
        return setAvailability($row, null);
      }

      refreshAvailability($row, variantId);
    });
  }

  // Tools are the classic "borrowed, must come back" case - when a tool
  // variant is picked, visually nudge the issuer toward setting a return
  // date instead of leaving it as a silent, easy-to-miss optional field.
  function highlightIfTool($row, itemType){
    const $returnDate = $row.find('.return-date');
    const $label = $row.find('.tool-badge');
    const isTool = itemType === 'tool';

    $label.toggleClass('d-none', !isTool);
    $returnDate.toggleClass('border-warning bg-warning-subtle', isTool && !$returnDate.val());
    $returnDate.attr('placeholder', isTool ? 'Set return date' : '');
  }

  function setAvailability($row, avail) {
    const $qty = $row.find('.qty');
    const a = parseFloat(avail);
    const ok = Number.isFinite(a) && a > 0;

    $row.data('available', ok ? a : null);

    if (ok) {
      $qty.attr('max', a);
      const current = parseFloat($qty.val() || 0);
      if (current > a) $qty.val(a);
    } else {
      $qty.removeAttr('max');
    }

    updateAvailabilityDisplay($row);
  }

  function updateAvailabilityDisplay($row) {
    const avail = $row.data('available');
    const $label = $row.find('.avail-label');

    if (avail === null || avail === undefined) {
      $label.html('Available: -');
      return;
    }

    const qty = parseFloat($row.find('.qty').val() || 0);
    const remaining = avail - qty;
    const cls = remaining < 0 ? 'text-danger fw-bold' : 'text-muted';
    $label.html(`Available: ${avail} <span class="${cls}">(remaining: ${remaining})</span>`);
  }

  function refreshAvailability($row, variantId) {
    const storeId = $fromStore.val();
    if (!storeId) return setAvailability($row, null);

    const data = $row.find('.variant').select2('data');
    if (data && data[0] && typeof data[0].available === 'number') {
      return setAvailability($row, data[0].available);
    }

    $.get("{{ route('admin.inventory.stock_issues.fetch_variant_qty') }}", {
      store_id: storeId,
      variant_id: variantId
    })
      .done(res => setAvailability($row, res.available ?? null))
      .fail(() => setAvailability($row, null));
  }

  // Picking a product re-scopes (and clears) that row's variant select2.
  $('#linesBody').on('change', '.product-select', function () {
    const $row = $(this).closest('tr');
    const $variantSel = $row.find('.variant');

    if ($variantSel.data('select2')) {
      $variantSel.val(null).trigger('change').select2('destroy');
    }
    $variantSel.empty();
    initVariantSelect($variantSel);
    setAvailability($row, null);
  });

  // Changing From Store invalidates every row's variant choice (on-hand is
  // per-store) - clear and re-scope instead of leaving a stale selection.
  $fromStore.on('change', function () {
    $('#linesBody tr').each(function () {
      const $row = $(this);
      $row.find('.variant').val(null).trigger('change');
      $row.find('.qty').val('');
      setAvailability($row, null);
      const $v = $row.find('.variant');
      if ($v.data('select2')) $v.select2('destroy');
      initVariantSelect($v);
    });
  });

  /* ▼ Build line row */
  function buildRow(data={}){
    const key=Date.now() + Math.floor(Math.random()*1000);
    const $row=$( `<tr data-key="${key}">
        <td><select class="form-select product-select"></select></td>
        <td>
          <select name="lines[${key}][product_variant_id]" class="form-select variant"></select>
        </td>
        <td><input type="number" name="lines[${key}][qty]" class="form-control text-center fw-bold fs-5 qty" style="min-width:6rem" min="0.001" step="0.001" value="${data.qty||1}" required></td>
        <td><input type="number" name="lines[${key}][unit_cost]" class="form-control text-center fw-bold fs-5" style="min-width:6rem" step="0.01" value="${data.unit_cost||''}"></td>
        <td><small class="text-muted avail-label">Available: -</small></td>
        <td>
          <span class="badge bg-info text-dark mb-1 tool-badge d-none"><i class="fas fa-wrench"></i> Tool</span>
          <input type="date" name="lines[${key}][expected_return_date]" class="form-control form-control-sm return-date" value="${data.expected_return_date||''}" title="Set this if the item is a borrowed tool that must be returned">
        </td>
        <td class="text-center"><button type="button" class="btn btn-link text-danger rm"><i class="fas fa-times"></i></button></td>
      </tr>`);
    $('#linesBody').append($row);

    initProductSelect($row.find('.product-select'));
    if (data.product_id) {
      $row.find('.product-select').append(new Option(data.product_label || ('Product #' + data.product_id), data.product_id, true, true));
    }

    initVariantSelect($row.find('.variant'));
    if (data.variant_id) {
      $row.find('.variant').append(new Option(data.variant_label || ('Variant #' + data.variant_id), data.variant_id, true, true)).trigger('change');
      // Programmatic option-setting doesn't fire select2:select, so the
      // tool highlight needs its own explicit call here using the
      // item_type the edit-hydration JSON already carries per line.
      highlightIfTool($row, data.item_type);
    }
  }

  $('#addLineBtn').on('click',()=>{
    if (!$fromStore.val()) {
      Swal.fire('Select From Store', 'Please select a From Store first.', 'info');
      return;
    }
    buildRow();
  });
  $('#linesBody').on('click','.rm',e=>$(e.currentTarget).closest('tr').remove());

  // qty enforcement + live availability display
  $('#linesBody').on('input change', '.qty', function () {
    const $qty = $(this);
    const max  = parseFloat($qty.attr('max'));
    const val  = parseFloat($qty.val() || 0);

    if (Number.isFinite(max) && max > 0 && val > max) $qty.val(max);
    if (val < 0) $qty.val(0);

    updateAvailabilityDisplay($qty.closest('tr'));
  });

  /* ▼ open modal (new) */
  $('#addBtn').on('click',()=>{
     $('#issueForm')[0].reset(); $('#issueId').val(''); $('#linesBody').empty();
     $fromStore.val('').trigger('change');
     $('#issue_date').val('{{ now()->toDateString() }}');
     if ($project.length) { $project.empty().trigger('change'); $projectComponent.empty().trigger('change'); }
     buildRow(); toggleIssueMode();
     $('#issueModalLabel').text('New Stock Issue'); $issueModal.modal('show');
  });

  /* ▼ open for edit - fetches fresh data via the edit JSON endpoint
     rather than trusting a data-json attribute embedded in the list HTML,
     matching how Stock Entries/Transfers hydrate their edit forms. */
  window.openIssueModal = function (id) {
    $.getJSON(`/admin/inventory/stock-issues/${id}/edit`)
      .done(function (json) {
        $('#issueForm')[0].reset();
        $('#issueId').val(json.id);
        $('#issue_type').val(json.issue_type).trigger('change');
        $fromStore.val(json.from_store_id).trigger('change');
        $('#issue_date').val(json.issue_date || '{{ now()->toDateString() }}');
        $('#reference').val(json.reference);
        $('#reason').val(json.reason);

        if (json.issue_type === 'bom' && json.bom_header_id) {
          const opt = new Option('BOM #' + json.bom_header_id, json.bom_header_id, true, true);
          $('#bom_header_id').append(opt).trigger('change');
        }
        if (json.issue_type === 'sales' && json.sales_delivery_id) {
          const opt = new Option('Delivery #' + json.sales_delivery_id, json.sales_delivery_id, true, true);
          $('#sales_delivery_id').append(opt).trigger('change');
        }

        if ($project.length) {
          $project.empty().trigger('change');
          $projectComponent.empty().trigger('change');
          if (json.project_id) {
            $project.append(new Option(json.project_label || ('Project #' + json.project_id), json.project_id, true, true)).trigger('change');
          }
          if (json.project_component_id) {
            $projectComponent.append(new Option(json.component_label || ('Component #' + json.project_component_id), json.project_component_id, true, true)).trigger('change');
          }
        }

        $('#linesBody').empty();
        (json.lines || []).forEach(l => buildRow({
          qty: l.qty,
          unit_cost: l.unit_cost,
          variant_id: l.product_variant_id,
          variant_label: l.variant_label,
          product_id: l.product_id,
          product_label: l.product_label,
          expected_return_date: l.expected_return_date,
          item_type: l.item_type,
        }));

        toggleIssueMode();
        $('#issueModalLabel').text('Edit Stock Issue');
        $issueModal.modal('show');
      })
      .fail(() => Swal.fire('Error', 'Could not load issue.', 'error'));
  };

  /* ▼ submit */
  $('#issueForm').on('submit',function(e){
    e.preventDefault();
    const empty = $('#linesBody .variant').filter(function () { return !$(this).val(); });
    if (empty.length) {
        Swal.fire('Choose a variant on every row');
        return;
    }
    const id=$('#issueId').val(); const url=id?`/admin/inventory/stock-issues/${id}`:"{{ route('admin.inventory.stock_issues.store') }}";
    $.post(url,$(this).serialize()+(id?'&_method=PUT':''))
     .done(r=>{ $issueModal.modal('hide'); $('#issueTbl').DataTable().ajax.reload(null,false); Swal.fire('Saved',r.message,'success'); })
     .fail(xhr => {
          if (xhr.status === 422 && xhr.responseJSON?.errors?.qty?.length) {
              Swal.fire({ icon: 'error', title: 'Insufficient stock', html: xhr.responseJSON.errors.qty[0] });
              return;
          }
          Swal.fire('Error', xhr.responseJSON?.message || 'Save failed', 'error');
      });
  });
});
</script>
@endpush
