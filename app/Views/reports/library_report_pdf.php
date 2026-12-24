<!doctype html>
<html lang="en"><head><meta charset="utf-8"><style>
@page { margin: 30px 30px 42px; }
body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #26334d; }
h1 { font-size: 21px; margin: 8px 0; }
.meta { color: #526079; margin: 5px 0 18px; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
thead { display: table-header-group; }
th { text-align: left; background: #26334d; color: white; padding: 8px 6px; font-size: 9pt; }
td { padding: 8px 6px; vertical-align: top; border-bottom: 1px solid #dce2eb; word-wrap: break-word; }
tr { page-break-inside: avoid; }
.detail td { background: #f3f5f9; font-size: 8pt; line-height: 1.6; padding-top: 3px; }
.money { text-align: right; }
</style></head><body>
<div><?= esc($institution) ?></div>
<h1><?= $kind === 'loans' ? 'Library loan history' : 'Library fine report' ?></h1>
<p class="meta"><?= count($records) ?> records - Generated <?= esc(gmdate('Y-m-d H:i')) ?> UTC. All dates and times are UTC.</p>
<?php if (!$records): ?><p>No records are available for this account.</p><?php else: ?>
<table><thead><tr>
<?php if ($kind === 'loans'): ?>
<th style="width:6%">Loan</th><th style="width:24%">Book</th><th style="width:13%">Barcode</th><th style="width:15%">Borrower</th><th style="width:14%">Issued</th><th style="width:14%">Due</th><th style="width:14%">Returned</th>
<?php else: ?>
<th style="width:28%">Book</th><th style="width:24%">Borrower</th><th style="width:12%">Amount</th><th style="width:12%">Paid</th><th style="width:12%">Outstanding</th><th style="width:12%">Status</th>
<?php endif; ?></tr></thead><tbody>
<?php foreach ($records as $record): ?>
<?php if ($kind === 'loans'): ?><tr>
<?php foreach (['id','title','barcode','display_name','issued_at','due_at','returned_at'] as $key): ?><td><?= esc($record[$key]) ?></td><?php endforeach; ?>
</tr><?php else: ?><tr>
<td><?= esc($record['title']) ?></td><td><?= esc($record['display_name']) ?></td>
<?php foreach (['amount','paid','balance'] as $key): ?><td class="money"><?= esc($record['currency'] . ' ' . $record[$key]) ?></td><?php endforeach; ?>
<td><?= $record['waived_at'] ? 'Waived' : esc($record['invoice_status']) ?></td></tr>
<tr class="detail"><td colspan="6">
Fine <?= esc($record['id']) ?> - Loan <?= esc($record['loan_id']) ?> - Invoice <?= esc($record['invoice_id']) ?> - Barcode <?= esc($record['barcode']) ?><br>
<?= esc($record['overdue_days']) ?> chargeable days - Daily rate <?= esc($record['daily_rate']) ?> - Grace days <?= esc($record['grace_days']) ?> - Cap <?= esc($record['cap_amount']) ?> - Assessed <?= esc($record['created_at']) ?>
<?php if ($record['waived_at']): ?><br>Waived <?= esc($record['waived_at']) ?> - <?= esc($record['waiver_reason']) ?><?php endif; ?>
</td></tr><?php endif; ?>
<?php endforeach; ?></tbody></table><?php endif; ?>
</body></html>
