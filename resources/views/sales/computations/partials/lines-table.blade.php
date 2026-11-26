<div class="table-responsive">
    <table class="table table-bordered table-sm align-middle" id="linesTable">
        <thead class="bg-light">
            <tr>
                <th style="width:24px;"></th>
                <th>Description</th>
                <th style="width:90px;">UOM</th>
                <th style="width:100px;">Qty</th>
                <th style="width:120px;">Unit Price</th>
                <th style="width:130px;" class="text-end">Computed Unit Price</th>
                <th style="width:130px;" class="text-end">Line Total</th>
                <th style="width:30px;"></th>
            </tr>
        </thead>
        <tbody id="linesBody"></tbody>
        <tfoot>
            <tr>
                <td colspan="6" class="text-end fw-bold">Subtotal</td>
                <td class="text-end fw-bold" id="subtotalDisplay">0.00</td>
                <td></td>
            </tr>
            <tr>
                <td colspan="4"></td>
                <td colspan="2">
                    <div class="input-group input-group-sm">
                        <select class="form-select" id="markup_type" name="markup_type" style="max-width:90px;">
                            <option value="percent">%</option>
                            <option value="fixed">Fixed</option>
                        </select>
                        <input type="text" class="form-control" id="markup_label" name="markup_label" value="Markup" placeholder="Label">
                        <input type="number" step="0.01" min="0" class="form-control" id="markup_value" name="markup_value" value="0">
                    </div>
                </td>
                <td class="text-end fw-bold" id="markupDisplay">0.00</td>
                <td></td>
            </tr>
            <tr>
                <td colspan="6" class="text-end fw-bold">Grand Total</td>
                <td class="text-end fw-bold text-primary" id="grandTotalDisplay">0.00</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</div>
@error('lines') <small class="text-danger d-block">{{ $message }}</small> @enderror
