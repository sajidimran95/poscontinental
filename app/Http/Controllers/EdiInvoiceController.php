<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Edi\EdiInvoiceExporter;
use Symfony\Component\HttpFoundation\Response;

class EdiInvoiceController extends Controller
{
    /** Download the fixed-width EDI invoice (.txt) for one sale. */
    public function download(Invoice $invoice, EdiInvoiceExporter $exporter): Response
    {
        abort_unless($invoice->company_id === auth()->user()->company_id, 403);

        return response($exporter->build($invoice), 200, [
            'Content-Type' => 'text/plain; charset=US-ASCII',
            'Content-Disposition' => 'attachment; filename="'.$exporter->fileName($invoice).'"',
        ]);
    }
}
