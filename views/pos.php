<?php
// POS: cart lives in JS (localStorage + IndexedDB). Saving goes to api.php?action=create_sale.
// If offline, sync.js queues the sale in IndexedDB and syncs it later (idempotency key).
$customers = $db->query("SELECT id, name, phone FROM customers ORDER BY name")->fetchAll();
$lastSale = $db->query("SELECT invoice_no, total FROM sales ORDER BY id DESC LIMIT 1")->fetch();
?>
<div class="row g-3">
  <div class="col-md-7">
    <div class="card"><div class="card-header">Search Products</div><div class="card-body">
      <input id="pos-search" class="form-control" placeholder="Search by name or SKU…" autocomplete="off">
      <div id="pos-results" class="list-group mt-2"></div>
      <p class="text-muted small mt-2">Click a product to add it to the bill. Stock is checked before adding.</p>
      <?php if ($lastSale): ?><p class="small">Last bill: <b><?= e($lastSale['invoice_no']) ?></b> — Rs <?= money($lastSale['total']) ?></p><?php endif; ?>
    </div></div>
  </div>
  <div class="col-md-5">
    <div class="card"><div class="card-header">Current Bill</div><div class="card-body">
      <div class="row g-2 mb-2">
        <div class="col-7"><label class="form-label">Customer</label><select id="pos-customer" class="form-select">
          <?php foreach ($customers as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['name']) ?><?= $c['phone'] ? ' (' . e($c['phone']) . ')' : '' ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-5"><label class="form-label">Payment</label><select id="pos-pay" class="form-select"><option>Cash</option><option>Bank Transfer</option><option>JazzCash</option><option>Easypaisa</option><option>Credit</option></select></div>
      </div>
      <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Item</th><th>Price</th><th>Qty</th><th>Amount</th><th></th></tr></thead><tbody id="pos-cart"></tbody></table></div>
      <div class="d-flex justify-content-between"><span>Subtotal</span><b id="pos-sub">Rs 0</b></div>
      <div class="d-flex justify-content-between align-items-center mt-1"><span>Discount (Rs)</span><input id="pos-disc" type="number" min="0" value="0" class="form-control form-control-sm" style="width:120px"></div>
      <div class="d-flex justify-content-between mt-1 fs-5"><span>Grand Total</span><b id="pos-total">Rs 0</b></div>
      <div class="d-grid gap-2 mt-3">
        <button class="btn btn-success" id="pos-save">Save Sale &amp; Print Receipt</button>
        <button class="btn btn-outline-secondary" id="pos-clear">Clear Bill</button>
      </div>
      <div id="pos-msg" class="mt-2"></div>
      <div id="pos-receipt" class="mt-3 d-none"></div>
    </div></div>
  </div>
</div>
<script>
  // POS cart logic is in assets/app.js (function initPOS). Data attributes carry the CSRF token.
  document.body.dataset.csrf = "<?= e(csrf_token()) ?>";
</script>
