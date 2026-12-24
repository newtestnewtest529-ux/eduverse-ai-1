<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Payment receipt</title>
<style>
@page { margin: 44px 48px 58px; }
body { font-family: 'DejaVu Sans', sans-serif; color: #233047; font-size: 11px; line-height: 1.6; }
h1 { font-size: 28px; margin: 10px 0 2px; }
.institution { font-size: 16px; font-weight: bold; word-wrap: break-word; }
.muted { color: #5d697a; }
.header { border-bottom: 3px solid #3855c7; padding-bottom: 18px; margin-bottom: 24px; }
.amount { padding: 20px; background: #edf2ff; margin-bottom: 22px; }
.amount strong { display: block; font-size: 26px; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
th, td { vertical-align: top; padding: 9px 0; border-bottom: 1px solid #dce2ed; word-wrap: break-word; }
th { width: 32%; text-align: left; color: #5d697a; font-weight: normal; }
.notice { padding: 16px; border: 1px solid #be4e49; background: #fff1ef; color: #7d2725; margin: 18px 0; word-wrap: break-word; }
.notes { margin-top: 24px; font-size: 10px; color: #5d697a; }
</style></head><body>
<div class="header"><div class="institution"><?= esc($institution) ?></div>
<h1>Payment receipt</h1><div class="muted"><?= esc($number) ?></div></div>
<?php if ($payment['status'] === 'reversed'): ?>
<div class="notice"><strong>REVERSED PAYMENT ENTRY</strong><br>
This entry no longer counts toward the invoice balance.<br>
Reversed at <?= esc($reversal['created_at']) ?> UTC<br>
Reason: <?= esc($reversal['reason']) ?></div>
<?php endif ?>
<div class="amount">Original payment amount<strong><?= esc($payment['currency']) ?> <?= esc($payment['amount']) ?></strong>
Entry status: <?= $payment['status'] === 'reversed' ? 'Reversed' : 'Recorded' ?></div>
<table>
<tr><th>Receipt number</th><td><?= esc($number) ?></td></tr>
<tr><th>Invoice number</th><td><?= esc($invoice['invoice_number']) ?></td></tr>
<tr><th>Learner</th><td><?= esc($invoice['display_name']) ?></td></tr>
<tr><th>Learner number</th><td><?= esc($invoice['student_number']) ?></td></tr>
<tr><th>Payment date</th><td><?= esc(substr($payment['paid_at'], 0, 10)) ?></td></tr>
<tr><th>Payment method</th><td><?= esc($payment['provider'] === 'manual' ? 'Offline payment entry' : $payment['provider']) ?></td></tr>
<tr><th>Payment reference</th><td><?= esc($payment['provider_reference']) ?></td></tr>
<tr><th>Recorded at</th><td><?= esc($payment['created_at']) ?> UTC</td></tr>
</table>
<div class="notes">Generated at <?= esc($generatedAt) ?> UTC. Status reflects the institution's records at generation time.
This receipt records a payment entry. It is not a bank or payment gateway confirmation.
Reversing an entry does not transfer or refund money. Contact the institution for payment corrections.</div>
</body></html>
