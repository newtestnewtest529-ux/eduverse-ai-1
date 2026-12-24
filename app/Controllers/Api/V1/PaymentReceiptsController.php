<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\FeeInvoices;
use App\Services\FinanceAccess;
use CodeIgniter\RESTful\ResourceController;
use Dompdf\Dompdf;
use Dompdf\Options;
use DomainException;
use RuntimeException;

final class PaymentReceiptsController extends ResourceController
{
    protected $format = 'json';

    public function download($id)
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!FinanceAccess::read($identity)) return $this->failForbidden();
        $db = db_connect();
        $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        if (!$db->transBegin()) return $this->failServerError('The receipt could not be prepared.');
        $committed = false;
        try {
            $payment = $db->table('fee_payments')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id])->get()->getRowArray();
            $invoice = $payment ? (new FeeInvoices())->query($identity)->where('i.id', $payment['invoice_id'])->get()->getRowArray() : null;
            if (!$invoice || $payment['currency'] !== $invoice['currency']) throw new DomainException('Payment not found.', 404);
            if (!in_array($payment['status'], ['paid', 'reversed'], true)) throw new DomainException('This payment entry has no receipt.', 409);
            $reversal = $db->table('fee_payment_reversals')->where(['tenant_id' => $identity['tenant_id'], 'payment_id' => $id])->get()->getRowArray();
            if ($payment['status'] === 'reversed' && !$reversal) throw new DomainException('The reversal record is unavailable.', 409);
            $number = 'RCT-' . str_pad((string) $payment['id'], 10, '0', STR_PAD_LEFT);
            $pdf = new Dompdf(new Options(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false,
                'isPhpEnabled' => false, 'isJavascriptEnabled' => false]));
            $pdf->setPaper('A4', 'portrait');
            $pdf->loadHtml(view('reports/payment_receipt_pdf', ['institution' => $identity['tenant_name'],
                'number' => $number, 'invoice' => $invoice, 'payment' => $payment, 'reversal' => $reversal,
                'generatedAt' => gmdate('Y-m-d H:i:s')]), 'UTF-8');
            $pdf->render();
            $pdf->getCanvas()->page_text(475, 802, '{PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 9);
            $pdf->getCanvas()->page_text(36, 802, $number . ' | Payment receipt', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 9);
            $body = $pdf->output();
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('The receipt could not be prepared.');
            return $this->response->setContentType('application/pdf')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $number . '.pdf"')
                ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($body);
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
