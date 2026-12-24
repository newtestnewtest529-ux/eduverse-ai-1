<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Invoice balance report</title><style>
@page { margin: 30px 30px 44px; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #26334d; }
h1 { font-size: 22px; margin: 8px 0; }
.meta { color: #526079; margin: 5px 0 18px; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
thead { display: table-header-group; }
th { text-align: left; background: #26334d; color: white; padding: 8px 5px; font-size: 8pt; }
td { padding: 9px 5px; vertical-align: top; border-bottom: 1px solid #dce2eb; word-wrap: break-word; }
tr { page-break-inside: avoid; }
.money { text-align: right; }
.secondary { font-size: 8pt; color: #526079; }
</style></head><body>
<div><?= esc($institution) ?></div><h1>Invoice balance report</h1>
<p class="meta"><?= count($records) ?> invoices - Generated <?= esc(gmdate('Y-m-d H:i')) ?> UTC.<br>
Balances reflect active recorded payments. Reversed entries are excluded. Void invoices have no outstanding balance.
Amounts are in each invoice's currency.</p>
<?php if (!$records): ?><p>No invoices are available for this account.</p><?php else: ?>
<table><thead><tr><th style="width:21%">Invoice</th><th style="width:20%">Learner</th>
<th style="width:14%">Issued / Due</th><th style="width:10%">Status</th><th style="width:7%">Currency</th>
<th class="money" style="width:9%">Total</th><th class="money" style="width:9%">Paid</th><th class="money" style="width:10%">Outstanding</th>
</tr></thead><tbody>
<?php foreach ($records as $record): ?><tr>
<td><?= esc($record['invoice_number']) ?><br><span class="secondary">ID <?= esc($record['id']) ?></span></td>
<td><?= esc($record['display_name']) ?><br><span class="secondary"><?= esc($record['student_number']) ?></span></td>
<td><?= esc($record['issued_on']) ?><br><?= esc($record['due_on']) ?></td>
<td><?= esc($record['status']) ?></td><td><?= esc($record['currency']) ?></td>
<?php foreach (['total', 'paid', 'balance'] as $key): ?><td class="money"><?= esc($record[$key]) ?></td><?php endforeach ?>
</tr><?php endforeach ?></tbody></table><?php endif ?>
</body></html>
